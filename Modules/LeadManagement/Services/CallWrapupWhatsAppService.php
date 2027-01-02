<?php

namespace Modules\LeadManagement\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Services\StaffActivityLogger;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingFollowup;
use Modules\CategoryManagement\Entities\Category;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\LeadTypeHistory;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\ServiceManagement\Entities\Service;
use Modules\UserManagement\Entities\User;
use Modules\WhatsAppModule\Entities\WhatsAppMessage;
use Modules\WhatsAppModule\Entities\WhatsAppUser;
use Modules\WhatsAppModule\Services\LeadWhatsAppAssignmentSyncService;
use Modules\WhatsAppModule\Services\WhatsAppCloudService;
use Modules\WhatsAppModule\Services\WhatsAppGeminiSupportClient;
use Modules\WhatsAppModule\Services\WhatsAppMessagePersistenceService;
use Modules\WhatsAppModule\Support\SocialInboxChannel;
use Modules\WhatsAppModule\Support\WhatsAppActiveChatsListCache;
use Modules\WhatsAppModule\Support\WhatsAppThreadPhoneKeys;

class CallWrapupWhatsAppService
{
    public const STATUS_SENT = 'sent';

    public const STATUS_ALREADY_SENT = 'already_sent';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_FAILED = 'failed';

    public const STATUS_NOT_APPLICABLE = 'not_applicable';

    public const MIN_MESSAGE_LENGTH = 12;

    public const MIN_OTHER_SKIP_DETAILS = 8;

    public const ALREADY_SENT_LOOKBACK_MINUTES = 15;

    public const AUDIT_HIGH_24H_SKIPS = 3;

    public const AUDIT_HIGH_7D_RATE_PCT = 30;

    public const AUDIT_HIGH_7D_MIN_SKIPS = 3;

    public const AUDIT_HIGH_7D_MIN_ELIGIBLE = 8;

    /** @var list<string> */
    public const SKIP_REASONS = [
        'Customer has no WhatsApp',
        'Already messaged on WhatsApp',
        'Customer requested no WhatsApp',
        'Duplicate / callback in progress',
        'User is a provider',
        'I called a provider for this customer',
        'WhatsApp cannot be sent',
        'Other',
    ];

    /** @var list<string> */
    public const MISSED_CALL_SKIP_REASONS = [
        'Customer has no WhatsApp',
        'Customer requested no WhatsApp',
        'User is a provider',
        'I called a provider for this customer',
        'WhatsApp cannot be sent',
    ];

    /**
     * @param  array<string, mixed>  $ctx
     * @return list<string>
     */
    public static function skipReasonsForContext(array $ctx): array
    {
        if (empty($ctx['is_not_picked'])) {
            return array_values(array_filter(
                self::SKIP_REASONS,
                fn (string $reason) => $reason !== 'WhatsApp cannot be sent' || empty($ctx['cloud_configured'])
            ));
        }

        $reasons = self::MISSED_CALL_SKIP_REASONS;
        if (! empty($ctx['cloud_configured']) && trim((string) ($ctx['normalized_phone'] ?? '')) !== '') {
            $reasons = array_values(array_filter(
                $reasons,
                fn (string $reason) => $reason !== 'WhatsApp cannot be sent'
            ));
        }

        return $reasons;
    }

    public function __construct(
        private readonly WhatsAppCloudService $cloud,
        private readonly WhatsAppMessagePersistenceService $persistence,
        private readonly WhatsAppGeminiSupportClient $gemini,
        private readonly CallLinkGuardService $linkGuard,
    ) {}

    public function columnsReady(): bool
    {
        return Schema::hasTable('superfone_calls')
            && Schema::hasColumn('superfone_calls', 'wrapup_whatsapp_status');
    }

    public function cloudConfigured(): bool
    {
        return trim((string) config('services.whatsapp_cloud.token', '')) !== ''
            && trim((string) config('services.whatsapp_cloud.phone_id', '')) !== '';
    }

    /**
     * Pure customer-call eligibility check (safe for unit tests without DB).
     *
     * @param  array{
     *     has_provider_id?: bool,
     *     called_party_type?: ?string,
     *     lead_type?: ?string,
     *     caller_kind?: ?string,
     *     phone_digits?: ?string,
     * }  $facts
     */
    public static function isCustomerCallFacts(array $facts): bool
    {
        $digits = preg_replace('/\D+/', '', (string) ($facts['phone_digits'] ?? '')) ?: '';
        if (strlen($digits) < 8) {
            return false;
        }

        if (! empty($facts['has_provider_id'])) {
            return false;
        }

        if (strtolower(trim((string) ($facts['called_party_type'] ?? ''))) === LeadFollowup::CALLED_PARTY_PROVIDER) {
            return false;
        }

        $leadType = strtolower(trim((string) ($facts['lead_type'] ?? '')));
        if (in_array($leadType, [Lead::TYPE_PROVIDER, Lead::TYPE_FUTURE_PROVIDER, Lead::TYPE_INVALID], true)) {
            return false;
        }

        if (strtolower(trim((string) ($facts['caller_kind'] ?? ''))) === CallLinkGuardService::CALLER_PROVIDER) {
            return false;
        }

        return true;
    }

    public function isCustomerCall(SuperfoneCall $call): bool
    {
        $call->loadMissing(['lead', 'booking.customer', 'customer', 'provider']);
        $callerCtx = $this->linkGuard->resolveCallerContext($call);
        $rawPhone = $this->rawRecipientPhone($call);
        $digits = SuperfoneCallService::lastTenDigits($rawPhone);

        return self::isCustomerCallFacts([
            'has_provider_id' => ! empty($call->provider_id),
            'called_party_type' => $call->called_party_type,
            'lead_type' => $call->lead?->lead_type,
            'caller_kind' => $callerCtx['caller_kind'] ?? CallLinkGuardService::CALLER_UNKNOWN,
            'phone_digits' => $digits,
        ]);
    }

    public static function buildSkipReason(?string $category, ?string $details): string
    {
        $category = trim((string) $category);
        $details = trim((string) $details);

        if ($category === '' || ! in_array($category, self::SKIP_REASONS, true)) {
            throw new \InvalidArgumentException('Select why you are skipping the WhatsApp update.');
        }

        if ($category === 'WhatsApp cannot be sent') {
            if (mb_strlen($details) < self::MIN_OTHER_SKIP_DETAILS) {
                throw new \InvalidArgumentException('Explain why WhatsApp cannot be sent (at least '.self::MIN_OTHER_SKIP_DETAILS.' characters).');
            }

            return $category.' — '.$details;
        }

        if ($category === 'Other') {
            if (mb_strlen($details) < self::MIN_OTHER_SKIP_DETAILS) {
                throw new \InvalidArgumentException('Explain why WhatsApp is skipped (at least '.self::MIN_OTHER_SKIP_DETAILS.' characters).');
            }

            return $details;
        }

        return $details !== '' ? $category.' — '.$details : $category;
    }

    /**
     * Default customer-safe draft text when the 24h WhatsApp session window is open.
     */
    public static function defaultDraftForCall(?string $outcome, ?string $customerName = null, ?string $nextFollowupLabel = null): string
    {
        $name = self::friendlyFirstName($customerName);
        $greeting = $name !== '' ? 'Hi '.$name.', ' : 'Hi, ';
        $outcome = strtolower(trim((string) $outcome));

        if (in_array($outcome, ['missed', 'unanswered'], true)) {
            return $greeting.'we tried reaching you from Panun Kaergar regarding your request. Please reply here or call us back when convenient.';
        }

        if ($nextFollowupLabel !== null && trim($nextFollowupLabel) !== '') {
            return $greeting.'thank you for speaking with Panun Kaergar. As discussed, our next step is scheduled for '.trim($nextFollowupLabel).'. Reply here anytime if you need help.';
        }

        return '';
    }

    public static function preferredTemplateForOutcome(?string $outcome): string
    {
        $outcome = strtolower(trim((string) $outcome));

        return in_array($outcome, ['missed', 'unanswered'], true)
            ? 'non_responsive_user'
            : 'customer_call_followup_summary';
    }

    /**
     * Sanitize a single WhatsApp Cloud API template parameter so Meta never rejects it
     * for newlines, tabs, or 4+ consecutive spaces (error 132018).
     */
    public static function sanitizeTemplateParam(string $value): string
    {
        $clean = preg_replace('/[\r\n\t]+/', ' ', $value) ?? $value;
        $clean = preg_replace('/ {2,}/', ' ', $clean) ?? $clean;

        return trim($clean);
    }

    /**
     * Build the full UI + validation context for the post-call WhatsApp section in the wrap-up modal.
     *
     * @return array<string, mixed>
     */
    public function contextFor(SuperfoneCall $call): array
    {
        $call->loadMissing(['lead', 'booking.customer', 'booking.category', 'booking.subCategory', 'customer', 'provider']);

        $rawPhone = $this->rawRecipientPhone($call);
        $applicable = $this->isCustomerCall($call);

        return $this->withCustomerOtherPhones($this->contextForTarget([
            'applicable' => $applicable,
            'phone' => $rawPhone,
            'customer_name' => $this->customerDisplayName($call),
            'name_candidates' => [
                $call->customer ? trim(($call->customer->first_name ?? '').' '.($call->customer->last_name ?? '')) : '',
                ...($call->booking ? $this->bookingNameCandidates($call->booking) : []),
                (string) ($call->lead?->name ?? ''),
            ],
            'service_name' => $this->serviceDisplayName($call),
            'callback_time' => $this->callbackTimeLabel($call),
            'outcome' => (string) ($call->outcome ?? ''),
            'lead_id' => $call->lead_id ? (int) $call->lead_id : null,
            'booking_id' => $call->booking_id ? (string) $call->booking_id : null,
            'customer_id' => $call->customer_user_id ? (string) $call->customer_user_id : ($call->booking?->customer_id ? (string) $call->booking->customer_id : null),
            'provider_id' => $call->provider_id ? (string) $call->provider_id : null,
            'started_at' => $call->started_at,
        ]));
    }

    /**
     * Build the WhatsApp wrap-up UI + validation context for a manual Lead call log.
     * Eligible when calling the lead user / customer (called_party_type = customer) with a valid phone.
     *
     * @return array<string, mixed>
     */
    public function contextForLead(
        Lead $lead,
        ?string $calledPartyType = null,
        ?string $callStatus = null,
    ): array {
        $party = strtolower(trim((string) ($calledPartyType ?: LeadFollowup::CALLED_PARTY_CUSTOMER)));
        $rawPhone = trim((string) ($lead->phone_number ?? ''));
        $digits = SuperfoneCallService::lastTenDigits($rawPhone);

        $applicable = $party === LeadFollowup::CALLED_PARTY_CUSTOMER
            && $lead->lead_type !== Lead::TYPE_INVALID
            && strlen($digits) >= 8;

        $customerName = trim((string) ($lead->name ?? ''));
        if (strcasecmp($customerName, 'Unknown') === 0) {
            $customerName = '';
        }

        $callbackTime = ($lead->next_followup_at && $lead->next_followup_at->isFuture())
            ? $lead->next_followup_at->format('d M, h:i A')
            : '';

        return $this->withCustomerOtherPhones($this->contextForTarget([
            'applicable' => $applicable,
            'phone' => $rawPhone,
            'customer_name' => $customerName,
            'service_name' => $this->serviceDisplayNameForLead($lead),
            'callback_time' => $callbackTime,
            'outcome' => ManualCallLogWrapupService::outcomeForCallStatus($callStatus),
            'lead_id' => (int) $lead->id,
            'booking_id' => null,
            'customer_id' => null,
            'provider_id' => null,
            'started_at' => null,
        ]));
    }

    /**
     * Build the WhatsApp wrap-up UI + validation context for a manual Booking call log.
     * Eligible when calling the booking customer (called_party_type = customer) with a valid phone.
     *
     * @return array<string, mixed>
     */
    public function contextForBooking(
        Booking $booking,
        ?string $calledPartyType = null,
        ?string $customerName = null,
        ?string $customerPhone = null,
        ?string $callStatus = null,
    ): array {
        $booking->loadMissing(['customer', 'category', 'subCategory', 'service_address']);
        $party = strtolower(trim((string) ($calledPartyType ?: BookingFollowup::CALLED_PARTY_CUSTOMER)));

        $resolvedPhone = trim((string) ($customerPhone ?? ''));
        if ($resolvedPhone === '' && function_exists('booking_display_customer_phone')) {
            $resolvedPhone = trim((string) (booking_display_customer_phone($booking, $booking->service_address ?? null) ?? ''));
        }
        if ($resolvedPhone === '') {
            $resolvedPhone = trim((string) ($booking->customer?->phone ?? ''));
        }

        $resolvedName = trim((string) ($customerName ?? ''));
        if ($resolvedName === '' && function_exists('booking_display_customer_name')) {
            $resolvedName = trim((string) (booking_display_customer_name($booking, $booking->service_address ?? null) ?? ''));
        }
        if ($resolvedName === '' && $booking->customer) {
            $resolvedName = trim(($booking->customer->first_name ?? '').' '.($booking->customer->last_name ?? ''));
        }

        $digits = SuperfoneCallService::lastTenDigits($resolvedPhone);
        $applicable = $party === BookingFollowup::CALLED_PARTY_CUSTOMER && strlen($digits) >= 8;

        $serviceName = trim((string) ($booking->subCategory?->name ?: $booking->category?->name ?: ''));
        $callbackTime = '';
        $nextScheduled = BookingFollowup::query()
            ->where('booking_id', $booking->id)
            ->where('for', 'customer')
            ->where('status', 'scheduled')
            ->where('date', '>', now())
            ->orderBy('date')
            ->value('date');
        if ($nextScheduled) {
            try {
                $callbackTime = Carbon::parse($nextScheduled)->format('d M, h:i A');
            } catch (\Throwable) {
                $callbackTime = '';
            }
        }

        return $this->withCustomerOtherPhones($this->contextForTarget([
            'applicable' => $applicable,
            'phone' => $resolvedPhone,
            'customer_name' => $resolvedName,
            'name_candidates' => $this->bookingNameCandidates($booking),
            'service_name' => $serviceName,
            'callback_time' => $callbackTime,
            'outcome' => ManualCallLogWrapupService::outcomeForCallStatus($callStatus),
            'lead_id' => null,
            'booking_id' => (string) $booking->id,
            'customer_id' => $booking->customer_id ? (string) $booking->customer_id : null,
            'provider_id' => $booking->provider_id ? (string) $booking->provider_id : null,
            'started_at' => null,
        ]));
    }

    /**
     * Target-agnostic WhatsApp wrap-up context builder shared by Superfone wrap-up and manual call logs.
     *
     * @param  array{
     *     applicable?: bool,
     *     phone?: ?string,
     *     customer_name?: ?string,
     *     name_candidates?: list<string>,
     *     service_name?: ?string,
     *     callback_time?: ?string,
     *     outcome?: ?string,
     *     lead_id?: ?int,
     *     booking_id?: ?string,
     *     customer_id?: ?string,
     *     provider_id?: ?string,
     *     started_at?: mixed,
     * }  $target
     * @return array<string, mixed>
     */
    public function contextForTarget(array $target): array
    {
        $rawPhone = trim((string) ($target['phone'] ?? ''));
        $applicable = ! empty($target['applicable'])
            && strlen(SuperfoneCallService::lastTenDigits($rawPhone)) >= 8;
        $customerName = trim((string) ($target['customer_name'] ?? ''));
        $friendlyName = self::friendlyFirstName($customerName);
        $serviceName = trim((string) ($target['service_name'] ?? ''));
        $callbackTime = trim((string) ($target['callback_time'] ?? ''));
        $outcome = (string) ($target['outcome'] ?? '');
        $preferredTemplate = self::preferredTemplateForOutcome($outcome);
        $isNotPicked = in_array(strtolower($outcome), ['missed', 'unanswered'], true);

        if (! $applicable) {
            return [
                'applicable' => false,
                'cloud_configured' => $this->cloudConfigured(),
                'phone' => $rawPhone,
                'normalized_phone' => null,
                'customer_name' => $customerName,
                'recipient_name' => '',
                'friendly_name' => $friendlyName,
                'service_name' => $serviceName,
                'callback_time' => $callbackTime,
                'preferred_template' => $preferredTemplate,
                'session_open' => false,
                'window_expires_at' => null,
                'already_sent' => false,
                'already_sent_at' => null,
                'already_sent_snippet' => null,
                'default_draft' => '',
                'is_not_picked' => $isNotPicked,
                'template_context' => null,
                'customer_id' => ! empty($target['customer_id']) ? (string) $target['customer_id'] : null,
                'lead_id' => ! empty($target['lead_id']) ? (int) $target['lead_id'] : null,
                'booking_id' => ! empty($target['booking_id']) ? (string) $target['booking_id'] : null,
                'can_send_other_phone' => false,
                'other_phone_owner_type' => null,
                'other_phone_owner_id' => null,
                'other_phone_lead_id' => ! empty($target['lead_id']) ? (int) $target['lead_id'] : null,
                'recipient_options' => [],
                'started_at' => $target['started_at'] ?? null,
            ];
        }

        $normalized = $this->cloud->normalizeRecipientPhone($rawPhone);
        $window = $this->detectSessionWindow($rawPhone, $normalized);
        $startedAt = $target['started_at'] ?? null;
        $recentOut = $this->findRecentOutboundMessageSince($startedAt instanceof Carbon ? $startedAt : null, $rawPhone, $normalized);

        $templateContext = null;
        try {
            $agent = auth()->user();
            $templateContext = app(\Modules\WhatsAppModule\Services\WhatsAppTemplateContextService::class)->resolveFor(
                phone: $rawPhone,
                preferredLeadId: ! empty($target['lead_id']) ? (int) $target['lead_id'] : null,
                preferredBookingId: ! empty($target['booking_id']) ? (string) $target['booking_id'] : null,
                preferredCustomerId: ! empty($target['customer_id']) ? (string) $target['customer_id'] : null,
                preferredProviderId: ! empty($target['provider_id']) ? (string) $target['provider_id'] : null,
                agent: $agent instanceof User ? $agent : null,
            );
        } catch (\Throwable $e) {
            Log::debug('CallWrapupWhatsAppService: template context lookup skipped', ['error' => $e->getMessage()]);
        }

        $recipientName = self::resolveRecipientName(
            [$customerName, ...($target['name_candidates'] ?? [])],
            is_array($templateContext) ? $templateContext : [],
            $rawPhone,
            ! empty($target['booking_id']) ? (string) $target['booking_id'] : null,
        );
        if ($recipientName === '') {
            $recipientName = $this->alternatePhoneOwnerName($rawPhone);
        }

        return [
            'applicable' => true,
            'cloud_configured' => $this->cloudConfigured(),
            'phone' => $rawPhone,
            'normalized_phone' => $normalized,
            'customer_name' => $customerName,
            'recipient_name' => $recipientName,
            'friendly_name' => $friendlyName,
            'service_name' => $serviceName,
            'callback_time' => $callbackTime,
            'preferred_template' => $preferredTemplate,
            'session_open' => (bool) $window['session_open'],
            'window_expires_at' => $window['window_expires_at'],
            'already_sent' => $recentOut !== null,
            'already_sent_at' => $recentOut['at_label'] ?? null,
            'already_sent_snippet' => $recentOut['snippet'] ?? null,
            'default_draft' => self::defaultDraftForCall($outcome, $customerName),
            'is_not_picked' => $isNotPicked,
            'template_context' => $templateContext,
            'customer_id' => ! empty($target['customer_id']) ? (string) $target['customer_id'] : null,
            'lead_id' => ! empty($target['lead_id']) ? (int) $target['lead_id'] : null,
            'booking_id' => ! empty($target['booking_id']) ? (string) $target['booking_id'] : null,
            'can_send_other_phone' => false,
            'other_phone_owner_type' => null,
            'other_phone_owner_id' => null,
            'other_phone_lead_id' => ! empty($target['lead_id']) ? (int) $target['lead_id'] : null,
            'recipient_options' => [],
            'started_at' => $startedAt,
        ];
    }

    /**
     * Validate WhatsApp step inputs before committing the call wrap-up.
     * Returns a normalized dispatch plan to execute after the DB wrap-up transaction commits.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function preparePlan(SuperfoneCall $call, array $input): array
    {
        return $this->preparePlanForContext($this->contextFor($call), $input);
    }

    /**
     * Validate WhatsApp step inputs against a prebuilt target context (Superfone call, Lead, or Booking).
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function preparePlanForContext(array $ctx, array $input): array
    {
        if (empty($ctx['applicable'])) {
            return ['action' => 'not_applicable'];
        }

        $mode = strtolower(trim((string) ($input['whatsapp_mode'] ?? '')));

        if ($mode === 'already_sent' || ($ctx['already_sent'] && $mode === '')) {
            return ['action' => 'already_sent'];
        }

        if ($mode === 'skip') {
            $category = isset($input['whatsapp_skip_category']) ? (string) $input['whatsapp_skip_category'] : null;
            if (! empty($ctx['is_not_picked']) && ! in_array(trim((string) $category), self::skipReasonsForContext($ctx), true)) {
                throw new \InvalidArgumentException('Send a WhatsApp message after this missed or unanswered call, or skip only if WhatsApp cannot be sent.');
            }
            $reason = self::buildSkipReason(
                $category,
                isset($input['whatsapp_skip_details']) ? (string) $input['whatsapp_skip_details'] : null,
            );

            return [
                'action' => 'skip',
                'skip_reason' => $reason,
            ];
        }

        if ($mode !== 'send') {
            throw new \InvalidArgumentException('Send a WhatsApp update to the customer or select a skip reason before finishing this call.');
        }

        $ctx = $this->applyRecipientOverride($ctx, $input);

        if (! $ctx['cloud_configured']) {
            throw new \InvalidArgumentException('WhatsApp Cloud API is not configured. Select a skip reason to finish this call.');
        }

        $graphTo = (string) ($ctx['normalized_phone'] ?? '');
        if ($graphTo === '') {
            throw new \InvalidArgumentException('This phone number cannot receive WhatsApp messages. Select a skip reason instead.');
        }

        $sendType = strtolower(trim((string) ($input['whatsapp_send_type'] ?? '')));
        if ($sendType === '') {
            $hasTemplate = trim((string) ($input['whatsapp_template_name'] ?? '')) !== '';
            $hasMessage = trim((string) ($input['whatsapp_message'] ?? '')) !== '';
            if (! empty($ctx['session_open']) && ! ($hasTemplate && ! $hasMessage)) {
                $sendType = 'text';
            } else {
                $sendType = 'template';
            }
        }

        if (! empty($ctx['session_open']) && $sendType === 'text') {
            $message = trim((string) ($input['whatsapp_message'] ?? ''));
            if (mb_strlen($message) < self::MIN_MESSAGE_LENGTH) {
                throw new \InvalidArgumentException('Write a customer WhatsApp message of at least '.self::MIN_MESSAGE_LENGTH.' characters, switch to a template, or select a skip reason.');
            }

            return $this->withOtherPhonePlanMeta($ctx, [
                'action' => 'send_text',
                'raw_phone' => (string) $ctx['phone'],
                'graph_to' => $graphTo,
                'message' => $message,
            ]);
        }

        $templateName = trim((string) ($input['whatsapp_template_name'] ?? ''));
        $templateLang = trim((string) ($input['whatsapp_template_language'] ?? 'en')) ?: 'en';
        if ($templateName === '') {
            throw new \InvalidArgumentException(
                ! empty($ctx['session_open'])
                    ? 'Select an approved Meta template, switch to free text, or choose a skip reason.'
                    : 'The 24-hour WhatsApp window is closed. Select an approved Meta template or choose a skip reason.'
            );
        }

        [$templateRow, $tplErr] = $this->findApprovedTemplateRow($templateName, $templateLang);
        if ($tplErr !== null || $templateRow === null) {
            throw new \InvalidArgumentException('Selected WhatsApp template is not available or not approved. Pick another template or select a skip reason.');
        }

        $templateComponents = is_array($templateRow['components'] ?? null) ? $templateRow['components'] : [];
        $bodyPlan = WhatsAppCloudService::resolveBodyParameterPlanFromTemplate($templateRow);
        $headerTextPlan = WhatsAppCloudService::resolveHeaderTextParameterPlanFromTemplate($templateRow);
        $bodyCount = (int) ($bodyPlan['positional_count'] ?? 0);
        $headerTextCount = (int) ($headerTextPlan['positional_count'] ?? 0);
        $headerMediaFmt = WhatsAppCloudService::headerMediaFormatFromComponents($templateComponents);

        $rawBodyParams = is_array($input['whatsapp_body_params'] ?? null) ? $input['whatsapp_body_params'] : [];
        $bodyStrings = array_values(array_map(static fn ($v) => self::sanitizeTemplateParam((string) $v), $rawBodyParams));
        if (count($bodyStrings) !== $bodyCount) {
            throw new \InvalidArgumentException('Fill all required WhatsApp template variables before finishing.');
        }
        foreach ($bodyStrings as $param) {
            if ($param === '') {
                throw new \InvalidArgumentException('Fill all required WhatsApp template variables before finishing.');
            }
        }

        $rawHeaderParams = is_array($input['whatsapp_header_params'] ?? null) ? $input['whatsapp_header_params'] : [];
        $headerTextStrings = array_values(array_map(static fn ($v) => self::sanitizeTemplateParam((string) $v), $rawHeaderParams));
        if (count($headerTextStrings) !== $headerTextCount) {
            throw new \InvalidArgumentException('Fill all required WhatsApp template header variables before finishing.');
        }
        foreach ($headerTextStrings as $param) {
            if ($param === '') {
                throw new \InvalidArgumentException('Fill all required WhatsApp template header variables before finishing.');
            }
        }

        $headerMediaUrl = trim((string) ($input['whatsapp_header_media_url'] ?? ''));
        if ($headerMediaFmt !== null && $headerTextCount === 0 && ($headerMediaUrl === '' || ! filter_var($headerMediaUrl, FILTER_VALIDATE_URL))) {
            throw new \InvalidArgumentException('Provide a valid header media URL for this WhatsApp template, or choose a text-only template.');
        }

        return $this->withOtherPhonePlanMeta($ctx, [
            'action' => 'send_template',
            'raw_phone' => (string) $ctx['phone'],
            'graph_to' => $graphTo,
            'template_name' => $templateName,
            'template_language' => $templateLang,
            'template_row' => $templateRow,
            'body_plan' => $bodyPlan,
            'header_text_plan' => $headerTextPlan,
            'body_strings' => $bodyStrings,
            'header_text_strings' => $headerTextStrings,
            'header_media_url' => $headerMediaUrl !== '' ? $headerMediaUrl : null,
            'header_media_fmt' => $headerMediaFmt,
        ]);
    }

    /**
     * Execute a prepared WhatsApp plan outside the DB lock and persist the outcome on $call.
     * Delivery failures are recorded cleanly (never deadlocking the employee).
     *
     * @param  array<string, mixed>  $plan
     * @return array{status: string, warning: ?string}
     */
    public function executePlan(SuperfoneCall $call, User $user, array $plan): array
    {
        $result = $this->executePlanForTarget($user, $plan, [
            'source' => 'call_wrapup_whatsapp',
            'call_id' => $call->id,
        ]);

        $this->saveOutcome(
            $call,
            $result['status'],
            waMessageId: $result['wa_message_id'] ?? null,
            body: $result['body'] ?? null,
            skipReason: $result['skip_reason'] ?? null,
            error: $result['error'] ?? null,
        );

        return [
            'status' => $result['status'],
            'warning' => $result['warning'],
        ];
    }

    /**
     * Target-agnostic WhatsApp plan executor shared by Superfone wrap-up and manual call logs.
     * Never throws on delivery failures; returns structured status + warning for caller persistence.
     *
     * @param  array<string, mixed>  $plan
     * @param  array<string, mixed>  $auditMeta
     * @return array{
     *     status: string,
     *     warning: ?string,
     *     wa_message_id: ?string,
     *     body: ?string,
     *     skip_reason: ?string,
     *     error: ?string,
     * }
     */
    public function executePlanForTarget(User $user, array $plan, array $auditMeta = []): array
    {
        $action = (string) ($plan['action'] ?? 'not_applicable');
        $logPrefix = (string) ($auditMeta['source'] ?? 'call_wrapup_whatsapp');

        if ($action === 'not_applicable') {
            return [
                'status' => self::STATUS_NOT_APPLICABLE,
                'warning' => null,
                'wa_message_id' => null,
                'body' => null,
                'skip_reason' => null,
                'error' => null,
            ];
        }

        if ($action === 'already_sent') {
            return [
                'status' => self::STATUS_ALREADY_SENT,
                'warning' => null,
                'wa_message_id' => null,
                'body' => null,
                'skip_reason' => null,
                'error' => null,
            ];
        }

        if ($action === 'skip') {
            return [
                'status' => self::STATUS_SKIPPED,
                'warning' => null,
                'wa_message_id' => null,
                'body' => null,
                'skip_reason' => (string) ($plan['skip_reason'] ?? ''),
                'error' => null,
            ];
        }

        $staffName = trim(($user->first_name ?? '').' '.($user->last_name ?? '')) ?: 'Admin';
        $rawPhone = (string) ($plan['raw_phone'] ?? '');
        $graphTo = (string) ($plan['graph_to'] ?? '');
        $threadPhone = $this->resolveThreadPhoneKey($rawPhone, $graphTo);

        if ($action === 'send_text') {
            $body = (string) ($plan['message'] ?? '');
            $err = null;
            $graphCtx = null;
            $waId = $this->cloud->sendText($graphTo, $body, $err, $graphCtx);

            if ($waId === null) {
                $errMsg = WhatsAppCloudService::graphErrorMessageFromContext($graphCtx)
                    ?: ($err ?: 'WhatsApp send failed.');
                Log::warning('Call wrap-up WhatsApp text send failed', array_merge($auditMeta, [
                    'phone' => $graphTo,
                    'error' => $errMsg,
                ]));

                return [
                    'status' => self::STATUS_FAILED,
                    'warning' => ($logPrefix === 'manual_call_log_whatsapp' ? 'Call log saved, ' : 'Call wrapped, ')
                        .'but WhatsApp could not be sent: '.$errMsg,
                    'wa_message_id' => null,
                    'body' => $body,
                    'skip_reason' => null,
                    'error' => $errMsg,
                ];
            }

            $this->recordOutboundMessage($threadPhone, $body, 'TEXT', $waId, $user, $staffName);
            $this->assignChatHandlerToEmployee($threadPhone, $rawPhone, $graphTo, $user, $auditMeta);

            return [
                'status' => self::STATUS_SENT,
                'warning' => null,
                'wa_message_id' => $waId,
                'body' => $body,
                'skip_reason' => null,
                'error' => null,
            ];
        }

        if ($action === 'send_template') {
            $err = null;
            $graphCtx = null;
            $waId = $this->cloud->sendTemplateMessage(
                $graphTo,
                (string) $plan['template_name'],
                (string) $plan['template_language'],
                (array) ($plan['body_strings'] ?? []),
                $err,
                $graphCtx,
                (array) ($plan['header_text_strings'] ?? []),
                $plan['header_media_url'] ?? null,
                $plan['header_media_fmt'] ?? null,
                is_array($plan['body_plan'] ?? null) ? $plan['body_plan'] : null,
                is_array($plan['header_text_plan'] ?? null) ? $plan['header_text_plan'] : null,
            );

            $preview = WhatsAppCloudService::renderTemplateMessageAsSeenByCustomer(
                (array) $plan['template_row'],
                (array) ($plan['header_text_strings'] ?? []),
                (array) ($plan['body_strings'] ?? []),
                $plan['header_media_url'] ?? null,
                $plan['header_media_fmt'] ?? null,
                is_array($plan['body_plan'] ?? null) ? $plan['body_plan'] : null,
                is_array($plan['header_text_plan'] ?? null) ? $plan['header_text_plan'] : null,
            );
            $rendered = trim($preview) !== ''
                ? $preview
                : ('Template: '.$plan['template_name'].' ('.implode(' | ', (array) ($plan['body_strings'] ?? [])).')');

            if ($waId === null) {
                $errMsg = WhatsAppCloudService::graphErrorMessageFromContext($graphCtx)
                    ?: ($err ?: 'WhatsApp template send failed.');
                Log::warning('Call wrap-up WhatsApp template send failed', array_merge($auditMeta, [
                    'template' => $plan['template_name'],
                    'phone' => $graphTo,
                    'error' => $errMsg,
                ]));

                return [
                    'status' => self::STATUS_FAILED,
                    'warning' => ($logPrefix === 'manual_call_log_whatsapp' ? 'Call log saved, ' : 'Call wrapped, ')
                        .'but WhatsApp template could not be sent: '.$errMsg,
                    'wa_message_id' => null,
                    'body' => $rendered,
                    'skip_reason' => null,
                    'error' => $errMsg,
                ];
            }

            $titleLine = __('lang.whatsapp_template_conversation_title', [
                'name' => $plan['template_name'],
                'language' => $plan['template_language'],
            ]);
            $storedText = trim((string) $titleLine) !== '' && ! str_starts_with((string) $titleLine, 'lang.')
                ? $titleLine."\n\n".$rendered
                : $rendered;

            $this->recordOutboundMessage($threadPhone, $storedText, 'TEMPLATE', $waId, $user, $staffName);
            $this->assignChatHandlerToEmployee($threadPhone, $rawPhone, $graphTo, $user, $auditMeta);

            return [
                'status' => self::STATUS_SENT,
                'warning' => null,
                'wa_message_id' => $waId,
                'body' => $rendered,
                'skip_reason' => null,
                'error' => null,
            ];
        }

        return [
            'status' => self::STATUS_NOT_APPLICABLE,
            'warning' => null,
            'wa_message_id' => null,
            'body' => null,
            'skip_reason' => null,
            'error' => null,
        ];
    }

    /**
     * Fetch approved Meta templates for the wrap-up picker (cached 5 minutes).
     *
     * @return array{ok: bool, error: ?string, templates: list<array<string, mixed>>}
     */
    public function approvedTemplates(bool $fresh = false): array
    {
        if (! $this->cloudConfigured()) {
            return ['ok' => false, 'error' => 'WhatsApp Cloud API is not configured.', 'templates' => []];
        }

        $cacheKey = 'superfone.wrapup.waba_templates.v4';
        if (! $fresh) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                return ['ok' => true, 'error' => null, 'templates' => $cached];
            }
        }

        $err = null;
        [$raw] = $this->cloud->fetchMessageTemplates($err);
        if ($err !== null) {
            return ['ok' => false, 'error' => $err, 'templates' => []];
        }

        $priorityOrder = [
            'customer_call_followup_summary' => 1,
            'non_responsive_user' => 2,
            'customer_call_quote_shared' => 3,
            'customer_call_details_needed' => 4,
            'customer_call_callback_scheduled' => 5,
        ];

        $out = [];
        foreach ($raw as $t) {
            if (! is_array($t) || strtoupper((string) ($t['status'] ?? '')) !== 'APPROVED') {
                continue;
            }
            $name = trim((string) ($t['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $lower = strtolower($name);
            if ($lower === 'hello_world') {
                continue;
            }

            $isProvider = str_starts_with($lower, 'provider_')
                || str_ends_with($lower, '_provider')
                || str_contains($lower, '_provider_')
                || str_starts_with($lower, 'new_provider_')
                || str_starts_with($lower, 'previous_provider_');

            if (isset($priorityOrder[$lower])) {
                $group = 'recommended';
            } elseif (! $isProvider) {
                $group = 'customer';
            } else {
                $group = 'other';
            }

            $lang = WhatsAppCloudService::languageCodeFromGraphTemplateRow($t) ?: 'en';
            $components = is_array($t['components'] ?? null) ? $t['components'] : [];
            $bodyPlan = WhatsAppCloudService::resolveBodyParameterPlanFromTemplate($t);
            $headerTextPlan = WhatsAppCloudService::resolveHeaderTextParameterPlanFromTemplate($t);
            $headerMedia = WhatsAppCloudService::headerMediaFormatFromComponents($components);
            $bodyText = WhatsAppCloudService::bodyTextFromComponents($components);
            $label = ucwords(trim(preg_replace('/_+/', ' ', $name) ?? $name));

            $out[] = [
                'name' => $name,
                'label' => $label,
                'group' => $group,
                'language' => $lang,
                'category' => (string) ($t['category'] ?? ''),
                'body_parameter_format' => $bodyPlan['format'],
                'body_named_param_names' => $bodyPlan['named_param_names'],
                'body_placeholder_count' => (int) ($bodyPlan['positional_count'] ?? 0),
                'body_text' => $bodyText,
                'header_text_parameter_format' => $headerTextPlan['format'],
                'header_named_param_names' => $headerTextPlan['named_param_names'],
                'header_text_placeholder_count' => (int) ($headerTextPlan['positional_count'] ?? 0),
                'header_media_format' => $headerMedia,
                'preview' => WhatsAppCloudService::previewTextFromComponents($components),
            ];
        }

        $groupRank = ['recommended' => 0, 'customer' => 1, 'other' => 2];

        usort($out, static function (array $a, array $b) use ($priorityOrder, $groupRank): int {
            $aGrp = $groupRank[$a['group']] ?? 9;
            $bGrp = $groupRank[$b['group']] ?? 9;
            if ($aGrp !== $bGrp) {
                return $aGrp <=> $bGrp;
            }
            $aPrio = $priorityOrder[strtolower($a['name'])] ?? 50;
            $bPrio = $priorityOrder[strtolower($b['name'])] ?? 50;
            if ($aPrio !== $bPrio) {
                return $aPrio <=> $bPrio;
            }
            $aUtil = strtoupper($a['category']) === 'UTILITY' ? 0 : 1;
            $bUtil = strtoupper($b['category']) === 'UTILITY' ? 0 : 1;

            return ($aUtil <=> $bUtil) ?: strcmp($a['name'].$a['language'], $b['name'].$b['language']);
        });

        Cache::put($cacheKey, $out, 300);

        return ['ok' => true, 'error' => null, 'templates' => array_values($out)];
    }

    /**
     * Draft a polite, customer-safe WhatsApp follow-up message from internal wrap-up remarks.
     *
     * @return array{draft: string, used_ai: bool}
     */
    public function draftFromRemarks(
        SuperfoneCall $call,
        string $remarks,
        ?string $nextFollowupAt = null,
        ?string $nextFollowupReason = null,
        bool $forTemplateSummary = false,
    ): array {
        $call->loadMissing(['lead', 'booking.customer', 'customer']);

        return $this->draftFromRemarksForContext(
            [
                'customer_name' => $this->customerDisplayName($call),
                'outcome' => (string) ($call->outcome ?? ''),
            ],
            $remarks,
            $nextFollowupAt,
            $nextFollowupReason,
            $forTemplateSummary,
        );
    }

    /**
     * Target-agnostic AI/fallback WhatsApp drafter for Superfone wrap-up and manual call logs.
     *
     * @param  array{customer_name?: ?string, outcome?: ?string}  $ctx
     * @return array{draft: string, used_ai: bool}
     */
    public function draftFromRemarksForContext(
        array $ctx,
        string $remarks,
        ?string $nextFollowupAt = null,
        ?string $nextFollowupReason = null,
        bool $forTemplateSummary = false,
    ): array {
        $customerName = self::friendlyFirstName((string) ($ctx['customer_name'] ?? ''));
        $outcome = (string) ($ctx['outcome'] ?? '');
        $remarks = trim($remarks);

        $followupLabel = null;
        if ($nextFollowupAt !== null && trim($nextFollowupAt) !== '') {
            try {
                $followupLabel = Carbon::parse($nextFollowupAt, 'Asia/Kolkata')->format('d M, h:i A');
            } catch (\Throwable) {
                $followupLabel = null;
            }
        }

        $fallback = $forTemplateSummary
            ? $this->fallbackTemplateSummary($remarks, $followupLabel)
            : $this->fallbackCustomerDraft($outcome, $customerName, $remarks, $followupLabel);

        if ($remarks === '' || (string) config('services.gemini.api_key') === '') {
            return ['draft' => $fallback, 'used_ai' => false];
        }

        $prompt = json_encode([
            'company' => 'Panun Kaergar',
            'customer_name' => $customerName !== '' ? $customerName : null,
            'call_outcome' => $outcome,
            'internal_remarks' => $remarks,
            'next_followup_time' => $followupLabel,
            'next_followup_task' => trim((string) $nextFollowupReason) ?: null,
        ], JSON_UNESCAPED_SLASHES) ?: $remarks;

        $systemInstruction = $forTemplateSummary
            ? 'Rewrite internal call notes into ONE short, polite, single-line customer-safe update (1 to 2 sentences, plain text, no greeting like Hi/Hello, no sign-off like Please reply, no newlines, no markdown, no emojis). It will be inserted inside an existing WhatsApp template after "Update from our call:". Include only customer-safe facts (what was discussed and next step/time if given). Never invent prices or promises.'
            : 'Rewrite internal call notes into a short, polite WhatsApp message from Panun Kaergar to the customer (2 to 3 sentences, plain text, no markdown, no emojis overload). Include only customer-safe facts from the notes (what was discussed and the next step/time if given). Remove any internal slang, criticism, or staff-only shorthand. Never invent prices or promises.';

        try {
            $aiText = $this->gemini->generatePlainText(
                $systemInstruction,
                $prompt,
                null,
                $forTemplateSummary ? 160 : 220,
                15,
            );
            $aiText = $forTemplateSummary
                ? self::sanitizeTemplateParam((string) $aiText)
                : trim((string) $aiText);
            if ($aiText !== '' && mb_strlen($aiText) >= self::MIN_MESSAGE_LENGTH) {
                return ['draft' => $aiText, 'used_ai' => true];
            }
        } catch (\Throwable $e) {
            Log::warning('Call wrap-up WhatsApp AI draft failed', ['error' => $e->getMessage()]);
        }

        return ['draft' => $fallback, 'used_ai' => false];
    }

    /**
     * Pure aggregation for leader-digest WhatsApp skip auditing (safe for unit tests without DB).
     *
     * @param  list<array{
     *     employee_id: string,
     *     employee_name: string,
     *     eligible_7d: int,
     *     skipped_7d: int,
     *     skipped_24h: int,
     *     failed_24h?: int,
     *     calls_url?: string,
     * }>  $employeeStats
     * @return array{
     *     skipped_24h: int,
     *     sent_24h: int,
     *     failed_24h: int,
     *     high_skip_employees: list<array<string, mixed>>,
     *     has_alert: bool,
     * }
     */
    public static function summarizeWhatsAppSkipAudit(
        array $employeeStats,
        int $skipped24h,
        int $sent24h,
        int $failed24h = 0,
    ): array {
        $highEmployees = [];

        foreach ($employeeStats as $row) {
            $eligible7d = max(0, (int) ($row['eligible_7d'] ?? 0));
            $skipped7d = max(0, (int) ($row['skipped_7d'] ?? 0));
            $empSkipped24h = max(0, (int) ($row['skipped_24h'] ?? 0));
            $rate7d = $eligible7d > 0 ? (int) round(($skipped7d / $eligible7d) * 100) : 0;

            $highVolume24h = $empSkipped24h >= self::AUDIT_HIGH_24H_SKIPS;
            $highRate7d = $eligible7d >= self::AUDIT_HIGH_7D_MIN_ELIGIBLE
                && $skipped7d >= self::AUDIT_HIGH_7D_MIN_SKIPS
                && $rate7d >= self::AUDIT_HIGH_7D_RATE_PCT;

            if (! $highVolume24h && ! $highRate7d) {
                continue;
            }

            $highEmployees[] = [
                'employee_id' => (string) ($row['employee_id'] ?? ''),
                'name' => (string) ($row['employee_name'] ?? 'Employee'),
                'skipped_24h' => $empSkipped24h,
                'skipped_7d' => $skipped7d,
                'eligible_7d' => $eligible7d,
                'skip_rate_7d' => $rate7d,
                'calls_url' => (string) ($row['calls_url'] ?? ''),
            ];
        }

        usort($highEmployees, static function (array $a, array $b): int {
            return ($b['skipped_24h'] <=> $a['skipped_24h'])
                ?: ($b['skip_rate_7d'] <=> $a['skip_rate_7d'])
                ?: strcmp($a['name'], $b['name']);
        });

        return [
            'skipped_24h' => max(0, $skipped24h),
            'sent_24h' => max(0, $sent24h),
            'failed_24h' => max(0, $failed24h),
            'high_skip_employees' => $highEmployees,
            'has_alert' => $highEmployees !== [],
        ];
    }

    /**
     * Audit customer-call WhatsApp wrap-up skips over 24h & 7d for leader digests.
     *
     * @return array{
     *     skipped_24h: int,
     *     sent_24h: int,
     *     failed_24h: int,
     *     high_skip_employees: list<array<string, mixed>>,
     *     has_alert: bool,
     * }
     */
    public function auditWhatsAppSkips(int $recentHours = 24, int $windowDays = 7): array
    {
        if (! $this->columnsReady()) {
            return self::summarizeWhatsAppSkipAudit([], 0, 0, 0);
        }

        $now = now();
        $sinceWindow = $now->copy()->subDays(max(1, $windowDays));
        $sinceRecent = $now->copy()->subHours(max(1, $recentHours));

        $rows = SuperfoneCall::query()
            ->with([
                'employee:id,first_name,last_name',
                'wrapupCompletedByUser:id,first_name,last_name',
            ])
            ->whereNotNull('wrapup_completed_at')
            ->where('wrapup_completed_at', '>=', $sinceWindow)
            ->whereIn('wrapup_whatsapp_status', [
                self::STATUS_SENT,
                self::STATUS_ALREADY_SENT,
                self::STATUS_SKIPPED,
                self::STATUS_FAILED,
            ])
            ->orderByDesc('wrapup_completed_at')
            ->limit(1500)
            ->get();

        $byEmployee = [];
        $skipped24h = 0;
        $sent24h = 0;
        $failed24h = 0;

        $statusFilter = [
            self::STATUS_SENT,
            self::STATUS_ALREADY_SENT,
            self::STATUS_SKIPPED,
            self::STATUS_FAILED,
        ];

        $recordAuditRow = function (string $actorId, string $actorName, string $status, bool $isRecent) use (&$byEmployee, &$skipped24h, &$sent24h, &$failed24h): void {
            if (! isset($byEmployee[$actorId])) {
                $callsUrl = '';
                try {
                    $params = ['wrapup' => 'wrapped'];
                    if ($actorId !== 'unassigned') {
                        $params['employee'] = $actorId;
                    }
                    $callsUrl = route('admin.calls.index', $params);
                } catch (\Throwable) {
                    $callsUrl = '';
                }

                $byEmployee[$actorId] = [
                    'employee_id' => $actorId,
                    'employee_name' => $actorName !== '' ? $actorName : 'Unassigned',
                    'eligible_7d' => 0,
                    'skipped_7d' => 0,
                    'skipped_24h' => 0,
                    'calls_url' => $callsUrl,
                ];
            }

            $byEmployee[$actorId]['eligible_7d']++;

            if ($status === self::STATUS_SKIPPED) {
                $byEmployee[$actorId]['skipped_7d']++;
                if ($isRecent) {
                    $skipped24h++;
                    $byEmployee[$actorId]['skipped_24h']++;
                }
            } elseif ($isRecent && in_array($status, [self::STATUS_SENT, self::STATUS_ALREADY_SENT], true)) {
                $sent24h++;
            } elseif ($isRecent && $status === self::STATUS_FAILED) {
                $failed24h++;
            }
        };

        foreach ($rows as $call) {
            $actorUser = $call->wrapupCompletedByUser ?? $call->employee;
            $actorId = (string) ($call->wrapup_completed_by ?: $call->employee_user_id ?: 'unassigned');
            $actorName = $actorUser
                ? trim(($actorUser->first_name ?? '').' '.($actorUser->last_name ?? ''))
                : trim((string) ($call->staff_name ?: ''));
            $isRecent = (bool) ($call->wrapup_completed_at && $call->wrapup_completed_at->gte($sinceRecent));
            $recordAuditRow($actorId, $actorName, (string) $call->wrapup_whatsapp_status, $isRecent);
        }

        foreach ([
            ['table' => 'lead_followups', 'model' => LeadFollowup::class],
            ['table' => 'booking_followups', 'model' => BookingFollowup::class],
        ] as $src) {
            if (! Schema::hasTable($src['table']) || ! Schema::hasColumn($src['table'], 'whatsapp_status')) {
                continue;
            }
            $manualRows = $src['model']::query()
                ->with(['createdBy:id,first_name,last_name'])
                ->where('created_at', '>=', $sinceWindow)
                ->whereIn('whatsapp_status', $statusFilter)
                ->orderByDesc('created_at')
                ->limit(1000)
                ->get(['id', 'created_by', 'whatsapp_status', 'created_at']);

            foreach ($manualRows as $manual) {
                $actorUser = $manual->createdBy;
                $actorId = (string) ($manual->created_by ?: 'unassigned');
                $actorName = $actorUser
                    ? trim(($actorUser->first_name ?? '').' '.($actorUser->last_name ?? ''))
                    : '';
                $isRecent = (bool) ($manual->created_at && $manual->created_at->gte($sinceRecent));
                $recordAuditRow($actorId, $actorName, (string) $manual->whatsapp_status, $isRecent);
            }
        }

        return self::summarizeWhatsAppSkipAudit(array_values($byEmployee), $skipped24h, $sent24h, $failed24h);
    }

    private function saveOutcome(
        SuperfoneCall $call,
        string $status,
        ?string $waMessageId = null,
        ?string $body = null,
        ?string $skipReason = null,
        ?string $error = null,
    ): void {
        if (! $this->columnsReady()) {
            return;
        }

        $call->wrapup_whatsapp_status = $status;
        $call->wrapup_whatsapp_sent_at = $status === self::STATUS_SENT ? now() : null;
        $call->wrapup_whatsapp_message_id = $waMessageId;
        $call->wrapup_whatsapp_body = $body;
        $call->wrapup_whatsapp_skip_reason = $skipReason !== null && $skipReason !== '' ? mb_substr($skipReason, 0, 500) : null;
        $call->wrapup_whatsapp_error = $error !== null && $error !== '' ? mb_substr($error, 0, 500) : null;
        $call->save();
    }

    private function recordOutboundMessage(
        string $threadPhone,
        string $text,
        string $messageType,
        string $waMessageId,
        User $user,
        string $staffName,
    ): void {
        try {
            $table = config('whatsappmodule.tables.messages', 'whatsapp_messages');
            if (! Schema::hasTable($table)) {
                return;
            }

            $msg = $this->persistence->persist([
                'channel' => SocialInboxChannel::WHATSAPP,
                'phone' => $threadPhone,
                'direction' => 'OUT',
                'message_type' => $messageType,
                'message_text' => $text,
                'wa_message_id' => $waMessageId,
                'sent_by_id' => $user->id,
                'sent_by' => $staffName,
            ]);

            if ($msg instanceof WhatsAppMessage && Schema::hasColumn($msg->getTable(), 'status')) {
                $msg->status = 'sent';
                $msg->status_updated_at = now();
                $msg->save();
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to persist call wrap-up WhatsApp message in inbox', [
                'phone' => $threadPhone,
                'wa_message_id' => $waMessageId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Resolve the exact `phone` thread key already used in whatsapp_messages / whatsapp_users
     * so outbound call wrap-up messages and chat-handler overrides land on the same thread.
     */
    private function resolveThreadPhoneKey(string $rawPhone, string $graphTo): string
    {
        $raw = trim($rawPhone);
        $normalized = trim($graphTo);
        $candidates = WhatsAppThreadPhoneKeys::expand(array_filter([$raw, $normalized]));
        $last10 = SuperfoneCallService::lastTenDigits($raw !== '' ? $raw : $normalized);

        $messagesTable = config('whatsappmodule.tables.messages', 'whatsapp_messages');
        if (Schema::hasTable($messagesTable)) {
            $hasChannel = Schema::hasColumn($messagesTable, 'channel');
            foreach ($candidates as $candidate) {
                $q = DB::table($messagesTable)->where('phone', $candidate);
                if ($hasChannel) {
                    $q->where('channel', SocialInboxChannel::WHATSAPP);
                }
                if ($q->exists()) {
                    return $candidate;
                }
            }

            if ($last10 !== '') {
                $q = DB::table($messagesTable)->where('phone', 'like', '%'.$last10);
                if ($hasChannel) {
                    $q->where('channel', SocialInboxChannel::WHATSAPP);
                }
                $hit = $q->orderByDesc('created_at')->value('phone');
                if (is_string($hit) && $hit !== '') {
                    return $hit;
                }
            }
        }

        $usersTable = (new WhatsAppUser)->getTable();
        if (Schema::hasTable($usersTable)) {
            $hasChannel = Schema::hasColumn($usersTable, 'channel');
            foreach ($candidates as $candidate) {
                $q = DB::table($usersTable)->where('phone', $candidate);
                if ($hasChannel) {
                    $q->where('channel', SocialInboxChannel::WHATSAPP);
                }
                if ($q->exists()) {
                    return $candidate;
                }
            }

            if ($last10 !== '') {
                $q = DB::table($usersTable)->where('phone', 'like', '%'.$last10);
                if ($hasChannel) {
                    $q->where('channel', SocialInboxChannel::WHATSAPP);
                }
                $hit = $q->orderByDesc('updated_at')->value('phone');
                if (is_string($hit) && $hit !== '') {
                    return $hit;
                }
            }
        }

        return $this->persistence->resolveAdminChatPhoneKey($raw !== '' ? $raw : $normalized)
            ?: ($normalized !== '' ? $normalized : $raw);
    }

    /**
     * Override the WhatsApp thread (taking it off AI / previous handler) and assign it
     * to the employee who sent the post-call WhatsApp update, syncing any open CRM lead.
     *
     * @param  array<string, mixed>  $auditMeta
     */
    private function assignChatHandlerToEmployee(
        string $threadPhone,
        string $rawPhone,
        string $graphTo,
        User $user,
        array $auditMeta = [],
    ): void {
        $newHandler = trim((string) ($user->id ?? ''));
        if ($threadPhone === '' || ! Lead::assigneeIsStaff($newHandler)) {
            return;
        }

        try {
            $usersTable = (new WhatsAppUser)->getTable();
            if (! Schema::hasTable($usersTable)) {
                return;
            }

            SocialInboxChannel::using(SocialInboxChannel::WHATSAPP, function () use ($threadPhone, $rawPhone, $graphTo, $newHandler, $auditMeta, $usersTable): void {
                $waUser = WhatsAppUser::firstOrNew([
                    'phone' => $threadPhone,
                    'channel' => SocialInboxChannel::WHATSAPP,
                ]);
                if (empty($waUser->channel)) {
                    $waUser->channel = SocialInboxChannel::WHATSAPP;
                }

                $previousHandler = $waUser->exists ? ($waUser->handled_by ?? null) : null;
                $handlerChanged = (string) ($previousHandler ?? '') !== $newHandler;

                $waUser->handled_by = $newHandler;
                if (Schema::hasColumn($usersTable, 'human_support_requested_at')) {
                    $waUser->human_support_requested_at = null;
                }
                $waUser->save();

                $meta = $auditMeta !== [] ? $auditMeta : ['source' => 'call_wrapup_whatsapp'];

                try {
                    if ($handlerChanged) {
                        app(StaffActivityLogger::class)->logWhatsAppAssigned(
                            $newHandler,
                            $threadPhone,
                            $previousHandler !== null ? (string) $previousHandler : null,
                            $newHandler,
                            $meta
                        );
                    }
                } catch (\Throwable $e) {
                    Log::warning('Failed to log WhatsApp assignment after call wrap-up send', array_merge($meta, [
                        'phone' => $threadPhone,
                        'employee_id' => $newHandler,
                        'error' => $e->getMessage(),
                    ]));
                }

                try {
                    app(LeadWhatsAppAssignmentSyncService::class)->onChatHandlerAssigned(
                        $threadPhone,
                        $newHandler
                    );
                } catch (\Throwable $e) {
                    Log::warning('Failed to sync open lead handler after call wrap-up WhatsApp send', array_merge($meta, [
                        'phone' => $threadPhone,
                        'employee_id' => $newHandler,
                        'error' => $e->getMessage(),
                    ]));
                }

                WhatsAppActiveChatsListCache::forgetAll();
                foreach (array_unique(array_filter([$threadPhone, $rawPhone, $graphTo])) as $p) {
                    WhatsAppActiveChatsListCache::forgetChatFull($p);
                }
            });
        } catch (\Throwable $e) {
            Log::warning('Failed to assign WhatsApp chat handler after call wrap-up send', array_merge($auditMeta, [
                'phone' => $threadPhone,
                'employee_id' => $newHandler,
                'error' => $e->getMessage(),
            ]));
        }
    }

    /**
     * @return array{0: ?array<string, mixed>, 1: ?string}
     */
    private function findApprovedTemplateRow(string $name, string $language): array
    {
        $err = null;
        [$raw] = $this->cloud->fetchMessageTemplates($err);
        if ($err !== null) {
            return [null, $err];
        }

        foreach ($raw as $t) {
            if (! is_array($t) || strtoupper((string) ($t['status'] ?? '')) !== 'APPROVED') {
                continue;
            }
            if (trim((string) ($t['name'] ?? '')) !== $name) {
                continue;
            }
            $rowLang = WhatsAppCloudService::languageCodeFromGraphTemplateRow($t) ?: 'en';
            if ($rowLang !== $language) {
                continue;
            }

            return [$t, null];
        }

        return [null, 'template_not_found'];
    }

    /**
     * @return array{session_open: bool, window_expires_at: ?string}
     */
    private function detectSessionWindow(string $rawPhone, ?string $normalized): array
    {
        $table = config('whatsappmodule.tables.messages', 'whatsapp_messages');
        if (! Schema::hasTable($table)) {
            return ['session_open' => false, 'window_expires_at' => null];
        }

        $keys = WhatsAppThreadPhoneKeys::expand([$rawPhone, $normalized]);
        $last10 = SuperfoneCallService::lastTenDigits($rawPhone ?: (string) $normalized);
        if ($last10 === '') {
            return ['session_open' => false, 'window_expires_at' => null];
        }

        try {
            $query = DB::table($table)
                ->whereRaw("UPPER(COALESCE(direction, '')) = 'IN'");
            if (Schema::hasColumn($table, 'channel')) {
                $query->where('channel', SocialInboxChannel::WHATSAPP);
            }
            WhatsAppThreadPhoneKeys::constrainQueryToLast10($query, 'phone', $last10, $keys);
            $lastIn = $query->orderByDesc('created_at')->value('created_at');
        } catch (\Throwable) {
            return ['session_open' => false, 'window_expires_at' => null];
        }

        if (! $lastIn) {
            return ['session_open' => false, 'window_expires_at' => null];
        }

        $lastAt = Carbon::parse($lastIn);

        return [
            'session_open' => $lastAt->greaterThan(now()->subHours(24)),
            'window_expires_at' => $lastAt->copy()->addHours(24)->timezone('Asia/Kolkata')->format('d M, h:i A'),
        ];
    }

    /**
     * @return ?array{at_label: string, snippet: string}
     */
    private function findRecentOutboundMessageSince(?Carbon $startedAt, string $rawPhone, ?string $normalized): ?array
    {
        $table = config('whatsappmodule.tables.messages', 'whatsapp_messages');
        if (! Schema::hasTable($table)) {
            return null;
        }

        $keys = WhatsAppThreadPhoneKeys::expand([$rawPhone, $normalized]);
        $last10 = SuperfoneCallService::lastTenDigits($rawPhone ?: (string) $normalized);
        if ($last10 === '') {
            return null;
        }

        $since = now()->subMinutes(self::ALREADY_SENT_LOOKBACK_MINUTES);
        if ($startedAt) {
            $callStarted = Carbon::parse($startedAt->format('Y-m-d H:i:s'), 'Asia/Kolkata')
                ->timezone(config('app.timezone', 'UTC'));
            if ($callStarted->lt($since)) {
                $since = $callStarted;
            }
        }

        try {
            $query = DB::table($table)
                ->whereRaw("UPPER(COALESCE(direction, '')) = 'OUT'")
                ->where('created_at', '>=', $since);
            if (Schema::hasColumn($table, 'channel')) {
                $query->where('channel', SocialInboxChannel::WHATSAPP);
            }
            WhatsAppThreadPhoneKeys::constrainQueryToLast10($query, 'phone', $last10, $keys);
            $row = $query->orderByDesc('created_at')->first(['message_text', 'created_at']);
        } catch (\Throwable) {
            return null;
        }

        if (! $row) {
            return null;
        }

        $text = trim((string) ($row->message_text ?? ''));
        $snippet = mb_strlen($text) > 90 ? mb_substr($text, 0, 87).'…' : $text;

        return [
            'at_label' => Carbon::parse($row->created_at)->timezone('Asia/Kolkata')->format('d M, h:i A'),
            'snippet' => $snippet,
        ];
    }

    private function rawRecipientPhone(SuperfoneCall $call): string
    {
        $candidates = [
            $call->customer_phone,
            $call->customer_phone_digits,
            $call->lead?->phone_number,
            $call->booking?->customer?->phone,
            $call->customer?->phone,
        ];

        foreach ($candidates as $candidate) {
            $value = trim((string) ($candidate ?? ''));
            if (strlen(SuperfoneCallService::lastTenDigits($value)) >= 8) {
                return $value;
            }
        }

        return '';
    }

    private function customerDisplayName(SuperfoneCall $call): string
    {
        if ($call->customer) {
            $name = trim(($call->customer->first_name ?? '').' '.($call->customer->last_name ?? ''));
            if ($name !== '') {
                return $name;
            }
        }
        if ($call->booking?->customer) {
            $name = trim(($call->booking->customer->first_name ?? '').' '.($call->booking->customer->last_name ?? ''));
            if ($name !== '') {
                return $name;
            }
        }
        if ($call->lead) {
            $name = trim((string) ($call->lead->name ?? ''));
            if ($name !== '' && strcasecmp($name, 'Unknown') !== 0) {
                return $name;
            }
        }

        return '';
    }

    /**
     * First usable customer name for display next to the WhatsApp recipient number.
     * Directly linked records win, then the customer profile, bookings and leads for the same phone.
     *
     * @param  list<?string>  $candidates
     * @param  array<string, mixed>  $templateContext
     */
    public static function resolveRecipientName(array $candidates, array $templateContext, string $phone, ?string $bookingId = null): string
    {
        $profile = is_array($templateContext['profile']['fields'] ?? null) ? $templateContext['profile']['fields'] : [];
        $candidates[] = (string) ($profile['customer_full_name'] ?? '');

        $digits = SuperfoneCallService::lastTenDigits($phone);
        foreach ((array) ($templateContext['bookings'] ?? []) as $booking) {
            $fields = (array) ($booking['fields'] ?? []);
            $isLinked = $bookingId !== null && (string) ($booking['id'] ?? '') === $bookingId;
            $samePhone = $digits !== '' && SuperfoneCallService::lastTenDigits((string) ($fields['customer_phone'] ?? '')) === $digits;
            if ($isLinked || $samePhone) {
                $candidates[] = (string) ($fields['customer_full_name'] ?? '');
            }
        }

        foreach ((array) ($templateContext['leads'] ?? []) as $lead) {
            $candidates[] = (string) ($lead['fields']['customer_full_name'] ?? '');
        }

        foreach ($candidates as $candidate) {
            $name = self::usableRecipientName($candidate);
            if ($name !== '') {
                return $name;
            }
        }

        return '';
    }

    public static function usableRecipientName(?string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $name) ?? '');
        if ($name === '' || preg_match('/^[+\d\s\-().]+$/', $name)) {
            return '';
        }

        $placeholders = ['unknown', 'unknown customer', 'unknown lead', 'customer', 'guest', 'n/a', 'na', 'null', 'none', '—', '–'];

        return in_array(mb_strtolower($name), $placeholders, true) ? '' : $name;
    }

    /**
     * @return list<string>
     */
    private function bookingNameCandidates(Booking $booking): array
    {
        try {
            $booking->loadMissing(['customer', 'service_address', 'lead']);
            $snapshot = $booking->service_address_location;
            if (is_string($snapshot)) {
                $snapshot = json_decode($snapshot, true);
            }

            return [
                $booking->customer ? trim(($booking->customer->first_name ?? '').' '.($booking->customer->last_name ?? '')) : '',
                (string) ($booking->service_address?->contact_person_name ?? ''),
                is_array($snapshot) ? (string) ($snapshot['contact_person_name'] ?? '') : '',
                (string) ($booking->lead?->name ?? ''),
            ];
        } catch (\Throwable) {
            return [];
        }
    }

    private function alternatePhoneOwnerName(string $phone): string
    {
        try {
            $owner = app(PartyPhoneDirectory::class)->findOwner($phone);
            if (! $owner) {
                return '';
            }
            if ($owner['owner_type'] === \Modules\LeadManagement\Entities\PartyAlternatePhone::OWNER_CUSTOMER) {
                $user = User::query()->find($owner['owner_id']);

                return $user ? self::usableRecipientName(($user->first_name ?? '').' '.($user->last_name ?? '')) : '';
            }
            if ($owner['owner_type'] === \Modules\LeadManagement\Entities\PartyAlternatePhone::OWNER_CUSTOMER_LEAD) {
                return self::usableRecipientName((string) Lead::query()->whereKey($owner['owner_id'])->value('name'));
            }
        } catch (\Throwable) {
            return '';
        }

        return '';
    }

    private static function friendlyFirstName(?string $name): string
    {
        $name = trim((string) $name);
        if ($name === '' || strcasecmp($name, 'Unknown') === 0) {
            return '';
        }

        $first = preg_split('/\s+/', $name)[0] ?? '';

        return trim($first);
    }

    private function serviceDisplayName(SuperfoneCall $call): string
    {
        if ($call->booking) {
            $sub = trim((string) ($call->booking->subCategory?->name ?? ''));
            if ($sub !== '') {
                return $sub;
            }
            $cat = trim((string) ($call->booking->category?->name ?? ''));
            if ($cat !== '') {
                return $cat;
            }
        }

        if ($call->lead) {
            return $this->serviceDisplayNameForLead($call->lead);
        }

        return '';
    }

    private function serviceDisplayNameForLead(Lead $lead): string
    {
        $history = LeadTypeHistory::currentFor((int) $lead->id, Lead::TYPE_CUSTOMER);
        $data = is_array($history?->data) ? $history->data : [];

        $serviceId = trim((string) ($data['service_name'] ?? ''));
        if ($serviceId !== '') {
            $name = trim((string) (Service::withoutGlobalScopes()->where('id', $serviceId)->value('name') ?? ''));
            if ($name !== '') {
                return $name;
            }
        }

        foreach (['service_subcategory', 'service_category'] as $key) {
            $catId = trim((string) ($data[$key] ?? ''));
            if ($catId !== '') {
                $name = trim((string) (Category::withoutGlobalScopes()->where('id', $catId)->value('name') ?? ''));
                if ($name !== '') {
                    return $name;
                }
            }
        }

        return '';
    }

    private function callbackTimeLabel(SuperfoneCall $call): string
    {
        if ($call->lead?->next_followup_at && $call->lead->next_followup_at->isFuture()) {
            return $call->lead->next_followup_at->format('d M, h:i A');
        }

        return '';
    }

    private function fallbackTemplateSummary(string $remarks, ?string $followupLabel): string
    {
        $clean = self::sanitizeTemplateParam($remarks);
        if ($clean !== '' && $followupLabel !== null) {
            return rtrim($clean, '.').'. Next follow-up: '.$followupLabel.'.';
        }
        if ($clean !== '') {
            return rtrim($clean, '.').'.';
        }
        if ($followupLabel !== null) {
            return 'Our next follow-up is scheduled for '.$followupLabel.'.';
        }

        return 'We have noted your requirements and will keep you updated shortly.';
    }

    private function fallbackCustomerDraft(string $outcome, string $customerName, string $remarks, ?string $followupLabel): string
    {
        $greeting = $customerName !== '' ? 'Hi '.$customerName.', ' : 'Hi, ';

        if (in_array(strtolower($outcome), ['missed', 'unanswered'], true)) {
            $line = $greeting.'we tried reaching you from Panun Kaergar regarding your request.';
            if ($followupLabel !== null) {
                $line .= ' We will try connecting with you again around '.$followupLabel.'.';
            }

            return $line.' Please reply here or call us back when convenient.';
        }

        $clean = trim(preg_replace('/\s+/', ' ', $remarks) ?? '');
        $line = $greeting.'thank you for speaking with Panun Kaergar.';
        if ($clean !== '') {
            $line .= ' Summary of our call: '.rtrim($clean, '.').'.';
        }
        if ($followupLabel !== null) {
            $line .= ' Next follow-up: '.$followupLabel.'.';
        }

        return $line.' Reply here anytime if you need help.';
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function withCustomerOtherPhones(array $ctx): array
    {
        $ctx['can_send_other_phone'] = false;
        $ctx['other_phone_owner_type'] = $ctx['other_phone_owner_type'] ?? null;
        $ctx['other_phone_owner_id'] = $ctx['other_phone_owner_id'] ?? null;
        $ctx['other_phone_lead_id'] = $ctx['other_phone_lead_id'] ?? null;
        $ctx['recipient_options'] = [];

        if (empty($ctx['applicable'])) {
            return $ctx;
        }

        try {
            $phones = app(\Modules\CustomerModule\Services\CustomerOtherPhoneService::class);
            $owner = $phones->resolveOwnerForCall(
                ! empty($ctx['customer_id']) ? (string) $ctx['customer_id'] : null,
                null,
                ! empty($ctx['other_phone_lead_id']) ? (int) $ctx['other_phone_lead_id'] : (! empty($ctx['lead_id']) ? (int) $ctx['lead_id'] : null),
                (string) ($ctx['phone'] ?? ''),
            );
            if ($owner === null) {
                return $ctx;
            }

            $ctx['can_send_other_phone'] = true;
            $ctx['other_phone_owner_type'] = $owner['owner_type'];
            $ctx['other_phone_owner_id'] = $owner['owner_id'];
            $ctx['recipient_options'] = $phones->recipientOptions(
                $owner['owner_type'],
                $owner['owner_id'],
                (string) ($ctx['phone'] ?? ''),
            );
        } catch (\Throwable $e) {
            Log::debug('CallWrapupWhatsAppService: other-phone options skipped', ['error' => $e->getMessage()]);
        }

        return $ctx;
    }

    /**
     * Live 24h-window / already-sent status for a wrap-up WhatsApp recipient.
     *
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function recipientStatusForContext(array $ctx, string $phone): array
    {
        $resolved = $this->resolveAlternateRecipient($ctx, $phone, false);
        $rawPhone = $resolved['phone'];
        $normalized = $this->cloud->normalizeRecipientPhone($rawPhone);
        $window = $this->detectSessionWindow($rawPhone, $normalized);
        $startedAt = $ctx['started_at'] ?? null;
        $recentOut = $this->findRecentOutboundMessageSince(
            $startedAt instanceof Carbon ? $startedAt : null,
            $rawPhone,
            $normalized,
        );

        return [
            'ok' => true,
            'phone' => $rawPhone,
            'normalized_phone' => $normalized,
            'session_open' => (bool) $window['session_open'],
            'window_expires_at' => $window['window_expires_at'],
            'already_sent' => $recentOut !== null,
            'already_sent_at' => $recentOut['at_label'] ?? null,
            'already_sent_snippet' => $recentOut['snippet'] ?? null,
            'will_save' => $resolved['will_save'],
        ];
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    public function saveRecipientOtherPhoneFromPlan(array $plan, ?string $actorUserId = null): void
    {
        if (empty($plan['save_other_phone'])) {
            return;
        }

        $ownerType = trim((string) ($plan['other_phone_owner_type'] ?? ''));
        $ownerId = trim((string) ($plan['other_phone_owner_id'] ?? ''));
        $phone = trim((string) ($plan['other_phone'] ?? $plan['raw_phone'] ?? ''));
        if ($ownerType === '' || $ownerId === '' || $phone === '') {
            return;
        }

        app(\Modules\CustomerModule\Services\CustomerOtherPhoneService::class)->ensureSaved(
            $ownerType,
            $ownerId,
            $phone,
            ! empty($plan['other_phone_lead_id']) ? (int) $plan['other_phone_lead_id'] : null,
            $actorUserId,
        );
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function applyRecipientOverride(array $ctx, array $input): array
    {
        $requested = trim((string) ($input['whatsapp_recipient_phone'] ?? $input['whatsapp_other_phone'] ?? ''));
        $sendToOther = strtolower(trim((string) ($input['whatsapp_send_to'] ?? ''))) === 'other';
        if ($requested === '' && ! $sendToOther) {
            return $ctx;
        }
        if ($requested === '') {
            throw new \InvalidArgumentException(translate('Enter_the_other_customer_number') ?: 'Enter the other customer number.');
        }

        $defaultDigits = SuperfoneCallService::lastTenDigits((string) ($ctx['phone'] ?? ''));
        $requestedDigits = SuperfoneCallService::lastTenDigits($requested);
        if ($requestedDigits !== '' && $requestedDigits === $defaultDigits) {
            return $ctx;
        }

        $resolved = $this->resolveAlternateRecipient($ctx, $requested, true);
        $rawPhone = $resolved['phone'];
        $normalized = $this->cloud->normalizeRecipientPhone($rawPhone);
        if ($normalized === null || $normalized === '') {
            throw new \InvalidArgumentException('This phone number cannot receive WhatsApp messages. Select a skip reason instead.');
        }

        $window = $this->detectSessionWindow($rawPhone, $normalized);
        $startedAt = $ctx['started_at'] ?? null;
        $recentOut = $this->findRecentOutboundMessageSince(
            $startedAt instanceof Carbon ? $startedAt : null,
            $rawPhone,
            $normalized,
        );

        $ctx['phone'] = $rawPhone;
        $ctx['normalized_phone'] = $normalized;
        $ctx['session_open'] = (bool) $window['session_open'];
        $ctx['window_expires_at'] = $window['window_expires_at'];
        $ctx['already_sent'] = $recentOut !== null;
        $ctx['already_sent_at'] = $recentOut['at_label'] ?? null;
        $ctx['already_sent_snippet'] = $recentOut['snippet'] ?? null;
        $ctx['save_other_phone'] = $resolved['will_save'];
        $ctx['other_phone'] = $rawPhone;

        return $ctx;
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{phone: string, will_save: bool}
     */
    private function resolveAlternateRecipient(array $ctx, string $phone, bool $requireOwner): array
    {
        $digits = PartyPhoneDirectory::normalizeDigits($phone);
        if ($digits === null) {
            throw new \InvalidArgumentException(translate('Invalid_phone_number') ?: 'Invalid phone number');
        }

        $ownerType = trim((string) ($ctx['other_phone_owner_type'] ?? ''));
        $ownerId = trim((string) ($ctx['other_phone_owner_id'] ?? ''));
        if ($ownerType === '' || $ownerId === '') {
            throw new \InvalidArgumentException('Link this call to a customer or lead before sending WhatsApp to another number.');
        }

        $phones = app(\Modules\CustomerModule\Services\CustomerOtherPhoneService::class);
        $defaultDigits = PartyPhoneDirectory::normalizeDigits((string) ($ctx['phone'] ?? ''));
        if ($defaultDigits !== null && $digits === $defaultDigits) {
            return ['phone' => $phone, 'will_save' => false];
        }

        if ($phones->ownsPhone($ownerType, $ownerId, $digits)) {
            return [
                'phone' => app(PartyPhoneDirectory::class)->formatDigitsDisplay($digits),
                'will_save' => false,
            ];
        }

        $existing = app(PartyPhoneDirectory::class)->findOwner($digits);
        if ($existing
            && ($existing['owner_type'] !== $ownerType || (string) $existing['owner_id'] !== $ownerId)
        ) {
            $who = match ($existing['owner_type']) {
                \Modules\LeadManagement\Entities\PartyAlternatePhone::OWNER_CUSTOMER => translate('Customer'),
                \Modules\LeadManagement\Entities\PartyAlternatePhone::OWNER_PROVIDER_LEAD => translate('Provider_lead') ?: 'Provider lead',
                \Modules\LeadManagement\Entities\PartyAlternatePhone::OWNER_CUSTOMER_LEAD => translate('Customer_lead') ?: 'Customer lead',
                default => translate('Provider'),
            };
            throw new \InvalidArgumentException(
                (translate('Phone_already_belongs_to') ?: 'This number already belongs to').' '.$who.' '.$existing['label']
            );
        }

        return [
            'phone' => app(PartyPhoneDirectory::class)->formatDigitsDisplay($digits),
            'will_save' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    private function withOtherPhonePlanMeta(array $ctx, array $plan): array
    {
        $plan['save_other_phone'] = ! empty($ctx['save_other_phone']);
        $plan['other_phone'] = (string) ($ctx['other_phone'] ?? $plan['raw_phone'] ?? '');
        $plan['other_phone_owner_type'] = $ctx['other_phone_owner_type'] ?? null;
        $plan['other_phone_owner_id'] = $ctx['other_phone_owner_id'] ?? null;
        $plan['other_phone_lead_id'] = $ctx['other_phone_lead_id'] ?? null;

        return $plan;
    }
}
