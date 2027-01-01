<?php

namespace Modules\PaymentModule\Services;

use App\Support\ProviderPhone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\BookingModule\Entities\Booking;
use Modules\CustomerModule\Services\CustomerOtherPhoneService;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\PartyAlternatePhone;
use Modules\LeadManagement\Services\PartyPhoneDirectory;
use Modules\PaymentModule\Entities\PaymentLink;
use Modules\ProviderManagement\Services\ProviderOtherPhoneService;
use Modules\WhatsAppModule\Entities\WhatsAppMessage;
use Modules\WhatsAppModule\Services\WhatsAppCloudService;

final class PaymentLinkWhatsAppService
{
    public const LANGUAGE = 'en';

    public function __construct(
        private readonly WhatsAppCloudService $cloud
    ) {}

    /**
     * @return array<string, string>
     */
    public function templateStatuses(): array
    {
        return Cache::remember('payment_link_whatsapp_template_statuses', 60, function () {
            $error = null;
            [$rows] = $this->cloud->fetchMessageTemplates($error);
            $wanted = array_values($this->templateMap());
            $statuses = [];
            foreach ($wanted as $name) {
                $statuses[$name] = 'MISSING';
            }
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $name = trim((string) ($row['name'] ?? ''));
                if (! in_array($name, $wanted, true)) {
                    continue;
                }
                if (WhatsAppCloudService::languageCodeFromGraphTemplateRow($row) !== self::LANGUAGE) {
                    continue;
                }
                $statuses[$name] = strtoupper((string) ($row['status'] ?? 'UNKNOWN'));
            }

            return $statuses;
        });
    }

    public function templateNameFor(PaymentLink $link): string
    {
        return $this->templateMap()[$link->purpose] ?? $this->templateMap()[PaymentLink::PURPOSE_BOOKING];
    }

    public function send(PaymentLink $link, ?string $phone = null): void
    {
        $link = app(PaymentLinkService::class)->refreshStatus($link);
        if ($link->status !== PaymentLink::STATUS_PENDING) {
            throw ValidationException::withMessages(['whatsapp' => translate('Payment_link_whatsapp_not_pending')]);
        }

        $link = app(PaymentLinkRazorpayService::class)->ensureHostedLink($link);
        $this->hydrateRecordLabel($link);

        $phone = trim((string) ($phone !== null && trim($phone) !== '' ? $phone : $link->payer_phone));
        if ($phone === '') {
            throw ValidationException::withMessages(['whatsapp' => translate('Payment_link_whatsapp_phone_missing')]);
        }
        if (! ProviderPhone::isAcceptableCustomerPhone($phone)) {
            throw ValidationException::withMessages(['phone' => 'Enter a valid WhatsApp number.']);
        }
        $this->assertRecipientPhone($link, $phone);

        $templateName = $this->templateNameFor($link);
        $status = $this->templateStatuses()[$templateName] ?? 'MISSING';
        if ($status !== 'APPROVED') {
            throw ValidationException::withMessages(['whatsapp' => translate('Payment_link_whatsapp_template_pending')]);
        }

        $body = $this->bodyParameters($link);
        $error = null;
        $graph = null;
        $waId = $this->cloud->sendTemplateMessage(
            $phone,
            $templateName,
            self::LANGUAGE,
            $body,
            $error,
            $graph,
            [],
            null,
            null,
            null,
            null,
            (string) $link->share_token,
            '0'
        );

        if ($waId === null) {
            $graphMsg = WhatsAppCloudService::graphErrorMessageFromContext($graph);
            throw ValidationException::withMessages([
                'whatsapp' => $graphMsg ?: translate('whatsapp_template_send_failed'),
            ]);
        }

        Cache::forget('payment_link_whatsapp_template_statuses');
        $this->persistConversationMessage($link, $templateName, $body, $waId, $phone);
        $this->rememberRecipientPhone($link, $phone);
    }

    /**
     * @return array{default_phone: string, other_phones: list<string>}
     */
    public function recipientChoices(PaymentLink $link): array
    {
        $default = trim((string) $link->payer_phone);
        $defaultDigits = PartyPhoneDirectory::normalizeDigits($default);
        $otherPhones = [];
        $seen = [];
        if ($defaultDigits !== null) {
            $seen[$defaultDigits] = true;
        }

        foreach ($this->savedOtherPhones($link) as $phone) {
            $digits = PartyPhoneDirectory::normalizeDigits($phone);
            if ($digits === null || isset($seen[$digits])) {
                continue;
            }
            $seen[$digits] = true;
            $otherPhones[] = $phone;
        }

        return [
            'default_phone' => $default,
            'other_phones' => $otherPhones,
        ];
    }

    public function assertRecipientPhone(PaymentLink $link, string $phone): void
    {
        $digits = PartyPhoneDirectory::normalizeDigits($phone);
        $defaultDigits = PartyPhoneDirectory::normalizeDigits((string) $link->payer_phone);
        if ($digits === null || ($defaultDigits !== null && $digits === $defaultDigits)) {
            return;
        }

        $owner = $this->ownerFor($link);
        $directory = app(PartyPhoneDirectory::class);
        if ($owner && in_array($digits, $directory->phonesForOwner($owner['owner_type'], $owner['owner_id']), true)) {
            return;
        }

        $existing = $directory->findOwner($digits);
        if ($existing && (! $owner
            || $existing['owner_type'] !== $owner['owner_type']
            || (string) $existing['owner_id'] !== $owner['owner_id'])
        ) {
            $who = match ($existing['owner_type']) {
                PartyAlternatePhone::OWNER_CUSTOMER => translate('Customer'),
                PartyAlternatePhone::OWNER_PROVIDER_LEAD => translate('Provider_lead') ?: 'Provider lead',
                PartyAlternatePhone::OWNER_CUSTOMER_LEAD => translate('Customer_lead') ?: 'Customer lead',
                default => translate('Provider'),
            };

            throw ValidationException::withMessages([
                'phone' => trim((translate('Phone_already_belongs_to') ?: 'This number already belongs to').' '.$who.' '.$existing['label']),
            ]);
        }
    }

    public function rememberRecipientPhone(PaymentLink $link, string $phone): void
    {
        $digits = PartyPhoneDirectory::normalizeDigits($phone);
        $defaultDigits = PartyPhoneDirectory::normalizeDigits((string) $link->payer_phone);
        if ($digits === null || ($defaultDigits !== null && $digits === $defaultDigits)) {
            return;
        }

        $owner = $this->ownerFor($link);
        if (! $owner) {
            return;
        }

        try {
            if ($owner['owner_type'] === PartyAlternatePhone::OWNER_PROVIDER) {
                app(ProviderOtherPhoneService::class)->ensureSaved($owner['owner_id'], $phone);

                return;
            }

            app(CustomerOtherPhoneService::class)->ensureSaved(
                $owner['owner_type'],
                $owner['owner_id'],
                $phone,
                $link->purpose === PaymentLink::PURPOSE_LEAD && filled($link->context_id) ? (int) $link->context_id : null,
                auth()->id() ? (string) auth()->id() : null
            );
        } catch (\Throwable $e) {
            Log::debug('Payment link WhatsApp other phone was not saved', [
                'payment_link_id' => $link->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return array<string, string>
     */
    private function templateMap(): array
    {
        return [
            PaymentLink::PURPOSE_LEAD => 'payment_link_booking_confirmation',
            PaymentLink::PURPOSE_PROVIDER => 'payment_link_provider_balance',
            PaymentLink::PURPOSE_BOOKING => 'payment_link_customer_booking',
        ];
    }

    /**
     * @return list<string>
     */
    private function bodyParameters(PaymentLink $link): array
    {
        $name = trim((string) $link->payer_name) ?: 'there';
        $amount = function_exists('with_currency_symbol')
            ? (string) with_currency_symbol($link->amount)
            : ('Rs. '.number_format((float) $link->amount, 2));

        if ($link->purpose === PaymentLink::PURPOSE_BOOKING) {
            $record = trim((string) ($link->context_label ?: $link->context_id ?: 'booking'));

            return [$name, $amount, $record];
        }

        return [$name, $amount];
    }

    /**
     * @return list<string>
     */
    private function savedOtherPhones(PaymentLink $link): array
    {
        $phones = [];

        try {
            if ($link->payer_type === PaymentLink::PAYER_PROVIDER && filled($link->payer_id)) {
                foreach (app(ProviderOtherPhoneService::class)->displayForProvider((string) $link->payer_id) as $row) {
                    $phones[] = (string) ($row['display'] ?? $row['phone_digits'] ?? '');
                }

                return array_values(array_filter($phones));
            }

            if (filled($link->payer_id)) {
                foreach (app(CustomerOtherPhoneService::class)->displayForCustomer((string) $link->payer_id) as $row) {
                    $phones[] = (string) ($row['display'] ?? $row['phone_digits'] ?? '');
                }
            }

            if ($link->purpose === PaymentLink::PURPOSE_LEAD && filled($link->context_id)) {
                $lead = Lead::query()->find($link->context_id);
                if ($lead) {
                    foreach (app(PartyPhoneDirectory::class)->displayForLead($lead)['other_phones'] as $row) {
                        $phones[] = (string) ($row['display'] ?? $row['phone_digits'] ?? '');
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::debug('Payment link WhatsApp other phones skipped', [
                'payment_link_id' => $link->id,
                'message' => $e->getMessage(),
            ]);
        }

        return array_values(array_filter($phones));
    }

    /**
     * @return array{owner_type: string, owner_id: string}|null
     */
    private function ownerFor(PaymentLink $link): ?array
    {
        if ($link->payer_type === PaymentLink::PAYER_PROVIDER && filled($link->payer_id)) {
            return [
                'owner_type' => PartyAlternatePhone::OWNER_PROVIDER,
                'owner_id' => (string) $link->payer_id,
            ];
        }

        try {
            return app(CustomerOtherPhoneService::class)->resolveOwnerForCall(
                filled($link->payer_id) ? (string) $link->payer_id : null,
                null,
                $link->purpose === PaymentLink::PURPOSE_LEAD && filled($link->context_id) ? (int) $link->context_id : null,
                (string) $link->payer_phone
            );
        } catch (\Throwable) {
            return filled($link->payer_id) ? [
                'owner_type' => PartyAlternatePhone::OWNER_CUSTOMER,
                'owner_id' => (string) $link->payer_id,
            ] : null;
        }
    }

    private function hydrateRecordLabel(PaymentLink $link): void
    {
        if (trim((string) ($link->context_label ?? '')) !== '') {
            return;
        }

        if ($link->purpose !== PaymentLink::PURPOSE_BOOKING || ! filled($link->context_id)) {
            return;
        }

        $booking = Booking::query()->find($link->context_id, ['id', 'readable_id']);
        $link->context_label = $booking?->readable_id ?: ($booking?->id ?: $link->context_id);
    }

    /**
     * @param  list<string>  $body
     */
    private function persistConversationMessage(PaymentLink $link, string $templateName, array $body, string $waId, ?string $phone = null): void
    {
        try {
            $phone = $this->cloud->normalizeRecipientPhone((string) ($phone ?: $link->payer_phone));
            if (! $phone) {
                return;
            }
            $message = new WhatsAppMessage();
            $message->phone = $phone;
            $message->direction = 'OUT';
            $message->message_type = 'TEMPLATE';
            $message->message_text = 'Template: '.$templateName."\n\n".implode(' | ', $body)."\n".$link->shareUrl();
            $message->wa_message_id = $waId;
            $message->save();
        } catch (\Throwable) {
            // Conversation logging must not block a successful payment-link send.
        }
    }
}
