<?php

namespace Modules\WhatsAppModule\Http\Controllers\Web\Admin;

use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\LeadManagement\Entities\CustomerLeadStatus;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadTypeHistory;
use Modules\LeadManagement\Entities\ProviderLeadStatus;
use Modules\ProviderManagement\Entities\Provider;
use Modules\UserManagement\Entities\User;
use Modules\WhatsAppModule\Entities\ProviderLead;
use Modules\WhatsAppModule\Entities\WhatsAppConversationTemplate;
use Modules\WhatsAppModule\Entities\WhatsAppAiExecution;
use Modules\WhatsAppModule\Entities\WhatsAppBooking;
use Modules\WhatsAppModule\Entities\WhatsAppChatStatus;
use Modules\WhatsAppModule\Entities\WhatsAppChatTag;
use Modules\WhatsAppModule\Entities\WhatsAppChatThreadMeta;
use Modules\WhatsAppModule\Entities\WhatsAppConversation;
use Modules\WhatsAppModule\Entities\WhatsAppMessage;
use Modules\WhatsAppModule\Entities\WhatsAppUser;
use Carbon\Carbon;
use Modules\WhatsAppModule\Services\LeadWhatsAppAssignmentSyncService;
use Modules\WhatsAppModule\Services\MetaSocialOutboundService;
use Modules\WhatsAppModule\Services\WhatsAppCloudService;
use Modules\WhatsAppModule\Services\WhatsAppLeadLifecycleService;
use Modules\AdminModule\Services\StaffActivityLogger;
use Modules\WhatsAppModule\Support\SocialInboxChannel;
use Modules\WhatsAppModule\Support\WhatsAppActiveChatsListCache;
use Modules\WhatsAppModule\Support\WhatsAppAdminUnread;
use Modules\WhatsAppModule\Support\WhatsAppChatHandler;
use Modules\WhatsAppModule\Support\WhatsAppChatStatusBucket;
use Modules\WhatsAppModule\Support\WhatsAppMessageTime;
use Modules\WhatsAppModule\Support\WhatsAppThreadPhoneKeys;

class WhatsAppController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        protected WhatsAppCloudService $whatsAppCloud
    ) {}

    /**
     * @return \Illuminate\Support\Collection<int, WhatsAppConversationTemplate>
     */
    private function conversationQuickTemplatesForChat(): \Illuminate\Support\Collection
    {
        if (!Schema::hasTable('whatsapp_conversation_templates')) {
            return collect();
        }

        return WhatsAppConversationTemplate::query()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'title', 'body']);
    }

    private function waAgentDisplayNameForTemplates(?\Illuminate\Contracts\Auth\Authenticatable $user): string
    {
        if ($user === null) {
            return '';
        }
        $fn = $user->first_name ?? '';
        $ln = $user->last_name ?? '';
        $name = trim($fn . ' ' . $ln);

        return $name !== '' ? $name : (string) ($user->email ?? '');
    }

    /**
     * @param  array<string, mixed>  $viewData
     */
    private function waConversationsIndexView(Request $request, string $tab, array $viewData): View
    {
        $fullscreen = in_array($tab, ['chats', 'human_support'], true) && $request->boolean('fullscreen');
        $layout = $fullscreen ? 'adminmodule::layouts.social-inbox-fullscreen' : 'adminmodule::layouts.master';

        return view('whatsappmodule::admin.conversations.index', array_merge($viewData, [
            'tab' => $tab,
            'layout' => $layout,
            'fullscreen' => $fullscreen,
        ]));
    }

    /**
     * Tabbed index: chats, human support, leads, bookings, users, quick replies, chat config (WhatsApp DB).
     */
    public function index(Request $request): View|RedirectResponse
    {
        $this->authorize('whatsapp_chat_view');

        $tab = $request->get('tab', 'chats');
        if (!in_array($tab, ['chats', 'human_support', 'leads', 'bookings', 'users', 'quick_replies', 'chat_config'], true)) {
            $tab = 'chats';
        }

        if ($tab === 'chats' || $tab === 'human_support') {
            try {
                $humanSupportTab = $tab === 'human_support';
                $perPage = (int) config('whatsappmodule.active_chats_per_page', 20);
                $resolved = $this->resolveWhatsAppFilteredActiveChats($request, $humanSupportTab, 1, $perPage);
                $chats = $resolved['chats'];
                $chatHandlers = $resolved['chatHandlers'];
                $handlerFilters = $resolved['handlerFilters'];
                $handlerFilter = $resolved['handlerFilter'];
                $chatCounts = $resolved['list_counts'] ?? $this->computeWhatsAppActiveChatCounts($chats);
            } catch (\Throwable $e) {
                Toastr::error('Could not load chats. ' . $e->getMessage());
                $chats = collect();
                $chatHandlers = [
                    ['key' => 'all', 'label' => translate('All Chats')],
                    ['key' => 'ai', 'label' => translate('Handled by AI')],
                ];
                $handlerFilter = 'all';
                $handlerFilters = [];
                $humanSupportTab = $tab === 'human_support';
                $chatCounts = ['total' => 0, 'unread' => 0, 'read' => 0, 'filtered_total' => 0];
            }

            $chatStatusesForFilter = collect();
            $chatTagsForFilter = collect();
            if ($this->chatConfigurationTablesPresent()) {
                $chatStatusesForFilter = WhatsAppChatStatus::query()
                    ->orderBy('bucket')
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get(['id', 'name', 'bucket']);
                $chatTagsForFilter = WhatsAppChatTag::query()
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get(['id', 'name', 'color']);
            }
            $chatStatusIdsFilter = $this->normalizeWaIntIdArray($request, 'chat_status_ids', $request->get('chat_status_id'));
            $chatStatusBucketsFilter = $this->normalizeWaChatStatusBuckets($request);
            $chatTagIdsFilter = $request->get('chat_tag_ids', []);
            if (!is_array($chatTagIdsFilter)) {
                $chatTagIdsFilter = $chatTagIdsFilter !== null && $chatTagIdsFilter !== '' ? [(int) $chatTagIdsFilter] : [];
            }
            $chatTagIdsFilter = array_values(array_unique(array_filter(array_map('intval', $chatTagIdsFilter), static fn (int $id): bool => $id > 0)));
            $unreadStateFilter = $this->normalizeWaUnreadStateFilter($request);
            $chatStatusFilterId = $chatStatusIdsFilter[0] ?? null;
            $systemKindsFilter = $this->normalizeWaSystemKindsFilter($request);

            $conversationQuickTemplates = $this->conversationQuickTemplatesForChat();
            $waAgentDisplayNameForTemplates = auth()->check()
                ? $this->waAgentDisplayNameForTemplates(auth()->user())
                : '';
            $waQuickTplPayload = $conversationQuickTemplates
                ->map(static fn ($t) => [
                    'id' => $t->id,
                    'title' => $t->title,
                    'body' => $t->body,
                ])
                ->values()
                ->all();

            return $this->waConversationsIndexView($request, $tab, compact(
                'chats',
                'chatHandlers',
                'handlerFilter',
                'handlerFilters',
                'humanSupportTab',
                'chatCounts',
                'conversationQuickTemplates',
                'waAgentDisplayNameForTemplates',
                'waQuickTplPayload',
                'chatStatusesForFilter',
                'chatTagsForFilter',
                'chatStatusFilterId',
                'chatStatusIdsFilter',
                'chatStatusBucketsFilter',
                'chatTagIdsFilter',
                'unreadStateFilter',
                'systemKindsFilter'
            ));
        }

        if ($tab === 'leads') {
            try {
                $page = (int) $request->get('page', 1);
                $cacheKey = 'whatsapp_leads_page1_v2';
                $ttl = config('whatsappmodule.cache_ttl', 60);
                $columns = ['lead_id', 'phone', 'name', 'address', 'service', 'status', 'crm_lead_id', 'cancellation_reason', 'created_at'];
                if ($page === 1 && $ttl > 0) {
                    $leads = Cache::remember($cacheKey, $ttl, function () use ($columns) {
                        return ProviderLead::select($columns)
                            ->orderByDesc('created_at')
                            ->simplePaginate(20);
                    });
                    $leads->withPath($request->url())->appends($request->query());
                } else {
                    $leads = ProviderLead::select($columns)
                        ->orderByDesc('created_at')
                        ->simplePaginate(20)->withQueryString();
                }
                $leadsError = null;
            } catch (\Throwable $e) {
                \Log::warning('WhatsApp leads tab failed.', ['error' => $e->getMessage()]);
                $leads = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 20);
                $leadsError = $e->getMessage();
            }
            $openProviderLeadIds = app(WhatsAppLeadLifecycleService::class)->openLeadIdsForProviderLeads(
                collect($leads->items())->filter(fn ($row) => $row->isAwaitingStaff())
            );

            return $this->waConversationsIndexView($request, $tab, compact('leads', 'leadsError', 'openProviderLeadIds'));
        }

        if ($tab === 'bookings') {
            try {
                $page = (int) $request->get('page', 1);
                $cacheKey = 'whatsapp_bookings_page1_v3';
                $ttl = config('whatsappmodule.cache_ttl', 60);
                if ($page === 1 && $ttl > 0) {
                    $bookings = Cache::remember($cacheKey, $ttl, function () {
                        return WhatsAppBooking::select(['booking_id', 'id', 'phone', 'name', 'service', 'status', 'cancellation_reason', 'system_booking_id', 'lead_id', 'created_at'])
                            ->orderByDesc('created_at')
                            ->simplePaginate(20);
                    });
                    $bookings->withPath($request->url())->appends($request->query());
                } else {
                    $bookings = WhatsAppBooking::select(['booking_id', 'id', 'phone', 'name', 'service', 'status', 'cancellation_reason', 'system_booking_id', 'lead_id', 'created_at'])
                        ->orderByDesc('created_at')
                        ->simplePaginate(20)->withQueryString();
                }
                $bookingsError = null;
            } catch (\Throwable $e) {
                \Log::warning('WhatsApp bookings tab failed.', ['error' => $e->getMessage()]);
                $bookings = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 20);
                $bookingsError = $e->getMessage();
            }
            $openBookingLeadIds = app(WhatsAppLeadLifecycleService::class)->openLeadIdsForBookings(
                collect($bookings->items())->filter(fn ($booking) => empty($booking->system_booking_id)
                    && ($booking->status ?? '') !== WhatsAppBooking::STATUS_CANCELLED)
            );

            return $this->waConversationsIndexView($request, $tab, compact('bookings', 'bookingsError', 'openBookingLeadIds'));
        }

        if ($tab === 'users') {
            try {
                $page = (int) $request->get('page', 1);
                $cacheKey = 'whatsapp_users_page1';
                $ttl = config('whatsappmodule.cache_ttl', 60);
                if ($page === 1 && $ttl > 0) {
                    $users = Cache::remember($cacheKey, $ttl, function () {
                        return WhatsAppUser::select(['id', 'phone', 'name', 'email', 'alternate_phone', 'address', 'type', 'created_at', 'updated_at'])
                            ->orderByDesc('created_at')
                            ->simplePaginate(20);
                    });
                    $users->withPath($request->url())->appends($request->query());
                } else {
                    $users = WhatsAppUser::select(['id', 'phone', 'name', 'email', 'alternate_phone', 'address', 'type', 'created_at', 'updated_at'])
                        ->orderByDesc('created_at')
                        ->simplePaginate(20)->withQueryString();
                }
                $leadMetaByPhone = $this->resolveLeadMetaByNormalizedPhone(
                    collect($users->items())->pluck('phone')->filter()->all()
                );
                $users->setCollection(
                    $users->getCollection()->map(function ($user) use ($leadMetaByPhone) {
                        $normalized = $this->normalizeLeadPhone($user->phone ?? null);
                        $meta = $normalized ? ($leadMetaByPhone[$normalized] ?? null) : null;
                        $user->lead_id = $meta['primary_id'] ?? null;
                        $user->lead_count = $meta['count'] ?? 0;
                        $user->system_link = $this->resolveSystemLinkForRawPhone($user->phone ?? null);

                        return $user;
                    })
                );
                $usersError = null;
            } catch (\Throwable $e) {
                \Log::warning('WhatsApp users tab failed.', ['error' => $e->getMessage()]);
                $users = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 20);
                $usersError = $e->getMessage();
            }
            return $this->waConversationsIndexView($request, $tab, compact('users', 'usersError'));
        }

        if ($tab === 'quick_replies') {
            $this->authorize('whatsapp_message_template_update');

            $conversationTemplates = collect();
            if (Schema::hasTable('whatsapp_conversation_templates')) {
                $conversationTemplates = WhatsAppConversationTemplate::query()
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get();
            }

            return $this->waConversationsIndexView($request, $tab, compact('conversationTemplates'));
        }

        if ($tab === 'chat_config') {
            $this->authorize('whatsapp_message_template_update');

            $chatStatusesForConfig = collect();
            $chatTagsForConfig = collect();
            if (Schema::hasTable('whatsapp_chat_statuses')) {
                $chatStatusesForConfig = WhatsAppChatStatus::query()
                    ->orderBy('bucket')
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get();
            }
            if (Schema::hasTable('whatsapp_chat_tags')) {
                $chatTagsForConfig = WhatsAppChatTag::query()
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get();
            }

            return $this->waConversationsIndexView($request, $tab, compact(
                'chatStatusesForConfig',
                'chatTagsForConfig'
            ));
        }

        return redirect()->route('admin.whatsapp.conversations.index', ['channel' => SocialInboxChannel::current(), 'tab' => 'chats']);
    }

    /**
     * JSON: full user details + bookings for the "View more" modal (Neon only). Lookup by phone.
     */
    public function userDetails(Request $request): JsonResponse
    {
        $this->authorize('whatsapp_chat_view');

        $phone = $request->get('phone');
        if (empty($phone)) {
            return response()->json(['error' => 'Phone is required'], 400);
        }

        try {
            $user = WhatsAppUser::where('phone', $phone)->first();
            $bookings = collect();
            if ($user !== null) {
                $bookings = WhatsAppBooking::where('phone', $phone)
                    ->orderByDesc('created_at')
                    ->limit(50)
                    ->get()
                    ->map(fn ($b) => [
                        'id' => $b->id,
                        'booking_id' => $b->booking_id ?? $b->id,
                        'service' => $b->service ?? '—',
                        'status' => $b->status ?? '—',
                        'created_at' => $b->created_at?->format('M j, Y H:i'),
                    ]);
            }

            $userPayload = $user !== null
                ? array_merge(
                    $user->only(['phone', 'name', 'email', 'alternate_phone', 'address', 'type']),
                    [
                        'created_at' => $user->created_at?->format('M j, Y H:i'),
                        'updated_at' => $user->updated_at?->format('M j, Y H:i'),
                    ]
                )
                : [
                    'phone' => $phone,
                    'name' => null,
                    'email' => null,
                    'alternate_phone' => null,
                    'address' => null,
                    'type' => null,
                    'created_at' => null,
                    'updated_at' => null,
                ];
            $normalized = $this->normalizeLeadPhone($phone);
            $leads = $normalized
                ? Lead::where('phone_number', $normalized)
                    ->orderByDesc('id')
                    ->get(['id', 'lead_type', 'phone_number', 'name', 'date_time_of_lead_received', 'non_responsive_at'])
                : collect();
            $leadStatusMap = $this->buildLeadStatusMap($leads);
            $lead = $leads->first();

            return response()->json([
                'user' => $userPayload,
                'system_link' => $this->resolveSystemLinkForRawPhone($phone),
                'bookings' => $bookings,
                'lead' => $lead ? [
                    'id' => $lead->id,
                    'lead_type' => $lead->lead_type,
                    'phone_number' => $lead->phone_number,
                    'url' => route('admin.lead.show', $lead->id),
                    'is_open' => $leadStatusMap[$lead->id]['is_open'] ?? false,
                ] : null,
                'leads' => $leads->map(fn ($item) => [
                    'id' => $item->id,
                    'name' => $item->name,
                    'lead_type' => $item->lead_type,
                    'phone_number' => $item->phone_number,
                    'received_at' => $item->date_time_of_lead_received?->format('M j, Y H:i'),
                    'url' => route('admin.lead.show', $item->id),
                    'is_open' => $leadStatusMap[$item->id]['is_open'] ?? false,
                ])->values(),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Cancel a WhatsApp booking request (no system booking yet). Stores reason and sets status to CANCELLED.
     */
    public function cancelWhatsAppBooking(Request $request): RedirectResponse
    {
        $this->authorize('booking_add');

        $validated = $request->validate([
            'booking_id' => ['required', 'string', 'max:64'],
            'cancellation_reason' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $wa = WhatsAppBooking::query()->where('booking_id', $validated['booking_id'])->first();
        if (!$wa) {
            Toastr::error(translate('Not_found'));

            return redirect()->route('admin.whatsapp.conversations.index', ['channel' => SocialInboxChannel::current(), 'tab' => 'bookings']);
        }

        $linked = trim((string) ($wa->system_booking_id ?? ''));
        if ($linked !== '') {
            Toastr::error(translate('WhatsApp_booking_cannot_cancel_already_linked'));

            return redirect()->route('admin.whatsapp.conversations.index', ['channel' => SocialInboxChannel::current(), 'tab' => 'bookings']);
        }

        if ((string) ($wa->status ?? '') === WhatsAppBooking::STATUS_CANCELLED) {
            Toastr::warning(translate('WhatsApp_booking_already_cancelled'));

            return redirect()->route('admin.whatsapp.conversations.index', ['channel' => SocialInboxChannel::current(), 'tab' => 'bookings']);
        }

        $wa->status = WhatsAppBooking::STATUS_CANCELLED;
        $wa->cancellation_reason = $validated['cancellation_reason'];
        $wa->save();

        Cache::forget('whatsapp_bookings_page1_v3');

        Toastr::success(translate('WhatsApp_booking_cancelled'));

        return redirect()->route('admin.whatsapp.conversations.index', ['channel' => SocialInboxChannel::current(), 'tab' => 'bookings']);
    }

    /**
     * Staff action: create (or link) an open customer lead for a WhatsApp booking request.
     */
    public function createLeadForWhatsAppBooking(Request $request): RedirectResponse
    {
        $this->authorize('lead_add');

        $validated = $request->validate([
            'booking_id' => ['required', 'string', 'max:64'],
            'link_only' => ['nullable', 'boolean'],
        ]);
        $linkOnly = $request->boolean('link_only');

        $back = redirect()->route('admin.whatsapp.conversations.index', ['channel' => SocialInboxChannel::current(), 'tab' => 'bookings']);
        $wa = WhatsAppBooking::query()->where('booking_id', $validated['booking_id'])->first();
        if (! $wa) {
            Toastr::error(translate('Not_found'));

            return $back;
        }

        if (trim((string) ($wa->system_booking_id ?? '')) !== ''
            || (string) ($wa->status ?? '') === WhatsAppBooking::STATUS_CANCELLED) {
            Toastr::error(translate('WhatsApp_booking_lead_not_allowed'));

            return $back;
        }

        $lock = Cache::lock('whatsapp_booking_create_lead:'.$wa->phone, 30);
        if (! $lock->get()) {
            Toastr::warning(translate('WhatsApp_booking_lead_in_progress'));

            return $back;
        }

        try {
            $result = app(WhatsAppLeadLifecycleService::class)->createLeadForBooking($wa->fresh() ?? $wa, $linkOnly);
        } catch (\Throwable $e) {
            report($e);
            Toastr::error(translate('Something_went_wrong'));

            return $back;
        } finally {
            $lock->release();
        }

        if (! $result) {
            Toastr::error(translate($linkOnly ? 'WhatsApp_booking_open_lead_missing' : 'Phone_number_is_required'));

            return $back;
        }

        Cache::forget('whatsapp_bookings_page1_v3');
        Toastr::success(translate($result['created'] ? 'WhatsApp_booking_lead_created' : 'WhatsApp_booking_lead_linked'));

        return redirect()->route('admin.lead.show', $result['lead']->id);
    }

    public function cancelWhatsAppProviderLead(Request $request): RedirectResponse
    {
        $this->authorize('lead_add');

        $validated = $request->validate([
            'lead_id' => ['required', 'string', 'max:255'],
            'cancellation_reason' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $back = redirect()->route('admin.whatsapp.conversations.index', ['channel' => SocialInboxChannel::current(), 'tab' => 'leads']);
        $providerLead = ProviderLead::query()->where('lead_id', $validated['lead_id'])->first();
        if (! $providerLead) {
            Toastr::error(translate('Not_found'));

            return $back;
        }
        if (! $providerLead->isAwaitingStaff()) {
            Toastr::error(translate('WhatsApp_provider_lead_not_allowed'));

            return $back;
        }

        $providerLead->status = ProviderLead::STATUS_CANCELLED;
        $providerLead->cancellation_reason = $validated['cancellation_reason'];
        $providerLead->save();
        Cache::forget('whatsapp_leads_page1_v2');

        Toastr::success(translate('WhatsApp_provider_lead_cancelled'));

        return $back;
    }

    /**
     * Staff action: open the existing CRM lead for a WhatsApp provider request and mark the request handled.
     */
    public function linkWhatsAppProviderLead(Request $request): RedirectResponse
    {
        $this->authorize('lead_add');

        $validated = $request->validate([
            'lead_id' => ['required', 'string', 'max:255'],
        ]);

        $back = redirect()->route('admin.whatsapp.conversations.index', ['channel' => SocialInboxChannel::current(), 'tab' => 'leads']);
        $providerLead = ProviderLead::query()->where('lead_id', $validated['lead_id'])->first();
        if (! $providerLead) {
            Toastr::error(translate('Not_found'));

            return $back;
        }
        if (! $providerLead->isAwaitingStaff()) {
            if ($providerLead->crm_lead_id && Lead::query()->whereKey($providerLead->crm_lead_id)->exists()) {
                return redirect()->route('admin.lead.show', $providerLead->crm_lead_id);
            }
            Toastr::error(translate('WhatsApp_provider_lead_not_allowed'));

            return $back;
        }

        $lock = Cache::lock('whatsapp_provider_lead_create_lead:'.$providerLead->phone, 30);
        if (! $lock->get()) {
            Toastr::warning(translate('WhatsApp_booking_lead_in_progress'));

            return $back;
        }

        try {
            $lifecycle = app(WhatsAppLeadLifecycleService::class);
            $openId = $lifecycle->openLeadIdsForProviderLeads([$providerLead])[(string) $providerLead->lead_id] ?? null;
            $lead = $openId ? Lead::query()->find($openId) : null;
            if ($lead) {
                $lifecycle->markProviderLeadHandled($providerLead, $lead);
            }
        } catch (\Throwable $e) {
            report($e);
            Toastr::error(translate('Something_went_wrong'));

            return $back;
        } finally {
            $lock->release();
        }

        if (! $lead) {
            Toastr::error(translate('WhatsApp_booking_open_lead_missing'));

            return $back;
        }

        Toastr::success(translate('WhatsApp_provider_lead_linked'));

        return redirect()->route('admin.lead.show', $lead->id);
    }

    /**
     * Legacy standalone chat URL. Always open the inbox with that thread selected.
     */
    public function chat(Request $request): RedirectResponse
    {
        $this->authorize('whatsapp_chat_view');

        $params = [
            'channel' => SocialInboxChannel::current(),
            'tab' => 'chats',
        ];
        $phone = trim((string) $request->get('phone', ''));
        if ($phone !== '') {
            $params['phone'] = $phone;
        }
        $focusMessageId = trim((string) $request->get('focus_message_id', ''));
        if ($focusMessageId !== '') {
            $params['focus_message_id'] = $focusMessageId;
        }

        return redirect()->route('admin.whatsapp.conversations.index', $params);
    }

    /**
     * Ensure the number is well-formed, then (when Cloud is configured) confirm with Meta that the user is on WhatsApp
     * before redirecting to the conversations UI. Existing inbound threads skip Graph checks.
     */
    public function prepareOpenChat(Request $request): JsonResponse
    {
        $this->authorize('whatsapp_chat_view');

        $data = $request->validate([
            'phone' => 'required|string|max:50',
        ]);

        $rawPhone = trim((string) $data['phone']);
        $normalized = $this->whatsAppCloud->normalizeRecipientPhone($rawPhone);
        if ($normalized === null) {
            return response()->json([
                'ok' => false,
                'message' => translate('whatsapp_invalid_phone_format'),
                'code' => 'invalid_phone_format',
            ], 422);
        }

        $threadPhone = $this->resolveWhatsappThreadPhoneKey($rawPhone, $normalized);
        $phoneKeys = [$rawPhone, $normalized, $threadPhone];

        $token = (string) config('services.whatsapp_cloud.token');
        $phoneId = (string) config('services.whatsapp_cloud.phone_id');
        $cloudOk = $token !== '' && $phoneId !== '';
        $useContacts = (bool) config('services.whatsapp_cloud.open_chat_use_contacts', true);
        $probeEnabled = (bool) config('services.whatsapp_cloud.open_chat_probe_enabled', true);
        $probeAfterContacts = (bool) config('services.whatsapp_cloud.open_chat_probe_fallback_after_contacts', false);
        $allowBypass = (bool) config('services.whatsapp_cloud.allow_open_without_graph_verify', false);

        $hasInbound = $this->whatsappThreadHasInboundMessage($phoneKeys);

        if (!$hasInbound && !$cloudOk && !$allowBypass) {
            return response()->json([
                'ok' => false,
                'message' => translate('whatsapp_open_requires_cloud_api'),
                'code' => 'cloud_not_configured',
            ], 422);
        }

        $verifyNeeded = !$hasInbound && $cloudOk && !$allowBypass;
        $hasVerifyMethod = $useContacts || $probeEnabled;

        if ($verifyNeeded && !$hasVerifyMethod) {
            return response()->json([
                'ok' => false,
                'message' => translate('whatsapp_open_verify_method_required'),
                'code' => 'verify_method_required',
            ], 422);
        }

        if ($verifyNeeded) {
            $probeErr = null;
            $probeCtx = null;
            $accepted = false;

            if ($useContacts) {
                $accepted = $this->whatsAppCloud->checkRecipientRegisteredViaContacts($normalized, $probeErr, $probeCtx);
                if (!$accepted && $probeAfterContacts && $probeEnabled) {
                    $probeErr = null;
                    $probeCtx = null;
                    $accepted = $this->whatsAppCloud->probeRecipientAcceptsWhatsApp($normalized, $probeErr, $probeCtx);
                }
            } elseif ($probeEnabled) {
                $accepted = $this->whatsAppCloud->probeRecipientAcceptsWhatsApp($normalized, $probeErr, $probeCtx);
            }

            if (!$accepted) {
                if ($probeErr === 'not_on_whatsapp') {
                    return response()->json([
                        'ok' => false,
                        'message' => translate('whatsapp_number_not_registered'),
                        'code' => 'not_on_whatsapp',
                    ], 422);
                }

                return response()->json([
                    'ok' => false,
                    'message' => translate('whatsapp_open_chat_verify_failed'),
                    'code' => 'verify_failed',
                ], 422);
            }

            $threadPhone = $this->resolveWhatsappThreadPhoneKey($rawPhone, $normalized);
        }

        if ($request->user()?->can('whatsapp_chat_assign')) {
            $this->persistChatHandler(
                $threadPhone,
                $request->user() ? (string) $request->user()->id : Lead::HANDLED_BY_AI,
                syncOpenLead: true
            );
        }

        return response()->json([
            'ok' => true,
            'redirect_url' => route('admin.whatsapp.conversations.index', [
                'channel' => SocialInboxChannel::current(),
                'tab' => 'chats',
                'phone' => $threadPhone,
            ]),
            'phone' => $threadPhone,
        ]);
    }

    /**
     * Send reply (agent message) for a phone. Saves to messages table with direction OUT.
     */
    public function sendReply(Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('whatsapp_chat_send_message');

        $request->validate([
            'phone' => 'required|string|max:50',
            'body' => 'nullable|string|max:4096',
            'reply_to_wa_message_id' => 'nullable|string|max:255',
            // Support both single and multiple attachments from the UI
            'attachment' => 'nullable|file|max:10240',
            'attachments' => 'nullable|array',
            'attachments.*' => 'file|max:10240',
        ]);

        $whatsAppError = null;
        $sentToWhatsApp = false;
        $whatsappGraph = null;

        $rawPhone = trim((string) $request->input('phone'));
        $inboxChannel = SocialInboxChannel::current();
        if (str_starts_with($rawPhone, 'FB_')) {
            $graphTo = substr($rawPhone, 3);
        } elseif (str_starts_with($rawPhone, 'IG_')) {
            $graphTo = substr($rawPhone, 3);
        } else {
            $graphTo = $this->whatsAppCloud->normalizeRecipientPhone($rawPhone);
        }
        if ($graphTo === null || $graphTo === '') {
            $whatsAppError = 'invalid_phone';
            Toastr::error(translate('Invalid_whatsapp_phone'));
            if ($request->wantsJson()) {
                return response()->json([
                    'message' => 'OK',
                    'whatsapp_sent' => false,
                    'whatsapp_error' => $whatsAppError,
                    'whatsapp_graph' => ['stage' => 'validate', 'raw_input' => $rawPhone],
                ]);
            }

            return redirect()->route('admin.whatsapp.conversations.chat', ['channel' => SocialInboxChannel::current(), 'phone' => $rawPhone]);
        }

        // Keep message rows on the same `phone` string as existing DB thread (full value from list `data-phone`),
        // while Graph API `to` always uses normalized digits ($graphTo).
        $threadPhone = $this->resolveWhatsappThreadPhoneKey($rawPhone, $graphTo);
        $this->authorizeWhatsappThreadSend($threadPhone);
        $messagesTable = config('whatsappmodule.tables.messages', 'whatsapp_messages');
        $replyToWa = trim((string) $request->input('reply_to_wa_message_id', ''));
        if ($replyToWa !== '' && !DB::table($messagesTable)->where('phone', $threadPhone)->where('channel', $inboxChannel)->where('wa_message_id', $replyToWa)->exists()) {
            $replyToWa = '';
        }
        $replyGraphId = $replyToWa !== '' ? $replyToWa : null;

        $messagingWindow = $this->buildMessagingWindowPayloadForThreadPhone($threadPhone);
        $body = trim((string) $request->input('body', ''));
        $hasFiles = $request->hasFile('attachments') || $request->hasFile('attachment');
        // WhatsApp Cloud API has a 24h free-form session window; Messenger/IG do not use this restriction.
        if ($inboxChannel === SocialInboxChannel::WHATSAPP && !$messagingWindow['session_open'] && ($body !== '' || $hasFiles)) {
            Toastr::error(translate('whatsapp_session_window_closed_server'));
            if ($request->wantsJson()) {
                return response()->json([
                    'message' => 'OK',
                    'whatsapp_sent' => false,
                    'whatsapp_error' => 'whatsapp_session_window_closed',
                    'code' => 'whatsapp_session_window_closed',
                    'messaging_window' => $messagingWindow,
                ], 422);
            }

            return redirect()->route('admin.whatsapp.conversations.chat', ['channel' => SocialInboxChannel::current(), 'phone' => $threadPhone]);
        }

        try {
            $user = $request->user();

            // Normalise attachments: support attachments[] (multiple) and attachment (single)
            $files = [];
            if ($request->hasFile('attachments')) {
                $files = $request->file('attachments');
            } elseif ($request->hasFile('attachment')) {
                $files = [$request->file('attachment')];
            }

            if (empty($files)) {
                // Text-only message
                $message = new WhatsAppMessage();
                $message->phone = $threadPhone;
                $message->message_text = $body;
                $message->direction = 'OUT';
                $message->message_type = 'TEXT';
                $message->reply_to_wa_message_id = $replyGraphId;
                if ($user) {
                    $message->sent_by_id = $user->id;
                }
                $message->save();

                $metaOut = app(MetaSocialOutboundService::class);
                if ($inboxChannel === SocialInboxChannel::WHATSAPP) {
                    $waId = $this->whatsAppCloud->sendOutbound($graphTo, $body, null, $whatsAppError, $whatsappGraph, $replyGraphId);
                } elseif ($inboxChannel === SocialInboxChannel::FACEBOOK) {
                    $waId = $metaOut->sendMessengerText($graphTo, $body, $whatsAppError, $whatsappGraph);
                } else {
                    $waId = $metaOut->sendInstagramText($graphTo, $body, $whatsAppError, $whatsappGraph);
                }
                $sentToWhatsApp = $waId !== null;
                if ($waId !== null) {
                    $message->wa_message_id = $waId;
                    $message->status = 'sent';
                    $message->status_detail = null;
                    $message->status_updated_at = now();
                    $message->save();
                } else {
                    $this->markWhatsAppMessageSendFailed($message, $whatsAppError, $whatsappGraph);
                }
            } else {
                if ($inboxChannel !== SocialInboxChannel::WHATSAPP) {
                    Toastr::error('Attachments are only available for the WhatsApp channel.');
                    if ($request->wantsJson()) {
                        return response()->json([
                            'message' => 'OK',
                            'whatsapp_sent' => false,
                            'whatsapp_error' => 'attachments_not_supported_for_channel',
                            'whatsapp_graph' => ['stage' => 'validate'],
                        ], 422);
                    }

                    return redirect()->route('admin.whatsapp.conversations.chat', ['channel' => SocialInboxChannel::current(), 'phone' => $threadPhone]);
                }
                // One WhatsAppMessage per attachment; caption only on the first media message
                foreach ($files as $index => $file) {
                    $path = \Modules\WhatsAppModule\Support\WhatsAppConversationMedia::storeUploadedFile($file);
                    if ($path === null) {
                        Toastr::error(translate('File upload failed. Please check S3 credentials.'));
                        continue;
                    }
                    $ext = strtolower($file->getClientOriginalExtension() ?: pathinfo($path, PATHINFO_EXTENSION));
                    $storedMediaType = strtoupper($this->whatsAppCloud->mediaTypeFromExtension($ext));

                    $message = new WhatsAppMessage();
                    $message->phone = $threadPhone;
                    $message->direction = 'OUT';
                    $message->message_type = $storedMediaType;
                    $message->media_path = $path;
                    $message->message_text = $body !== '' && $index === 0 ? $body : $file->getClientOriginalName();
                    $message->reply_to_wa_message_id = ($replyGraphId !== null && $index === 0) ? $replyGraphId : null;
                    if ($user) {
                        $message->sent_by_id = $user->id;
                    }
                    $message->save();

                    $caption = $body !== '' && $index === 0 ? $body : '';
                    $waCtx = ($replyGraphId !== null && $index === 0) ? $replyGraphId : null;
                    $waId = $this->whatsAppCloud->sendOutbound($graphTo, $caption, $path, $whatsAppError, $whatsappGraph, $waCtx);
                    $sentToWhatsApp = $sentToWhatsApp || $waId !== null;
                    if ($waId !== null) {
                        $message->wa_message_id = $waId;
                        $message->status = 'sent';
                        $message->status_detail = null;
                        $message->status_updated_at = now();
                        $message->save();
                    } else {
                        $this->markWhatsAppMessageSendFailed($message, $whatsAppError, $whatsappGraph);
                    }
                }
            }

            if ($request->user()) {
                $this->persistChatHandler($threadPhone, (string) $request->user()->id, syncOpenLead: true);
            }

            WhatsAppActiveChatsListCache::forgetAll();
            foreach (array_unique(array_filter([$threadPhone, $rawPhone, $graphTo])) as $p) {
                WhatsAppActiveChatsListCache::forgetChatFull($p);
            }
            if ($sentToWhatsApp) {
                $sentLabel = match ($inboxChannel) {
                    SocialInboxChannel::FACEBOOK => 'Facebook Messenger',
                    SocialInboxChannel::INSTAGRAM => 'Instagram',
                    default => 'WhatsApp',
                };
                Toastr::success('Reply sent to '.$sentLabel.'.');
            } else {
                Toastr::warning('Reply saved, but the messaging API failed.');
            }
        } catch (\Throwable $e) {
            Toastr::error('Failed to send reply.');
            $whatsAppError = $whatsAppError ?: $e->getMessage();
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'OK',
                'whatsapp_sent' => $sentToWhatsApp,
                'whatsapp_error' => $whatsAppError,
                'whatsapp_graph' => $whatsappGraph,
            ]);
        }

        return redirect()->route('admin.whatsapp.conversations.chat', ['channel' => SocialInboxChannel::current(), 'phone' => $threadPhone]);
    }

    /**
     * React to a specific message in the thread (WhatsApp Cloud API). Updates stored `reactions` on success.
     */
    public function sendMessageReaction(Request $request): JsonResponse
    {
        $this->authorize('whatsapp_chat_send_message');

        if (SocialInboxChannel::current() !== SocialInboxChannel::WHATSAPP) {
            return response()->json(['ok' => false, 'error' => 'reactions_whatsapp_only'], 501);
        }

        $data = $request->validate([
            'phone' => 'required|string|max:50',
            'target_wa_message_id' => 'required|string|max:255',
            'emoji' => 'nullable|string|max:32',
        ]);

        $rawPhone = trim((string) $data['phone']);
        $graphTo = $this->whatsAppCloud->normalizeRecipientPhone($rawPhone);
        if ($graphTo === null) {
            return response()->json([
                'ok' => false,
                'error' => 'invalid_phone',
            ], 422);
        }

        $threadPhone = $this->resolveWhatsappThreadPhoneKey($rawPhone, $graphTo);
        $this->authorizeWhatsappThreadSend($threadPhone);

        $target = WhatsAppMessage::query()
            ->where('phone', $threadPhone)
            ->where('wa_message_id', $data['target_wa_message_id'])
            ->first();

        if (!$target) {
            return response()->json(['ok' => false, 'error' => 'message_not_found'], 404);
        }

        if (strtoupper((string) $target->direction) !== 'IN') {
            return response()->json(['ok' => false, 'error' => 'reactions_only_inbound'], 422);
        }

        $emoji = trim((string) ($data['emoji'] ?? ''));
        if ($emoji !== '' && mb_strlen($emoji) > 16) {
            return response()->json(['ok' => false, 'error' => 'invalid_emoji'], 422);
        }

        $err = null;
        $graph = null;
        $ok = $this->whatsAppCloud->sendReaction($graphTo, $data['target_wa_message_id'], $emoji, $err, $graph);

        if (!$ok) {
            return response()->json([
                'ok' => false,
                'error' => $err ?? 'send_failed',
                'whatsapp_graph' => $graph,
            ], 502);
        }

        $reactions = is_array($target->reactions) ? $target->reactions : [];
        if ($emoji === '') {
            unset($reactions['agent']);
        } else {
            $reactions['agent'] = $emoji;
        }
        if ($reactions === []) {
            $target->reactions = null;
        } else {
            $target->reactions = $reactions;
        }
        $target->save();

        WhatsAppActiveChatsListCache::forgetAll();
        foreach (array_unique(array_filter([$threadPhone, $rawPhone, $graphTo])) as $p) {
            WhatsAppActiveChatsListCache::forgetChatFull($p);
        }

        return response()->json([
            'ok' => true,
            'reactions' => $target->reactions ?? [],
            'whatsapp_graph' => $graph,
        ]);
    }

    /**
     * Graph did not return a message id — keep row for audit but mark so UI is not mistaken for delivered.
     *
     * @param  array<string, mixed>|null  $graphContext
     */
    private function markWhatsAppMessageSendFailed(WhatsAppMessage $message, ?string $error, ?array $graphContext): void
    {
        $parts = [];
        if ($error !== null && $error !== '') {
            $parts[] = $error;
        }
        if ($graphContext !== null && $graphContext !== []) {
            $encoded = json_encode($graphContext, JSON_UNESCAPED_UNICODE);
            if ($encoded !== false) {
                $parts[] = $encoded;
            }
        }
        $detail = $parts !== [] ? implode(' ', $parts) : 'send_failed';
        $message->status = 'failed';
        $message->status_detail = mb_substr($detail, 0, 6000);
        $message->status_updated_at = now();
        $message->save();
    }

    private function persistChatHandler(string $threadPhone, string $handledBy, bool $syncOpenLead = false): void
    {
        $waUser = WhatsAppUser::firstOrNew([
            'phone' => $threadPhone,
            'channel' => SocialInboxChannel::current(),
        ]);
        if (empty($waUser->channel)) {
            $waUser->channel = SocialInboxChannel::current();
        }

        $previousHandler = $waUser->exists ? ($waUser->handled_by ?? null) : null;
        $newHandler = (string) $handledBy;
        if ($newHandler !== '' && strcasecmp($newHandler, Lead::HANDLED_BY_AI) !== 0 && ! Lead::assigneeIsStaff($newHandler)) {
            return;
        }
        $handlerChanged = (string) ($previousHandler ?? '') !== $newHandler;

        $waUser->handled_by = $newHandler;
        $waUser->human_support_requested_at = null;
        $waUser->save();

        // Open-chat / reply / template-send all go through here — must log assignment
        // changes or daily report WA-assigned metrics stay empty on Live.
        if ($handlerChanged && Lead::assigneeIsStaff($newHandler)) {
            app(StaffActivityLogger::class)->logWhatsAppAssigned(
                $newHandler,
                $threadPhone,
                $previousHandler !== null ? (string) $previousHandler : null,
                $newHandler,
                ['source' => 'persist_chat_handler']
            );
        }

        if ($syncOpenLead) {
            app(LeadWhatsAppAssignmentSyncService::class)->onChatHandlerAssigned($threadPhone, $handledBy);
        }

        WhatsAppActiveChatsListCache::forgetAll();
        WhatsAppActiveChatsListCache::forgetChatFull($threadPhone);
    }

    /**
     * Match the exact `phone` column used in whatsapp_messages so OUT rows stay in the same thread as IN (from DB / data-phone).
     */
    private function resolveWhatsappThreadPhoneKey(string $rawSubmitted, string $normalizedDigits): string
    {
        $raw = trim($rawSubmitted);
        $table = config('whatsappmodule.tables.messages', 'whatsapp_messages');
        $ch = SocialInboxChannel::current();
        $candidates = WhatsAppThreadPhoneKeys::keys($raw);
        if ($normalizedDigits !== '') {
            $candidates = array_values(array_unique(array_merge(
                $candidates,
                WhatsAppThreadPhoneKeys::keys($normalizedDigits)
            )));
        }
        foreach ($candidates as $candidate) {
            if (DB::table($table)->where('phone', $candidate)->where('channel', $ch)->exists()) {
                return $candidate;
            }
        }

        $digits = preg_replace('/\D+/', '', $raw) ?: '';
        $last10 = strlen($digits) >= 10 ? substr($digits, -10) : $digits;
        if ($last10 !== '') {
            $hit = DB::table($table)
                ->where('channel', $ch)
                ->where('phone', 'like', '%'.$last10)
                ->orderByDesc('created_at')
                ->value('phone');
            if (is_string($hit) && $hit !== '') {
                return $hit;
            }
        }

        return $normalizedDigits !== '' ? $normalizedDigits : $raw;
    }

    /**
     * @param  array<int, string|null>  $phoneKeys
     */
    private function whatsappThreadHasInboundMessage(array $phoneKeys): bool
    {
        $keys = array_values(array_unique(array_filter($phoneKeys, static fn ($p) => $p !== null && $p !== '')));
        if ($keys === []) {
            return false;
        }
        $table = config('whatsappmodule.tables.messages', 'whatsapp_messages');
        try {
            return DB::table($table)
                ->whereIn('phone', $keys)
                ->where('channel', SocialInboxChannel::current())
                ->whereRaw("UPPER(COALESCE(direction, '')) = 'IN'")
                ->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * WhatsApp Cloud API allows session (free-form) replies for 24 hours after the customer's last inbound message.
     *
     * @return array{session_open: bool, last_customer_message_at: ?string, window_expires_at: ?string}
     */
    private function buildMessagingWindowPayloadForThreadPhone(string $threadPhone): array
    {
        $table = config('whatsappmodule.tables.messages', 'whatsapp_messages');
        try {
            $lastIn = DB::table($table)
                ->where('phone', $threadPhone)
                ->where('channel', SocialInboxChannel::current())
                ->whereRaw("UPPER(COALESCE(direction, '')) = 'IN'")
                ->orderByDesc('created_at')
                ->value('created_at');
        } catch (\Throwable $e) {
            return [
                'session_open' => false,
                'last_customer_message_at' => null,
                'window_expires_at' => null,
            ];
        }

        if ($lastIn === null || $lastIn === '') {
            return [
                'session_open' => false,
                'last_customer_message_at' => null,
                'window_expires_at' => null,
            ];
        }

        $lastAt = \Carbon\Carbon::parse($lastIn);
        $sessionOpen = $lastAt->greaterThan(now()->subHours(24));

        return [
            'session_open' => $sessionOpen,
            'last_customer_message_at' => $lastAt->toIso8601String(),
            'window_expires_at' => $lastAt->copy()->addHours(24)->toIso8601String(),
        ];
    }

    /**
     * Approved templates from Meta (for re-engagement when the 24h session window is closed).
     */
    public function chatWabaTemplates(Request $request): JsonResponse
    {
        $this->authorize('whatsapp_chat_view');

        if (SocialInboxChannel::current() !== SocialInboxChannel::WHATSAPP) {
            return response()->json([
                'ok' => true,
                'templates' => [],
            ]);
        }

        $err = null;
        [$raw] = $this->whatsAppCloud->fetchMessageTemplates($err);
        if ($err !== null) {
            return response()->json([
                'ok' => false,
                'error' => $err,
                'templates' => [],
            ], 502);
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
            if (!is_array($t)) {
                continue;
            }
            if (strtoupper((string) ($t['status'] ?? '')) !== 'APPROVED') {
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
            } elseif ($isProvider) {
                $group = 'provider';
            } else {
                $group = 'customer';
            }
            $lang = WhatsAppCloudService::languageCodeFromGraphTemplateRow($t);
            if ($lang === '') {
                $lang = 'en';
            }
            $components = is_array($t['components'] ?? null) ? $t['components'] : [];
            $bodyPlan = WhatsAppCloudService::resolveBodyParameterPlanFromTemplate($t);
            $headerTextPlan = WhatsAppCloudService::resolveHeaderTextParameterPlanFromTemplate($t);
            $headerMedia = WhatsAppCloudService::headerMediaFormatFromComponents($components);
            $label = ucwords(trim(preg_replace('/_+/', ' ', $name) ?? $name));
            $out[] = [
                'name' => $name,
                'label' => $label,
                'group' => $group,
                'language' => $lang,
                'category' => (string) ($t['category'] ?? ''),
                'body_parameter_format' => $bodyPlan['format'],
                'body_named_param_names' => $bodyPlan['named_param_names'],
                'body_placeholder_count' => $bodyPlan['positional_count'],
                'body_text' => WhatsAppCloudService::bodyTextFromComponents($components),
                'header_text_parameter_format' => $headerTextPlan['format'],
                'header_named_param_names' => $headerTextPlan['named_param_names'],
                'header_text_placeholder_count' => $headerTextPlan['positional_count'],
                'header_media_format' => $headerMedia,
                'preview' => WhatsAppCloudService::previewTextFromComponents($components),
            ];
        }

        $groupRank = ['recommended' => 0, 'customer' => 1, 'provider' => 2];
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

            return ($aUtil <=> $bUtil) ?: strcmp($a['name'] . $a['language'], $b['name'] . $b['language']);
        });

        return response()->json([
            'ok' => true,
            'templates' => array_values($out),
        ]);
    }

    /**
     * Autofill context (profile, linked leads, linked bookings) for Meta WhatsApp template variables.
     */
    public function chatTemplateContext(Request $request): JsonResponse
    {
        $this->authorize('whatsapp_chat_view');

        $phone = trim((string) $request->query('phone', ''));
        if ($phone === '') {
            return response()->json([
                'ok' => false,
                'context' => null,
            ], 422);
        }

        $preferredLeadId = $request->filled('lead_id') ? (int) $request->query('lead_id') : null;
        $preferredBookingId = $request->filled('booking_id') ? trim((string) $request->query('booking_id')) : null;

        $context = app(\Modules\WhatsAppModule\Services\WhatsAppTemplateContextService::class)->resolveFor(
            phone: $phone,
            preferredLeadId: $preferredLeadId,
            preferredBookingId: $preferredBookingId,
            agent: $request->user() instanceof User ? $request->user() : null,
        );

        return response()->json([
            'ok' => true,
            'context' => $context,
        ]);
    }

    /**
     * @return array{0: ?array, 1: ?string} [template row from Graph, error code]
     */
    private function findApprovedWhatsAppTemplateRow(string $name, string $language): array
    {
        $err = null;
        [$raw] = $this->whatsAppCloud->fetchMessageTemplates($err);
        if ($err !== null) {
            return [null, $err];
        }

        foreach ($raw as $t) {
            if (!is_array($t)) {
                continue;
            }
            if (strtoupper((string) ($t['status'] ?? '')) !== 'APPROVED') {
                continue;
            }
            if (trim((string) ($t['name'] ?? '')) !== $name) {
                continue;
            }
            if (WhatsAppCloudService::languageCodeFromGraphTemplateRow($t) !== $language) {
                continue;
            }

            return [$t, null];
        }

        return [null, 'template_not_found'];
    }

    /**
     * Send an approved WhatsApp template to open or re-open a conversation (works outside the 24h session window).
     */
    public function sendChatTemplate(Request $request): JsonResponse
    {
        $this->authorize('whatsapp_chat_send_message');

        if (SocialInboxChannel::current() !== SocialInboxChannel::WHATSAPP) {
            return response()->json([
                'ok' => false,
                'error' => 'not_supported',
                'user_message' => translate('whatsapp_template_not_found_or_inactive'),
            ], 422);
        }

        $data = $request->validate([
            'phone' => 'required|string|max:50',
            'template_name' => 'required|string|max:512',
            'language' => 'required|string|max:32',
            'body_parameters' => 'nullable|array',
            'body_parameters.*' => 'nullable|string|max:4096',
            'header_text_parameters' => 'nullable|array',
            'header_text_parameters.*' => 'nullable|string|max:4096',
            'header_image_url' => 'nullable|string|max:2048',
        ]);

        $rawPhone = trim((string) $data['phone']);
        $graphTo = $this->whatsAppCloud->normalizeRecipientPhone($rawPhone);
        if ($graphTo === null) {
            return response()->json([
                'ok' => false,
                'error' => 'invalid_phone',
            ], 422);
        }

        $threadPhone = $this->resolveWhatsappThreadPhoneKey($rawPhone, $graphTo);
        $this->authorizeWhatsappThreadSend($threadPhone);

        [$templateRow, $tplErr] = $this->findApprovedWhatsAppTemplateRow(
            trim((string) $data['template_name']),
            (string) $data['language']
        );
        if ($tplErr !== null || $templateRow === null) {
            return response()->json([
                'ok' => false,
                'error' => $tplErr ?? 'template_not_found',
                'user_message' => translate('whatsapp_template_not_found_or_inactive'),
            ], 422);
        }

        $templateComponents = is_array($templateRow['components'] ?? null) ? $templateRow['components'] : [];
        $bodyPlan = WhatsAppCloudService::resolveBodyParameterPlanFromTemplate($templateRow);
        $headerTextPlan = WhatsAppCloudService::resolveHeaderTextParameterPlanFromTemplate($templateRow);
        $bodyCount = (int) ($bodyPlan['positional_count'] ?? 0);
        $headerTextCount = (int) ($headerTextPlan['positional_count'] ?? 0);
        $headerMediaFmt = WhatsAppCloudService::headerMediaFormatFromComponents($templateComponents);

        $sanitizeParam = static function ($v): string {
            $s = preg_replace('/[\r\n\t]+/', ' ', (string) $v) ?? (string) $v;
            $s = preg_replace('/ {2,}/', ' ', $s) ?? $s;

            return trim($s);
        };

        $bodyStrings = array_values(array_map($sanitizeParam, $data['body_parameters'] ?? []));
        if (count($bodyStrings) !== $bodyCount) {
            return response()->json([
                'ok' => false,
                'error' => 'body_parameter_count_mismatch',
                'expected_body_vars' => $bodyCount,
                'user_message' => translate('whatsapp_template_body_vars_wrong_count'),
            ], 422);
        }

        $headerTextStrings = array_values(array_map($sanitizeParam, $data['header_text_parameters'] ?? []));
        if (count($headerTextStrings) !== $headerTextCount) {
            return response()->json([
                'ok' => false,
                'error' => 'header_text_parameter_count_mismatch',
                'expected_header_text_vars' => $headerTextCount,
                'user_message' => translate('whatsapp_template_header_text_vars_wrong_count'),
            ], 422);
        }

        if ($bodyCount > 0) {
            foreach ($bodyStrings as $s) {
                if (trim($s) === '') {
                    return response()->json([
                        'ok' => false,
                        'error' => 'body_parameter_empty',
                        'user_message' => translate('whatsapp_template_fill_all_body_variables'),
                    ], 422);
                }
            }
        }
        if ($headerTextCount > 0) {
            foreach ($headerTextStrings as $s) {
                if (trim($s) === '') {
                    return response()->json([
                        'ok' => false,
                        'error' => 'header_text_parameter_empty',
                        'user_message' => translate('whatsapp_template_fill_all_header_variables'),
                    ], 422);
                }
            }
        }

        $headerMediaUrl = trim((string) ($data['header_image_url'] ?? ''));
        if ($headerMediaFmt !== null && $headerTextCount === 0) {
            if ($headerMediaUrl === '' || ! filter_var($headerMediaUrl, FILTER_VALIDATE_URL)) {
                return response()->json([
                    'ok' => false,
                    'error' => 'header_media_url_required',
                    'user_message' => translate('whatsapp_template_header_media_url_required'),
                ], 422);
            }
        }

        $whatsAppError = null;
        $whatsappGraph = null;
        $waId = $this->whatsAppCloud->sendTemplateMessage(
            $graphTo,
            $data['template_name'],
            $data['language'],
            $bodyStrings,
            $whatsAppError,
            $whatsappGraph,
            $headerTextStrings,
            $headerMediaUrl !== '' ? $headerMediaUrl : null,
            $headerMediaFmt,
            $bodyPlan,
            $headerTextPlan,
        );

        if ($waId === null) {
            $graphMsg = WhatsAppCloudService::graphErrorMessageFromContext($whatsappGraph);

            return response()->json([
                'ok' => false,
                'error' => $whatsAppError ?? 'send_failed',
                'whatsapp_graph' => $whatsappGraph,
                'user_message' => $graphMsg ?? translate('whatsapp_template_send_failed'),
            ], 502);
        }

        try {
            $message = new WhatsAppMessage();
            $message->phone = $threadPhone;
            $message->direction = 'OUT';
            $message->message_type = 'TEMPLATE';
            $titleLine = __('lang.whatsapp_template_conversation_title', [
                'name' => $data['template_name'],
                'language' => $data['language'],
            ]);
            $customerPreview = WhatsAppCloudService::renderTemplateMessageAsSeenByCustomer(
                $templateRow,
                $headerTextStrings,
                $bodyStrings,
                $headerMediaUrl !== '' ? $headerMediaUrl : null,
                $headerMediaFmt,
                $bodyPlan,
                $headerTextPlan
            );
            if (trim($customerPreview) !== '') {
                $message->message_text = $titleLine."\n\n".$customerPreview;
            } else {
                $sections = [];
                if ($headerTextStrings !== []) {
                    $sections[] = translate('whatsapp_template_section_header_vars')."\n".implode("\n", $headerTextStrings);
                }
                if ($bodyStrings !== []) {
                    $sections[] = translate('whatsapp_template_section_body_vars')."\n".implode("\n", $bodyStrings);
                }
                if ($headerMediaUrl !== '') {
                    $sections[] = translate('whatsapp_template_section_media')."\n".$headerMediaUrl;
                }
                $message->message_text = $titleLine.($sections === [] ? '' : "\n\n".implode("\n\n", $sections));
            }
            $message->wa_message_id = $waId;
            $message->status = 'sent';
            $message->status_detail = null;
            $message->status_updated_at = now();
            if ($request->user()) {
                $message->sent_by_id = $request->user()->id;
            }
            $message->save();

            if ($request->user()) {
                $this->persistChatHandler($threadPhone, (string) $request->user()->id, syncOpenLead: true);
            }

            WhatsAppActiveChatsListCache::forgetAll();
            foreach (array_unique(array_filter([$threadPhone, $rawPhone, $graphTo])) as $p) {
                WhatsAppActiveChatsListCache::forgetChatFull($p);
            }
        } catch (\Throwable $e) {
            \Log::warning('WhatsApp chat template persist failed', [
                'phone' => $threadPhone,
                'error' => $e->getMessage(),
            ]);
        }

        return response()->json([
            'ok' => true,
            'wa_message_id' => $waId,
            'messaging_window' => $this->buildMessagingWindowPayloadForThreadPhone($threadPhone),
        ]);
    }

    /**
     * AJAX: get messages for a phone. Optional: booking_link and conversation_state for right panel.
     * Caches full response per phone to avoid Neon round trips on repeat opens.
     */
    public function chatMessages(Request $request): JsonResponse
    {
        $this->authorize('whatsapp_chat_view');

        $rawRequestPhone = trim((string) $request->get('phone'));
        if ($rawRequestPhone === '') {
            return response()->json(['data' => []], 400);
        }

        $normalizedForThread = $this->whatsAppCloud->normalizeRecipientPhone($rawRequestPhone);
        $phone = $normalizedForThread !== null
            ? $this->resolveWhatsappThreadPhoneKey($rawRequestPhone, $normalizedForThread)
            : $rawRequestPhone;

        if ($request->boolean('full') || $request->boolean('mark_seen')) {
            try {
                app(\Modules\AdminModule\Services\StaffActivityTracker::class)->logWhatsAppThreadOpen(auth()->user(), $phone);
            } catch (\Throwable) {
            }
        }

        $focusMessageId = (int) $request->get('focus_message_id', 0);
        $hasFocus = $focusMessageId > 0;

        $cacheKey = WhatsAppActiveChatsListCache::chatFullCacheKey($phone);
        $ttlChat = config('whatsappmodule.cache_ttl_chat', 20);
        $markSeen = $request->boolean('mark_seen');
        if ($request->boolean('full') && !$markSeen && $ttlChat > 0 && !$hasFocus) {
            $cached = Cache::get($cacheKey);
            if ($cached !== null) {
                $cached['messaging_window'] = $this->buildMessagingWindowPayloadForThreadPhone($phone);

                return response()->json($cached);
            }
        }

        $table = config('whatsappmodule.tables.messages', 'whatsapp_messages');
        $limit = min((int) $request->get('limit', config('whatsappmodule.messages_limit', 100)), 200);

        $mapRow = static function ($row): array {
            $row = (array) $row;
            $text = $row['message_text'] ?? '';
            $created = $row['created_at'] ?? null;
            if ($created !== null && $created !== '') {
                $created = WhatsAppMessageTime::toDisplayIso($created) ?? $created;
            }
            $sentBy = $row['sent_by'] ?? null;
            $first = $row['first_name'] ?? null;
            $last = $row['last_name'] ?? null;
            $fullName = trim(trim((string) $first) . ' ' . trim((string) $last));
            if ($fullName !== '') {
                $sentBy = $fullName;
            }

            $mediaPath = $row['media_path'] ?? null;
            $mediaUrl = \Modules\WhatsAppModule\Support\WhatsAppConversationMedia::url(
                is_string($mediaPath) ? $mediaPath : null
            );

            $rx = $row['reactions'] ?? null;
            if (is_string($rx) && $rx !== '') {
                $decoded = json_decode($rx, true);
                $rx = is_array($decoded) ? $decoded : [];
            } elseif (!is_array($rx)) {
                $rx = [];
            }

            return [
                'id' => $row['id'] ?? null,
                'phone' => $row['phone'] ?? '',
                'message_text' => $text,
                'body' => $text,
                'direction' => $row['direction'] ?? 'IN',
                'message_type' => $row['message_type'] ?? 'TEXT',
                'media_url' => $mediaUrl,
                'wa_message_id' => $row['wa_message_id'] ?? null,
                'reply_to_wa_message_id' => $row['reply_to_wa_message_id'] ?? null,
                'reactions' => $rx,
                'status' => $row['status'] ?? null,
                'status_detail' => $row['status_detail'] ?? null,
                'sent_by' => $sentBy,
                'created_at' => $created,
            ];
        };

        try {
            $selectCols = ['m.*', 'u.first_name', 'u.last_name'];
            $rows = null;

            if ($hasFocus) {
                $anchor = DB::table($table)->where('phone', $phone)->where('id', $focusMessageId)->first();
                if ($anchor && $anchor->created_at !== null) {
                    $before = DB::table($table . ' as m')
                        ->leftJoin('users as u', 'm.sent_by_id', '=', 'u.id')
                        ->where('m.phone', $phone)
                        ->where('m.created_at', '<=', $anchor->created_at)
                        ->orderByDesc('m.created_at')
                        ->limit(75)
                        ->get($selectCols);
                    $after = DB::table($table . ' as m')
                        ->leftJoin('users as u', 'm.sent_by_id', '=', 'u.id')
                        ->where('m.phone', $phone)
                        ->where('m.created_at', '>', $anchor->created_at)
                        ->orderBy('m.created_at')
                        ->limit(75)
                        ->get($selectCols);
                    $rows = collect($before)->reverse()->values()
                        ->concat($after)
                        ->unique(fn ($r) => $r->id)
                        ->values();
                }
            }

            if ($rows === null) {
                $rows = DB::table($table . ' as m')
                    ->leftJoin('users as u', 'm.sent_by_id', '=', 'u.id')
                    ->where('m.phone', $phone)
                    ->orderByDesc('m.created_at')
                    ->limit($limit)
                    ->get($selectCols);
            }

            $list = collect($rows)->map($mapRow)->reverse()->values()->all();
            $waToPreview = [];
            foreach ($list as $m) {
                if (!empty($m['wa_message_id'])) {
                    $t = (string) ($m['message_text'] ?? '');
                    $waToPreview[$m['wa_message_id']] = mb_strlen($t) > 160 ? mb_substr($t, 0, 160) . '…' : $t;
                }
            }
            foreach ($list as $k => $m) {
                $rid = $m['reply_to_wa_message_id'] ?? null;
                $list[$k]['reply_preview'] = ($rid && isset($waToPreview[$rid])) ? $waToPreview[$rid] : null;
            }
            $messages = $list;
        } catch (\Throwable $e) {
            \Log::warning('WhatsApp chatMessages failed.', ['phone' => $phone, 'raw' => $rawRequestPhone, 'error' => $e->getMessage()]);
            return response()->json(['data' => [], 'error' => 'Failed to load messages'], 500);
        }

        // If requested, mark all IN messages for this phone as seen by admin (full thread only).
        if ($markSeen) {
            try {
                DB::table($table)
                    ->where('phone', $phone)
                    ->where('direction', 'IN')
                    ->whereNull('admin_seen_at')
                    ->update([
                        'admin_seen_at' => now(),
                    ]);
                // Clear active chats cache so unread counts refresh.
                WhatsAppActiveChatsListCache::forgetAll();
                WhatsAppAdminUnread::forgetCache();
            } catch (\Throwable $e) {
                \Log::warning('Failed to mark whatsapp messages as admin seen', [
                    'phone' => $phone,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $payload = [
            'data' => $messages,
            'thread_phone' => $phone,
            'requested_phone' => $rawRequestPhone,
        ];

        // Handler info: who currently owns this chat (AI or a specific admin)
        $handler = [
            'type' => 'AI',
            'id' => null,
            'name' => 'AI',
        ];
        $waUser = null;
        try {
            $waUser = WhatsAppUser::where('phone', $phone)->first();
            if ($waUser && $waUser->handled_by) {
                if ($waUser->handled_by === 'AI') {
                    $handler = ['type' => 'AI', 'id' => null, 'name' => 'AI'];
                } else {
                    $adminRow = DB::table('users')->where('id', $waUser->handled_by)->first();
                    $fullName = $adminRow
                        ? trim(($adminRow->first_name ?? '') . ' ' . ($adminRow->last_name ?? ''))
                        : null;
                    $handler = [
                        'type' => 'USER',
                        'id' => $waUser->handled_by,
                        'name' => $fullName ?: 'Agent',
                    ];
                }
            }
        } catch (\Throwable $e) {
            // ignore handler lookup failures
        }
        $payload['handler'] = $handler;
        $systemLink = $this->resolveSystemLinkForRawPhone($phone);
        $payload['system_link'] = $systemLink;
        $payload['display_line'] = $this->formatWhatsappChatDisplayLine(
            $phone,
            $waUser?->name,
            $systemLink
        );
        $payload['customer_name'] = $this->resolveContactNameForTemplates($waUser, $systemLink);
        $payload['ad_attribution'] = app(\Modules\WhatsAppModule\Services\WhatsAppCtwaAttributionService::class)
            ->payloadForUi($waUser);

        if ($request->boolean('full')) {
            $payload['booking_link'] = null;
            $payload['conversation_state'] = null;
            $bookingsTable = config('whatsappmodule.tables.bookings', 'whatsapp_bookings');
            $conversationTable = config('whatsappmodule.tables.conversation', 'whatsapp_conversations');
            try {
                $extra = DB::selectOne("
                    SELECT
                        (SELECT row_to_json(b) FROM (
                            SELECT booking_id, id FROM {$bookingsTable} WHERE phone = ? ORDER BY created_at DESC LIMIT 1
                        ) b) AS booking,
                        (SELECT row_to_json(c) FROM (
                            SELECT active_module, current_step, after_hours FROM {$conversationTable} WHERE phone = ? LIMIT 1
                        ) c) AS conv
                ", [$phone, $phone]);
                if ($extra && $extra->booking) {
                    $b = is_string($extra->booking) ? json_decode($extra->booking, true) : (array) $extra->booking;
                    $id = $b['booking_id'] ?? $b['id'] ?? null;
                    if ($id !== null) {
                        $payload['booking_link'] = route('admin.booking.details', [$id, 'web_page' => 'details']);
                    }
                }
                if ($extra && $extra->conv) {
                    $c = is_string($extra->conv) ? json_decode($extra->conv, true) : (array) $extra->conv;
                    $payload['conversation_state'] = [
                        'active_module' => $c['active_module'] ?? null,
                        'current_step' => $c['current_step'] ?? null,
                        'after_hours' => (bool) ($c['after_hours'] ?? false),
                    ];
                }
            } catch (\Throwable $e) {
                // ignore
            }
            $metaBlock = $this->buildChatMetaPayloadForPhone($phone);
            foreach ($metaBlock as $k => $v) {
                $payload[$k] = $v;
            }
            if ($ttlChat > 0 && !$hasFocus) {
                Cache::put($cacheKey, $payload, $ttlChat);
            }
        }

        $payload['messaging_window'] = $this->buildMessagingWindowPayloadForThreadPhone($phone);

        return response()->json($payload);
    }

    /**
     * Stream a conversation attachment from R2 or the local public disk.
     * Sniffs the real MIME type so legacy voice notes stored as .mp3 still play.
     */
    public function chatMedia(Request $request)
    {
        $this->authorize('whatsapp_chat_view');

        $path = trim((string) $request->query('path', ''));
        if (!\Modules\WhatsAppModule\Support\WhatsAppConversationMedia::isAllowedPath($path)) {
            abort(404);
        }

        $contents = \Modules\WhatsAppModule\Support\WhatsAppConversationMedia::contents($path);
        if ($contents === null || $contents === '') {
            abort(404);
        }

        $mime = \Modules\WhatsAppModule\Support\WhatsAppConversationMedia::mimeFor($path, $contents);
        $size = strlen($contents);
        $headers = [
            'Content-Type' => $mime,
            'Content-Length' => (string) $size,
            'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ];

        $range = (string) $request->header('Range', '');
        if ($range !== '' && preg_match('/bytes=(\d*)-(\d*)/', $range, $m)) {
            $start = $m[1] === '' ? 0 : (int) $m[1];
            $end = $m[2] === '' ? ($size - 1) : (int) $m[2];
            if ($start > $end || $start >= $size) {
                return response('', 416, [
                    'Content-Range' => 'bytes */'.$size,
                    'Accept-Ranges' => 'bytes',
                ]);
            }
            $end = min($end, $size - 1);
            $chunk = substr($contents, $start, $end - $start + 1);
            $headers['Content-Length'] = (string) strlen($chunk);
            $headers['Content-Range'] = 'bytes '.$start.'-'.$end.'/'.$size;

            return response($chunk, 206, $headers);
        }

        return response($contents, 200, $headers);
    }

    /**
     * Set admin chat status (open/closed bucket labels) for a thread.
     */
    public function updateThreadChatStatus(Request $request): JsonResponse|RedirectResponse
    {
        $this->authorize('whatsapp_chat_reply');

        if (!Schema::hasTable('whatsapp_chat_thread_meta')) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'error' => 'not_configured'], 404);
            }
            abort(404);
        }

        $data = $request->validate([
            'phone' => 'required|string|max:50',
            'whatsapp_chat_status_id' => 'nullable|integer|exists:whatsapp_chat_statuses,id',
        ]);

        $phone = trim($data['phone']);
        $meta = WhatsAppChatThreadMeta::firstOrCreateForPhone($phone);
        $previousStatusId = $meta->whatsapp_chat_status_id;
        $meta->whatsapp_chat_status_id = $data['whatsapp_chat_status_id'] ?? null;
        $meta->save();

        $newStatusId = $meta->whatsapp_chat_status_id ? (int) $meta->whatsapp_chat_status_id : null;
        if ($newStatusId && (int) ($previousStatusId ?? 0) !== $newStatusId) {
            $newStatus = WhatsAppChatStatus::query()->find($newStatusId);
            $previousBucket = null;
            if ($previousStatusId) {
                $previousBucket = WhatsAppChatStatus::query()->whereKey($previousStatusId)->value('bucket');
            }
            if ($newStatus && ($newStatus->bucket ?? '') === 'closed' && ($previousBucket ?? 'open') !== 'closed') {
                $admin = $request->user();
                $actorId = $admin ? (string) $admin->id : null;
                $waUser = WhatsAppUser::query()
                    ->where('phone', $phone)
                    ->where('channel', SocialInboxChannel::current())
                    ->first();
                $handlerId = $waUser?->handled_by;
                // Credit the closer; fall back to current handler if actor is missing.
                $employeeId = Lead::assigneeIsHuman($actorId)
                    ? $actorId
                    : (Lead::assigneeIsHuman($handlerId) ? (string) $handlerId : null);
                if ($employeeId) {
                    app(StaffActivityLogger::class)->logWhatsAppChatClosed(
                        $employeeId,
                        $phone,
                        $newStatusId,
                        $actorId,
                        [
                            'status_name' => $newStatus->name ?? null,
                            'handler_id' => $handlerId,
                        ]
                    );
                }
            }
        }

        $this->forgetWhatsappChatCaches($phone);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'chat_meta' => $this->buildChatMetaPayloadForPhone($phone),
            ]);
        }

        Toastr::success(translate('successfully_updated'));

        return redirect()->route('admin.whatsapp.conversations.chat', ['channel' => SocialInboxChannel::current(), 'phone' => $phone]);
    }

    /**
     * Replace thread tags (multi-select).
     */
    public function updateThreadChatTags(Request $request): JsonResponse|RedirectResponse
    {
        $this->authorize('whatsapp_chat_manage_tags');

        if (!Schema::hasTable('whatsapp_chat_thread_tags')) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'error' => 'not_configured'], 404);
            }
            abort(404);
        }

        $data = $request->validate([
            'phone' => 'required|string|max:50',
            'tag_ids' => 'nullable|array',
            'tag_ids.*' => 'integer|exists:whatsapp_chat_tags,id',
        ]);

        $phone = trim($data['phone']);
        $meta = WhatsAppChatThreadMeta::firstOrCreateForPhone($phone);
        $ids = array_values(array_unique(array_map('intval', $data['tag_ids'] ?? [])));
        $meta->tags()->sync($ids);

        $this->forgetWhatsappChatCaches($phone);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'chat_meta' => $this->buildChatMetaPayloadForPhone($phone),
            ]);
        }

        Toastr::success(translate('successfully_updated'));

        return redirect()->route('admin.whatsapp.conversations.chat', ['channel' => SocialInboxChannel::current(), 'phone' => $phone]);
    }

    /**
     * Unified search: active chats (name, phone, last-message preview) + message hits across conversations.
     */
    public function conversationsSearch(Request $request): JsonResponse
    {
        $this->authorize('whatsapp_chat_view');

        $q = trim((string) $request->get('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([
                'chats' => [],
                'messages' => [],
                'leads' => [],
                'bookings' => [],
                'users' => [],
                'quick_replies' => [],
                'chat_config' => [],
            ]);
        }

        try {
            $byPhone = $this->getActiveChatsList()->keyBy(fn ($r) => (string) ($r->phone ?? ''));
            foreach ($this->getHumanSupportChatsList() as $row) {
                $k = (string) ($row->phone ?? '');
                if ($k !== '' && !$byPhone->has($k)) {
                    $byPhone->put($k, $row);
                }
            }
            $active = $byPhone->values();

            $needle = mb_strtolower($q);
            $digitsNeedle = preg_replace('/\D+/', '', $q);
            $qLowerPhone = mb_strtolower($q);

            $matchedChats = $active->filter(function ($row) use ($needle, $digitsNeedle, $qLowerPhone) {
                $name = mb_strtolower(trim((string) ($row->name ?? '')));
                $phone = (string) ($row->phone ?? '');
                $phoneDigits = preg_replace('/\D+/', '', $phone);
                $preview = mb_strtolower((string) ($row->message_text ?? ''));
                if ($name !== '' && str_contains($name, $needle)) {
                    return true;
                }
                if ($phone !== '' && str_contains(mb_strtolower($phone), $qLowerPhone)) {
                    return true;
                }
                if (strlen($digitsNeedle) >= 3 && $phoneDigits !== '' && str_contains($phoneDigits, $digitsNeedle)) {
                    return true;
                }
                if ($preview !== '' && str_contains($preview, $needle)) {
                    return true;
                }

                return false;
            })->take(20);

            $chatsOut = $matchedChats->map(function ($row) {
                $created = WhatsAppMessageTime::toDisplayIso($row->created_at ?? null) ?? $row->created_at;

                return [
                    'phone' => $row->phone ?? '',
                    'name' => $row->name ?? null,
                    'display_line' => $row->display_line ?? null,
                    'preview' => $row->message_text ?? '',
                    'created_at' => $created,
                ];
            })->values()->all();

            $table = config('whatsappmodule.tables.messages', 'whatsapp_messages');
            $usersTable = config('whatsappmodule.tables.users', 'whatsapp_users');
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $q) . '%';

            $msgRows = DB::table($table . ' as m')
                ->leftJoin($usersTable . ' as u', 'u.phone', '=', 'm.phone')
                ->where('m.message_text', 'like', $like)
                ->orderByDesc('m.created_at')
                ->limit(20)
                ->get(['m.id', 'm.phone', 'm.message_text', 'm.created_at', 'u.name']);

            $messagesOut = collect($msgRows)->map(function ($m) {
                $text = (string) ($m->message_text ?? '');
                $created = WhatsAppMessageTime::toDisplayIso($m->created_at ?? null) ?? $m->created_at;

                return [
                    'id' => $m->id,
                    'phone' => $m->phone ?? '',
                    'name' => $m->name ?? null,
                    'snippet' => mb_strlen($text) > 140 ? mb_substr($text, 0, 140) . '…' : $text,
                    'created_at' => $created,
                ];
            })->values()->all();

            $leadsOut = [];
            $bookingsOut = [];
            $usersOut = [];

            try {
                $leadsOut = ProviderLead::query()
                    ->where(function ($w) use ($like, $digitsNeedle) {
                        $w->where('name', 'like', $like)
                            ->orWhere('phone', 'like', $like)
                            ->orWhere('service', 'like', $like)
                            ->orWhere('status', 'like', $like)
                            ->orWhere('lead_id', 'like', $like)
                            ->orWhere('address', 'like', $like);
                        if (strlen($digitsNeedle) >= 3) {
                            $w->orWhere('phone', 'like', '%' . $digitsNeedle . '%');
                        }
                    })
                    ->orderByDesc('created_at')
                    ->limit(15)
                    ->get()
                    ->map(function ($row) {
                        $parts = array_filter([
                            (string) ($row->service ?? ''),
                            trim((string) ($row->status ?? '')) !== '' ? ProviderLead::staffStatusMeta($row->status)['label'] : '',
                        ]);

                        return [
                            'lead_id' => (string) ($row->lead_id ?? ''),
                            'phone' => $row->phone ?? '',
                            'name' => $row->name ?? null,
                            'snippet' => implode(' · ', $parts) ?: '—',
                            'row_anchor' => 'wa-s-l-' . md5((string) ($row->lead_id ?? '')),
                        ];
                    })->values()->all();
            } catch (\Throwable $e) {
                \Log::debug('WhatsApp search leads skipped.', ['error' => $e->getMessage()]);
            }

            try {
                $bookingsOut = WhatsAppBooking::query()
                    ->where(function ($w) use ($like, $digitsNeedle) {
                        $w->where('name', 'like', $like)
                            ->orWhere('phone', 'like', $like)
                            ->orWhere('service', 'like', $like)
                            ->orWhere('status', 'like', $like)
                            ->orWhere('booking_id', 'like', $like);
                        if (strlen($digitsNeedle) >= 3) {
                            $w->orWhere('phone', 'like', '%' . $digitsNeedle . '%');
                        }
                    })
                    ->orderByDesc('created_at')
                    ->limit(15)
                    ->get()
                    ->map(function ($row) {
                        $bid = $row->booking_id ?? $row->id;
                        $svc = trim((string) ($row->service ?? ''));
                        $st = trim((string) ($row->status ?? ''));
                        if ($st !== '') {
                            $st = WhatsAppBooking::staffStatusMeta($st)['label'];
                        }
                        $snippet = $svc !== '' && $st !== '' ? $svc . ' · ' . $st : ($svc !== '' ? $svc : $st);

                        return [
                            'id' => (string) ($row->id ?? ''),
                            'booking_id' => $bid !== null ? (string) $bid : '',
                            'phone' => $row->phone ?? '',
                            'name' => $row->name ?? null,
                            'snippet' => $snippet !== '' ? $snippet : '—',
                            'row_anchor' => 'wa-s-b-' . (int) ($row->id ?? 0),
                        ];
                    })->values()->all();
            } catch (\Throwable $e) {
                \Log::debug('WhatsApp search bookings skipped.', ['error' => $e->getMessage()]);
                $bookingsOut = [];
            }

            try {
                $usersOut = WhatsAppUser::query()
                    ->where(function ($w) use ($like, $digitsNeedle) {
                        $w->where('name', 'like', $like)
                            ->orWhere('phone', 'like', $like)
                            ->orWhere('alternate_phone', 'like', $like)
                            ->orWhere('address', 'like', $like)
                            ->orWhere('type', 'like', $like);
                        if (strlen($digitsNeedle) >= 3) {
                            $w->orWhere('phone', 'like', '%' . $digitsNeedle . '%')
                                ->orWhere('alternate_phone', 'like', '%' . $digitsNeedle . '%');
                        }
                    })
                    ->orderByDesc('created_at')
                    ->limit(15)
                    ->get()
                    ->map(function ($row) {
                        return [
                            'id' => (int) $row->id,
                            'phone' => $row->phone ?? '',
                            'name' => $row->name ?? null,
                            'snippet' => (string) ($row->type ?? ''),
                            'row_anchor' => 'wa-s-u-' . (int) ($row->id ?? 0),
                        ];
                    })->values()->all();
            } catch (\Throwable $e) {
                \Log::debug('WhatsApp search users skipped.', ['error' => $e->getMessage()]);
            }

            $quickOut = [];
            $cfgOut = [];
            if ($request->user()?->can('whatsapp_message_template_update')) {
                try {
                    if (Schema::hasTable('whatsapp_conversation_templates')) {
                        $quickOut = WhatsAppConversationTemplate::query()
                            ->where(function ($w) use ($like) {
                                $w->where('title', 'like', $like)
                                    ->orWhere('body', 'like', $like);
                            })
                            ->orderBy('sort_order')
                            ->orderBy('id')
                            ->limit(15)
                            ->get()
                            ->map(function ($t) {
                                $body = (string) ($t->body ?? '');
                                $snip = mb_strlen($body) > 120 ? mb_substr($body, 0, 120) . '…' : $body;

                                return [
                                    'id' => (int) $t->id,
                                    'title' => (string) ($t->title ?? ''),
                                    'snippet' => $snip,
                                    'row_anchor' => 'wa-s-qr-' . (int) $t->id,
                                ];
                            })->values()->all();
                    }
                } catch (\Throwable $e) {
                    \Log::debug('WhatsApp search templates skipped.', ['error' => $e->getMessage()]);
                }

                try {
                    if (Schema::hasTable('whatsapp_chat_statuses')) {
                        foreach (WhatsAppChatStatus::query()
                            ->where('name', 'like', $like)
                            ->orderBy('bucket')
                            ->orderBy('sort_order')
                            ->limit(10)
                            ->get() as $st) {
                            $cfgOut[] = [
                                'kind' => 'status',
                                'id' => (int) $st->id,
                                'name' => (string) ($st->name ?? ''),
                                'detail' => (string) ($st->bucket ?? ''),
                                'row_anchor' => 'wa-s-cs-' . (int) $st->id,
                            ];
                        }
                    }
                    if (Schema::hasTable('whatsapp_chat_tags')) {
                        foreach (WhatsAppChatTag::query()
                            ->where(function ($w) use ($like) {
                                $w->where('name', 'like', $like)
                                    ->orWhere('color', 'like', $like);
                            })
                            ->orderBy('sort_order')
                            ->limit(10)
                            ->get() as $tg) {
                            $cfgOut[] = [
                                'kind' => 'tag',
                                'id' => (int) $tg->id,
                                'name' => (string) ($tg->name ?? ''),
                                'detail' => (string) ($tg->color ?? ''),
                                'row_anchor' => 'wa-s-ct-' . (int) $tg->id,
                            ];
                        }
                    }
                } catch (\Throwable $e) {
                    \Log::debug('WhatsApp search chat config skipped.', ['error' => $e->getMessage()]);
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('WhatsApp conversationsSearch failed.', ['error' => $e->getMessage()]);

            return response()->json([
                'chats' => [],
                'messages' => [],
                'leads' => [],
                'bookings' => [],
                'users' => [],
                'quick_replies' => [],
                'chat_config' => [],
                'error' => 'Search failed',
            ], 500);
        }

        return response()->json([
            'chats' => $chatsOut,
            'messages' => $messagesOut,
            'leads' => $leadsOut,
            'bookings' => $bookingsOut,
            'users' => $usersOut,
            'quick_replies' => $quickOut,
            'chat_config' => $cfgOut,
        ]);
    }

    /**
     * Paginated active chat list for lazy loading (20 per page by default).
     */
    public function activeChatsPage(Request $request): JsonResponse
    {
        $this->authorize('whatsapp_chat_view');

        $humanSupportTab = $request->boolean('human_support');
        $page = max(1, (int) $request->get('page', 1));
        $defaultPerPage = (int) config('whatsappmodule.active_chats_per_page', 20);
        $perPage = min(50, max(1, (int) $request->get('per_page', $defaultPerPage)));

        try {
            $resolved = $this->resolveWhatsAppFilteredActiveChats($request, $humanSupportTab, $page, $perPage);
            $counts = $resolved['list_counts'] ?? $this->computeWhatsAppActiveChatCounts($resolved['chats']);
            $total = (int) ($counts['filtered_total'] ?? $counts['total'] ?? 0);
            $slice = $resolved['chats'];
            $offset = ($page - 1) * $perPage;
            $loaded = min($offset + $slice->count(), $total);
            $remaining = max(0, $total - $loaded);

            $html = view('whatsappmodule::admin.conversations.partials.active-chat-items', [
                'chats' => $slice,
                'humanSupportTab' => $humanSupportTab,
                'selectedPhone' => $request->get('phone', ''),
            ])->render();

            return response()->json([
                'html' => $html,
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'conversation_counts' => [
                    'total' => (int) ($counts['total'] ?? 0),
                    'unread' => (int) ($counts['unread'] ?? 0),
                    'read' => (int) ($counts['read'] ?? 0),
                ],
                'unread_count' => (int) ($counts['unread'] ?? 0),
                'read_count' => (int) ($counts['read'] ?? 0),
                'loaded' => $loaded,
                'remaining' => $remaining,
                'has_more' => $remaining > 0,
            ]);
        } catch (\Throwable $e) {
            \Log::warning('WhatsApp activeChatsPage failed.', ['error' => $e->getMessage()]);

            return response()->json([
                'html' => '',
                'error' => 'Failed to load chats',
            ], 500);
        }
    }

    /**
     * Active chats for forwarding a message (same pool as the left list; optional exclude = current thread).
     */
    public function activeChatsForForward(Request $request): JsonResponse
    {
        $this->authorize('whatsapp_chat_reply');

        $exclude = trim((string) $request->query('exclude_phone', ''));
        try {
            $rows = $this->getActiveChatsList()->map(function ($row) {
                return [
                    'phone' => (string) ($row->phone ?? ''),
                    'display_line' => (string) ($row->display_line ?? ''),
                ];
            })->values();
            if ($exclude !== '') {
                $rows = $rows->filter(fn (array $r) => ($r['phone'] ?? '') !== $exclude)->values();
            }
        } catch (\Throwable $e) {
            \Log::warning('WhatsApp activeChatsForForward failed.', ['error' => $e->getMessage()]);

            return response()->json(['data' => [], 'error' => 'Failed to load chats'], 500);
        }

        return response()->json(['data' => $rows->all()]);
    }

    /**
     * Staff override: mint a new CRM lead for the open WhatsApp chat phone.
     */
    public function createLeadFromChat(Request $request): JsonResponse|RedirectResponse
    {
        $this->authorize('lead_add');

        $data = $request->validate([
            'phone' => 'required|string|max:64',
            'name' => 'nullable|string|max:191',
        ]);

        $rawPhone = trim((string) $data['phone']);
        $graphTo = $this->whatsAppCloud->normalizeRecipientPhone($rawPhone);
        if ($graphTo === null && (str_starts_with($rawPhone, 'FB_') || str_starts_with($rawPhone, 'IG_'))) {
            $graphTo = $rawPhone;
        }
        if ($graphTo === null) {
            $message = translate('Invalid_whatsapp_phone');
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $message], 422);
            }
            Toastr::error($message);

            return back();
        }

        $threadPhone = $this->resolveWhatsappThreadPhoneKey($rawPhone, $graphTo);
        $waUser = WhatsAppUser::query()
            ->where('phone', $threadPhone)
            ->where('channel', SocialInboxChannel::current())
            ->first();
        $name = trim((string) ($data['name'] ?? '')) !== ''
            ? trim((string) $data['name'])
            : ($waUser->name ?? null);

        try {
            $lead = app(WhatsAppLeadLifecycleService::class)
                ->createLeadManuallyForPhone($threadPhone, $name);
        } catch (\Throwable $e) {
            report($e);
            $message = translate('Something_went_wrong');
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $message], 500);
            }
            Toastr::error($message);

            return back();
        }

        if (! $lead) {
            $message = translate('Phone_number_is_required');
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $message], 422);
            }
            Toastr::error($message);

            return back();
        }

        $message = translate('New_lead_created_from_chat');
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'lead_id' => $lead->id,
                'lead_url' => route('admin.lead.show', $lead->id),
            ]);
        }

        Toastr::success($message);

        return redirect()->route('admin.lead.show', $lead->id);
    }

    /**
     * Change chat handler between AI and the current admin user.
     */
    public function handoff(Request $request): JsonResponse
    {
        $this->authorize('whatsapp_chat_assign');

        $data = $request->validate([
            'phone' => 'required|string|max:50',
            'mode' => 'required|string|in:take,ai', // take => current admin, ai => hand back to AI
        ]);

        $rawPhone = trim((string) $data['phone']);
        $graphTo = $this->whatsAppCloud->normalizeRecipientPhone($rawPhone);
        if ($graphTo === null && (str_starts_with($rawPhone, 'FB_') || str_starts_with($rawPhone, 'IG_'))) {
            $graphTo = $rawPhone;
        }
        if ($graphTo === null) {
            return response()->json([
                'ok' => false,
                'message' => translate('Invalid_whatsapp_phone'),
            ], 422);
        }

        // Same thread key as whatsapp_messages / sendReply so handled_by applies to the open conversation.
        $threadPhone = $this->resolveWhatsappThreadPhoneKey($rawPhone, $graphTo);

        $waUser = WhatsAppUser::firstOrNew([
            'phone' => $threadPhone,
            'channel' => SocialInboxChannel::current(),
        ]);

        $previousHandler = $waUser->exists ? ($waUser->handled_by ?? null) : null;

        if ($data['mode'] === 'ai') {
            $waUser->handled_by = Lead::HANDLED_BY_AI;
        } else {
            $admin = $request->user();
            $adminId = $admin ? (string) $admin->id : '';
            $waUser->handled_by = Lead::assigneeIsStaff($adminId) ? $adminId : Lead::HANDLED_BY_AI;
        }
        $waUser->human_support_requested_at = null;
        $waUser->save();

        if ($data['mode'] === 'take' && Lead::assigneeIsStaff($waUser->handled_by)) {
            app(StaffActivityLogger::class)->logWhatsAppAssigned(
                (string) $waUser->handled_by,
                $threadPhone,
                $previousHandler !== null ? (string) $previousHandler : null,
                (string) $waUser->handled_by,
                ['source' => 'handoff_take']
            );
            app(LeadWhatsAppAssignmentSyncService::class)->onChatHandlerAssigned($threadPhone, $waUser->handled_by);
        }

        WhatsAppActiveChatsListCache::forgetAll();
        foreach (array_unique(array_filter([$threadPhone, $rawPhone, $graphTo])) as $p) {
            WhatsAppActiveChatsListCache::forgetChatFull($p);
        }

        $handler = [
            'type' => 'AI',
            'id' => null,
            'name' => 'AI',
        ];

        if ($waUser->handled_by && $waUser->handled_by !== 'AI') {
            $adminRow = DB::table('users')->where('id', $waUser->handled_by)->first();
            $fullName = $adminRow
                ? trim(($adminRow->first_name ?? '') . ' ' . ($adminRow->last_name ?? ''))
                : null;
            $handler = [
                'type' => 'USER',
                'id' => $waUser->handled_by,
                'name' => $fullName ?: 'Agent',
            ];
        }

        return response()->json([
            'ok' => true,
            'handler' => $handler,
        ]);
    }

    /**
     * Remove all stored messages for a phone, bot conversation row, AI execution logs, and reset handler
     * fields on whatsapp_users (fresh thread: AI handling, no human-support flag). Does not delete the user
     * profile row, bookings, or provider leads.
     */
    public function deleteChatHistory(Request $request): JsonResponse|RedirectResponse
    {
        $this->authorize('whatsapp_chat_delete');

        $request->validate([
            'phone' => 'required|string|max:50',
        ]);

        $rawPhone = trim((string) $request->input('phone'));
        $normalized = $this->whatsAppCloud->normalizeRecipientPhone($rawPhone) ?? '';
        $threadKey = $this->resolveWhatsappThreadPhoneKey($rawPhone, $normalized);
        $phoneKeys = array_values(array_unique(array_filter([$rawPhone, $normalized, $threadKey])));

        $messagesTable = config('whatsappmodule.tables.messages', 'whatsapp_messages');
        $conversationTable = config('whatsappmodule.tables.conversation', 'whatsapp_conversations');
        $usersTable = config('whatsappmodule.tables.users', 'whatsapp_users');

        try {
            $ch = SocialInboxChannel::current();
            DB::transaction(function () use ($phoneKeys, $messagesTable, $conversationTable, $usersTable, $ch) {
                $messages = DB::table($messagesTable)->whereIn('phone', $phoneKeys)->where('channel', $ch)->get(['id', 'media_path']);
                $ids = $messages->pluck('id')->all();

                foreach ($messages as $row) {
                    $path = trim((string) ($row->media_path ?? ''));
                    if ($path !== '') {
                        \Modules\WhatsAppModule\Support\WhatsAppConversationMedia::delete($path);
                    }
                }

                if (Schema::hasTable('whatsapp_ai_executions')) {
                    WhatsAppAiExecution::query()
                        ->where(function ($q) use ($phoneKeys, $ids) {
                            $q->whereIn('phone', $phoneKeys);
                            if ($ids !== []) {
                                $q->orWhereIn('trigger_whatsapp_message_id', $ids)
                                    ->orWhereIn('outbound_whatsapp_message_id', $ids);
                            }
                        })
                        ->delete();
                }

                DB::table($messagesTable)->whereIn('phone', $phoneKeys)->where('channel', $ch)->delete();
                DB::table($conversationTable)->whereIn('phone', $phoneKeys)->where('channel', $ch)->delete();

                // Reset who handles the chat and human-support queue so admin UI and webhooks match a new thread.
                DB::table($usersTable)
                    ->whereIn('phone', $phoneKeys)
                    ->where('channel', $ch)
                    ->update([
                        'handled_by' => 'AI',
                        'human_support_requested_at' => null,
                        'updated_at' => now(),
                    ]);
            });
        } catch (\Throwable $e) {
            \Log::warning('WhatsApp deleteChatHistory failed.', ['phone' => $rawPhone, 'error' => $e->getMessage()]);
            if ($request->wantsJson()) {
                return response()->json(['ok' => false, 'message' => 'Failed to delete chat history'], 500);
            }
            Toastr::error(translate('whatsapp_chat_history_delete_failed'));

            return redirect()->back();
        }

        WhatsAppActiveChatsListCache::forgetAll();
        foreach ($phoneKeys as $p) {
            WhatsAppActiveChatsListCache::forgetChatFull($p);
        }

        if ($request->wantsJson()) {
            return response()->json(['ok' => true]);
        }

        Toastr::success(translate('whatsapp_chat_history_deleted'));

        return redirect()->route('admin.whatsapp.conversations.index', ['channel' => SocialInboxChannel::current(), 'tab' => 'chats']);
    }

    /**
     * Raw chat rows ordered by latest message (all time, no global cap). Optional SQL page slice.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function fetchActiveChatRows(?int $offset = null, ?int $limit = null, ?string $unreadState = null): \Illuminate\Support\Collection
    {
        $table = config('whatsappmodule.tables.messages', 'whatsapp_messages');
        $ch = SocialInboxChannel::current();
        $pageSql = '';
        if ($limit !== null && $limit > 0) {
            $pageSql = ' LIMIT '.(int) $limit;
            if ($offset !== null && $offset > 0) {
                $pageSql .= ' OFFSET '.(int) $offset;
            }
        }
        $unreadWhere = '';
        if ($unreadState === 'unread') {
            $unreadWhere = ' AND COALESCE(unread.unread_count, 0) > 0';
        } elseif ($unreadState === 'read') {
            $unreadWhere = ' AND COALESCE(unread.unread_count, 0) = 0';
        }
        $rows = DB::select("
            SELECT m.phone,
                   m.direction,
                   m.status,
                   LEFT(m.message_text, 80) AS message_text,
                   m.created_at,
                   COALESCE(unread.unread_count, 0) AS unread_count
            FROM {$table} m
            INNER JOIN (
                SELECT phone, MAX(created_at) AS max_created
                FROM {$table}
                WHERE channel = ?
                GROUP BY phone
            ) t ON m.phone = t.phone AND m.created_at = t.max_created AND m.channel = ?
            LEFT JOIN (
                SELECT phone, COUNT(*) AS unread_count
                FROM {$table}
                WHERE direction = 'IN'
                  AND (admin_seen_at IS NULL)
                  AND channel = ?
                GROUP BY phone
            ) unread ON unread.phone = m.phone
            WHERE m.channel = ?{$unreadWhere}
            ORDER BY m.created_at DESC{$pageSql}
        ", [$ch, $ch, $ch, $ch]);

        return collect($rows);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, object>  $result
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function enrichActiveChatRows(\Illuminate\Support\Collection $result): \Illuminate\Support\Collection
    {
        $phones = $result->pluck('phone')->unique()->filter()->values()->all();
        $usersByKey = [];
        $adAttributionByUserPhone = [];
        $emptyAdAttribution = [
            'from_ad' => false,
            'ctwa_clid' => null,
            'source_id' => null,
            'source_type' => null,
            'source_url' => null,
            'headline' => null,
            'body' => null,
            'captured_at' => null,
        ];
        if (! empty($phones)) {
            $userCols = ['phone', 'name', 'handled_by', 'human_support_requested_at'];
            if (\Illuminate\Support\Facades\Schema::hasColumn(
                (new WhatsAppUser)->getTable(),
                'ctwa_clid'
            )) {
                $userCols = array_merge($userCols, [
                    'ctwa_clid',
                    'referral_source_id',
                    'referral_source_type',
                    'referral_source_url',
                    'referral_headline',
                    'referral_body',
                    'referral_captured_at',
                    'referral_json',
                ]);
            }
            $waUsers = WhatsAppUser::whereIn('phone', WhatsAppThreadPhoneKeys::expand($phones))->get($userCols);
            $usersByKey = WhatsAppThreadPhoneKeys::indexByPhoneKeys($waUsers);
            $ctwa = app(\Modules\WhatsAppModule\Services\WhatsAppCtwaAttributionService::class);
            foreach ($waUsers as $u) {
                $adAttributionByUserPhone[(string) $u->phone] = $ctwa->payloadForUi($u);
            }
        }
        $adminNamesById = [];
        $adminIds = [];
        foreach ($usersByKey as $u) {
            $handledBy = WhatsAppChatHandler::normalizeKey($u->handled_by ?? null);
            if ($handledBy !== WhatsAppChatHandler::AI) {
                $adminIds[] = $handledBy;
            }
        }
        $adminIds = array_values(array_unique($adminIds));
        if ($adminIds !== []) {
            $adminRows = DB::table('users')
                ->whereIn('id', $adminIds)
                ->get(['id', 'first_name', 'last_name']);
            foreach ($adminRows as $admin) {
                $fullName = trim(($admin->first_name ?? '') . ' ' . ($admin->last_name ?? ''));
                $adminNamesById[$admin->id] = $fullName ?: 'Agent';
            }
        }

        $leadTypeCountsByNormalized = $this->resolveLeadTypeCountsByNormalizedPhone($phones);

        $result = $result->map(function ($row) use ($usersByKey, $adminNamesById, $leadTypeCountsByNormalized, $adAttributionByUserPhone, $emptyAdAttribution) {
            $phone = $row->phone ?? null;
            $u = WhatsAppThreadPhoneKeys::lookup($usersByKey, $phone);
            $row->name = $u?->name;
            if ($u) {
                $handledBy = WhatsAppChatHandler::normalizeKey($u->handled_by ?? null);
                $row->handled_by_key = $handledBy;
                $row->handled_by_label = $handledBy === WhatsAppChatHandler::AI
                    ? 'AI'
                    : ($adminNamesById[$handledBy] ?? 'Agent');
                $row->human_support_requested_at = $u->human_support_requested_at ?? null;
                $row->ad_attribution = $adAttributionByUserPhone[(string) $u->phone] ?? $emptyAdAttribution;
            } else {
                $row->handled_by_key = WhatsAppChatHandler::UNMATCHED;
                $row->handled_by_label = '—';
                $row->human_support_requested_at = null;
                $row->ad_attribution = $emptyAdAttribution;
            }
            $systemLink = $this->resolveSystemLinkForRawPhone($phone);
            $row->system_link = $systemLink;
            $waName = isset($row->name) ? trim((string) $row->name) : '';
            $row->display_line = $this->formatWhatsappChatDisplayLine((string) $phone, $waName, $systemLink);
            $normalizedPhone = $this->normalizeLeadPhone($phone);
            $row->lead_type_counts = $normalizedPhone
                ? ($leadTypeCountsByNormalized[$normalizedPhone] ?? $this->emptyLeadTypeCountMap())
                : $this->emptyLeadTypeCountMap();

            return $row;
        });

        $result = $this->hydrateWhatsAppActiveChatThreadTimestamps($result);

        return $this->attachChatMetaToPhoneRows($result);
    }

    /**
     * Full list for search/forward — all threads, all time (no SQL cap).
     */
    private function getActiveChatsList(): \Illuminate\Support\Collection
    {
        return $this->enrichActiveChatRows(
            $this->mergeWhatsAppUsersWithoutMessages($this->fetchActiveChatRows())
        );
    }

    /**
     * Inbox list is message-based; dashboard pickup includes WhatsApp users with no messages yet.
     *
     * @param  \Illuminate\Support\Collection<int, object>  $rows
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function mergeWhatsAppUsersWithoutMessages(\Illuminate\Support\Collection $rows): \Illuminate\Support\Collection
    {
        $existing = [];
        foreach ($rows as $row) {
            foreach (WhatsAppThreadPhoneKeys::keys((string) ($row->phone ?? '')) as $key) {
                $existing[$key] = true;
            }
        }

        $extras = WhatsAppUser::query()->get(['phone', 'updated_at', 'created_at']);
        foreach ($extras as $user) {
            $phone = (string) $user->phone;
            if ($phone === '' || WhatsAppThreadPhoneKeys::matchesKeySet($phone, $existing)) {
                continue;
            }

            $rows->push((object) [
                'phone' => $phone,
                'direction' => '',
                'status' => '',
                'message_text' => '',
                'created_at' => $user->updated_at ?? $user->created_at,
                'unread_count' => 0,
            ]);
            foreach (WhatsAppThreadPhoneKeys::keys($phone) as $key) {
                $existing[$key] = true;
            }
        }

        return $rows->values();
    }

    /**
     * @return array{total: int, unread: int, read: int}
     */
    private function countActiveChatPhoneStats(): array
    {
        $stats = WhatsAppAdminUnread::channelStats(SocialInboxChannel::current());

        return [
            'total' => $stats['total'],
            'unread' => $stats['unread_chats'],
            'read' => $stats['read'],
        ];
    }

    /**
     * @return array<int, array{key: string, label: string}>
     */
    private function buildActiveChatHandlerFilterOptions(bool $humanSupportTab): array
    {
        $chatHandlers = [[
            'key' => 'all',
            'label' => $humanSupportTab ? translate('Human support requests') : translate('All Chats'),
        ]];

        $handledByValues = WhatsAppUser::query()
            ->pluck('handled_by')
            ->unique()
            ->filter(static fn ($v) => $v !== null && $v !== '');

        if (! $humanSupportTab || $handledByValues->contains('AI')) {
            $chatHandlers[] = ['key' => 'ai', 'label' => translate('Handled by AI')];
        }

        $adminIds = $handledByValues
            ->reject(fn ($v) => $v === 'AI' || $v === null || $v === '')
            ->unique()
            ->values()
            ->all();

        if ($adminIds !== []) {
            $admins = DB::table('users')
                ->whereIn('id', $adminIds)
                ->get(['id', 'first_name', 'last_name']);
            foreach ($admins as $admin) {
                $fullName = trim(($admin->first_name ?? '') . ' ' . ($admin->last_name ?? ''));
                $chatHandlers[] = [
                    'key' => (string) $admin->id,
                    'label' => translate('Handled by') . ' ' . ($fullName ?: $admin->id),
                ];
            }
        }

        return $chatHandlers;
    }

    private function normalizeWaUnreadStateFilterForSql(Request $request): ?string
    {
        $states = $this->normalizeWaUnreadStateFilter($request);
        if ($states === [] || count($states) > 1) {
            return null;
        }

        return $states[0];
    }

    private function canUseSqlPaginatedActiveChats(Request $request, bool $humanSupportTab): bool
    {
        if ($humanSupportTab) {
            return false;
        }

        return ! $this->hasBlockingActiveChatListFilters($request);
    }

    /**
     * Filters that require loading the full chat list in PHP (excluding read/unread quick filters).
     */
    private function hasBlockingActiveChatListFilters(Request $request): bool
    {
        if ($this->normalizeWaHandlerFilters($request) !== []) {
            return true;
        }
        if ($this->normalizeWaChatStatusBuckets($request) !== []) {
            return true;
        }
        if ($this->chatConfigurationTablesPresent()) {
            if ($this->normalizeWaIntIdArray($request, 'chat_status_ids', $request->get('chat_status_id')) !== []) {
                return true;
            }
            $tagIds = $request->get('chat_tag_ids', []);
            if (! is_array($tagIds)) {
                $tagIds = $tagIds !== null && $tagIds !== '' ? [(int) $tagIds] : [];
            }
            $tagIds = array_values(array_unique(array_filter(array_map('intval', $tagIds), static fn (int $id): bool => $id > 0)));
            if ($tagIds !== []) {
                return true;
            }
        }
        if ($this->normalizeWaSystemKindsFilter($request) !== []) {
            return true;
        }
        if ($this->parseWaFilterDateBoundary($request, 'last_inbound_from', false) !== null) {
            return true;
        }
        if ($this->parseWaFilterDateBoundary($request, 'last_inbound_to', true) !== null) {
            return true;
        }
        if ($this->parseWaFilterDateBoundary($request, 'chat_started_from', false) !== null) {
            return true;
        }
        if ($this->parseWaFilterDateBoundary($request, 'chat_started_to', true) !== null) {
            return true;
        }

        return false;
    }

    private function hasActiveChatListFilters(Request $request): bool
    {
        if ($this->normalizeWaUnreadStateFilterForSql($request) !== null) {
            return true;
        }

        return $this->hasBlockingActiveChatListFilters($request);
    }

    /**
     * @return array{total: int, unread: int, read: int, filtered_total: int}
     */
    private function buildActiveChatListCounts(?string $unreadState = null): array
    {
        $global = $this->countActiveChatPhoneStats();
        $filteredTotal = match ($unreadState) {
            'unread' => $global['unread'],
            'read' => $global['read'],
            default => $global['total'],
        };

        return [
            'total' => $global['total'],
            'unread' => $global['unread'],
            'read' => $global['read'],
            'filtered_total' => $filteredTotal,
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, object>  $chats
     * @return array{total: int, unread: int, read: int}
     */
    private function computeWhatsAppActiveChatUnreadSplit(\Illuminate\Support\Collection $chats): array
    {
        $total = $chats->count();
        $unread = $chats->filter(static fn ($chat) => (int) ($chat->unread_count ?? 0) > 0)->count();

        return [
            'total' => $total,
            'unread' => $unread,
            'read' => max(0, $total - $unread),
        ];
    }

    /**
     * Last inbound message time and first message time per phone (admin filters).
     *
     * @param  \Illuminate\Support\Collection<int, object>  $rows
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function hydrateWhatsAppActiveChatThreadTimestamps(\Illuminate\Support\Collection $rows): \Illuminate\Support\Collection
    {
        if ($rows->isEmpty()) {
            return $rows;
        }
        $phones = $rows->pluck('phone')->unique()->filter()->values()->all();
        if ($phones === []) {
            return $rows;
        }
        $table = config('whatsappmodule.tables.messages', 'whatsapp_messages');
        $inboundByPhone = [];
        $startByPhone = [];
        try {
            foreach (DB::table($table)
                ->selectRaw('phone, MAX(created_at) as last_inbound_at')
                ->whereIn('phone', $phones)
                ->where('channel', SocialInboxChannel::current())
                ->where('direction', 'IN')
                ->groupBy('phone')
                ->get() as $r) {
                $inboundByPhone[(string) $r->phone] = $r->last_inbound_at;
            }
            foreach (DB::table($table)
                ->selectRaw('phone, MIN(created_at) as thread_started_at')
                ->whereIn('phone', $phones)
                ->where('channel', SocialInboxChannel::current())
                ->groupBy('phone')
                ->get() as $r) {
                $startByPhone[(string) $r->phone] = $r->thread_started_at;
            }
        } catch (\Throwable $e) {
            \Log::warning('WhatsApp hydrateWhatsAppActiveChatThreadTimestamps failed.', ['error' => $e->getMessage()]);
        }

        return $rows->map(function ($row) use ($inboundByPhone, $startByPhone) {
            $p = (string) ($row->phone ?? '');
            if ($p !== '') {
                $row->last_inbound_at = $inboundByPhone[$p] ?? null;
                $row->thread_started_at = $startByPhone[$p] ?? null;
            }

            return $row;
        });
    }

    /**
     * Chats where the customer asked for a human and the thread is still with AI (not yet taken by staff).
     */
    private function getHumanSupportChatsList(): \Illuminate\Support\Collection
    {
        $pendingUsers = WhatsAppUser::query()
            ->whereNotNull('human_support_requested_at')
            ->where(function ($q) {
                $q->whereNull('handled_by')->orWhere('handled_by', 'AI');
            })
            ->orderByDesc('human_support_requested_at')
            ->get();

        if ($pendingUsers->isEmpty()) {
            return collect();
        }

        $activeByPhone = $this->getActiveChatsList()->keyBy('phone');

        $adminIds = $pendingUsers->pluck('handled_by')
            ->filter(fn ($v) => $v !== null && $v !== '' && $v !== 'AI')
            ->unique()
            ->values()
            ->all();
        $adminNamesById = [];
        if ($adminIds !== []) {
            $adminRows = DB::table('users')
                ->whereIn('id', $adminIds)
                ->get(['id', 'first_name', 'last_name']);
            foreach ($adminRows as $admin) {
                $fullName = trim(($admin->first_name ?? '') . ' ' . ($admin->last_name ?? ''));
                $adminNamesById[$admin->id] = $fullName ?: 'Agent';
            }
        }

        $merged = $this->hydrateWhatsAppActiveChatThreadTimestamps(
            $pendingUsers->map(function ($u) use ($activeByPhone, $adminNamesById) {
                $phone = $u->phone;
                $base = $activeByPhone->get($phone);
                if ($base) {
                    $row = json_decode(json_encode($base), false);
                } else {
                    $requested = $u->human_support_requested_at;
                    $row = (object) [
                        'phone' => $phone,
                        'direction' => 'IN',
                        'status' => null,
                        'message_text' => '',
                        'unread_count' => 0,
                        'created_at' => $requested ? $requested->format('Y-m-d H:i:s') : null,
                    ];
                }
                $row->name = $u->name ?: ($row->name ?? null);
                $handledBy = $u->handled_by ?: 'AI';
                $row->handled_by_key = $handledBy;
                $row->handled_by_label = $handledBy === 'AI' ? 'AI' : ($adminNamesById[$handledBy] ?? 'Agent');
                $row->human_support_requested_at = $u->human_support_requested_at;
                if ($u->human_support_requested_at) {
                    $row->created_at = $u->human_support_requested_at->format('Y-m-d H:i:s');
                }
                if (empty($row->ad_attribution)) {
                    $row->ad_attribution = app(\Modules\WhatsAppModule\Services\WhatsAppCtwaAttributionService::class)
                        ->payloadForUi($u);
                }
                if (empty($row->system_link)) {
                    $row->system_link = $this->resolveSystemLinkForRawPhone($phone);
                }
                // Deep array: clone via json_decode(..., false) leaves nested stdClass; views use [] on customer/provider.
                $sl = json_decode(json_encode($row->system_link ?? []), true);
                $row->system_link = is_array($sl) ? $sl : [];
                $waName = trim((string) ($row->name ?? ''));
                $row->display_line = $this->formatWhatsappChatDisplayLine((string) $phone, $waName, $row->system_link);

                return $row;
            })->values()
        );

        return $this->attachChatMetaToPhoneRows($merged);
    }

    private function resolveBookingLinkForPhone(string $phone): ?string
    {
        try {
            $booking = WhatsAppBooking::where('phone', $phone)->orderByDesc('created_at')->first();
            if (!$booking) {
                return null;
            }
            $id = $booking->booking_id ?? $booking->id;
            if ($id === null) {
                return null;
            }
            return route('admin.booking.details', [$id, 'web_page' => 'details']);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Normalize a phone for matching app customers/providers and CRM leads.
     * Strips a leading international 00, then if exactly 12 digits starting with 91 (India) removes 91,
     * then uses the last 10 digits (typical national mobile).
     */
    private function normalizePhoneForSystemMatch(?string $phone): ?string
    {
        if (!$phone) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }

        if (strlen($digits) < 10) {
            return null;
        }

        return substr($digits, -10);
    }

    private function normalizeLeadPhone(?string $phone): ?string
    {
        return $this->normalizePhoneForSystemMatch($phone);
    }

    /**
     * Normalized 10-digit key → first matching customer (id, display name).
     *
     * @return array<string, array{id: string, name: string}>
     */
    private function getSystemMatchCustomerPhoneMap(): array
    {
        $ttl = (int) config('whatsappmodule.system_phone_match_cache_ttl', 300);
        if ($ttl > 0) {
            return Cache::remember(
                'whatsapp_admin_phone_match_customers_v2',
                $ttl,
                fn () => $this->buildSystemMatchCustomerPhoneMap()
            );
        }

        return $this->buildSystemMatchCustomerPhoneMap();
    }

    /**
     * @return array<string, array{id: string, name: string}>
     */
    private function buildSystemMatchCustomerPhoneMap(): array
    {
        $map = [];
        $users = User::query()
            ->inCustomerDirectory()
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->orderBy('id')
            ->get(['id', 'first_name', 'last_name', 'phone']);
        foreach ($users as $u) {
            $n = $this->normalizePhoneForSystemMatch($u->phone);
            if ($n === null || isset($map[$n])) {
                continue;
            }
            $name = trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? ''));
            $map[$n] = [
                'id' => (string) $u->id,
                'name' => $name !== '' ? $name : translate('Customer'),
            ];
        }

        return $map;
    }

    /**
     * Normalized 10-digit key → first matching provider (id, display name).
     *
     * @return array<string, array{id: string, name: string}>
     */
    private function getSystemMatchProviderPhoneMap(): array
    {
        $ttl = (int) config('whatsappmodule.system_phone_match_cache_ttl', 300);
        if ($ttl > 0) {
            return Cache::remember(
                'whatsapp_admin_phone_match_providers_v2',
                $ttl,
                fn () => $this->buildSystemMatchProviderPhoneMap()
            );
        }

        return $this->buildSystemMatchProviderPhoneMap();
    }

    /**
     * @return array<string, array{id: string, name: string}>
     */
    private function buildSystemMatchProviderPhoneMap(): array
    {
        $map = [];
        $rows = Provider::query()
            ->orderBy('id')
            ->get(['id', 'company_name', 'contact_person_name', 'company_phone', 'contact_person_phone']);
        foreach ($rows as $r) {
            $displayName = (string) ($r->company_name ?: $r->contact_person_name ?: '');
            if ($displayName === '') {
                $displayName = translate('Provider');
            }
            foreach ([$r->company_phone ?? '', $r->contact_person_phone ?? ''] as $p) {
                $n = $this->normalizePhoneForSystemMatch($p);
                if ($n === null || isset($map[$n])) {
                    continue;
                }
                $map[$n] = [
                    'id' => (string) $r->id,
                    'name' => $displayName,
                ];
            }
        }

        return $map;
    }

    /**
     * @return array{
     *     kind: string,
     *     customer: ?array{id: string, name: string, url: string},
     *     provider: ?array{id: string, name: string, url: string}
     * }
     */
    private function resolveSystemLinkForRawPhone(?string $rawPhone): array
    {
        $norm = $this->normalizePhoneForSystemMatch($rawPhone);
        if ($norm === null) {
            return [
                'kind' => 'none',
                'customer' => null,
                'provider' => null,
            ];
        }

        $custMap = $this->getSystemMatchCustomerPhoneMap();
        $provMap = $this->getSystemMatchProviderPhoneMap();
        $c = $custMap[$norm] ?? null;
        $p = $provMap[$norm] ?? null;

        $customer = $c ? [
            'id' => $c['id'],
            'name' => $c['name'],
            'url' => route('admin.customer.detail', [$c['id'], 'web_page' => 'overview']),
        ] : null;

        $provider = $p ? [
            'id' => $p['id'],
            'name' => $p['name'],
            'url' => route('admin.provider.details', [$p['id'], 'web_page' => 'overview']),
        ] : null;

        $kind = 'none';
        if ($customer !== null && $provider !== null) {
            $kind = 'both';
        } elseif ($customer !== null) {
            $kind = 'customer';
        } elseif ($provider !== null) {
            $kind = 'provider';
        }

        return [
            'kind' => $kind,
            'customer' => $customer,
            'provider' => $provider,
        ];
    }

    /**
     * Title line for chat list / header: customer or provider name from CRM when linked,
     * otherwise WhatsApp user name, otherwise digits only.
     *
     * @param  array<string, mixed>  $systemLink
     */
    private function formatWhatsappChatDisplayLine(string $rawPhone, ?string $whatsappUserName, array $systemLink): string
    {
        $digits = preg_replace('/\D+/', '', $rawPhone) ?? '';
        $phoneDisplay = $digits === '' ? '—' : (strlen($digits) > 10 ? substr($digits, -10) : $digits);
        $wa = trim((string) ($whatsappUserName ?? ''));
        $kind = $systemLink['kind'] ?? 'none';
        $cust = $systemLink['customer'] ?? null;
        $prov = $systemLink['provider'] ?? null;
        $custName = is_array($cust) ? trim((string) ($cust['name'] ?? '')) : '';
        $provName = is_array($prov) ? trim((string) ($prov['name'] ?? '')) : '';

        if ($kind === 'customer') {
            $label = $custName !== '' ? $custName : ($wa !== '' ? $wa : '');

            return $label !== '' ? $label . ' (' . $phoneDisplay . ')' : $phoneDisplay;
        }
        if ($kind === 'provider') {
            $label = $provName !== '' ? $provName : ($wa !== '' ? $wa : '');

            return $label !== '' ? $label . ' (' . $phoneDisplay . ')' : $phoneDisplay;
        }
        if ($kind === 'both') {
            $parts = array_values(array_filter([$custName !== '' ? $custName : null, $provName !== '' ? $provName : null]));
            if ($parts !== []) {
                return implode(' · ', $parts) . ' (' . $phoneDisplay . ')';
            }
        }
        if ($wa !== '') {
            return $wa . ' (' . $phoneDisplay . ')';
        }

        return $phoneDisplay;
    }

    /**
     * Display name for quick-reply placeholder {customer_name}: CRM customer if linked,
     * else provider (when only provider / fallback when both), else WhatsApp profile name.
     *
     * @param  array<string, mixed>  $systemLink
     */
    private function resolveContactNameForTemplates(?WhatsAppUser $waUser, array $systemLink): string
    {
        $kind = $systemLink['kind'] ?? 'none';
        $customer = $systemLink['customer'] ?? null;
        $provider = $systemLink['provider'] ?? null;
        $custName = is_array($customer) ? trim((string) ($customer['name'] ?? '')) : '';
        $provName = is_array($provider) ? trim((string) ($provider['name'] ?? '')) : '';

        if (($kind === 'customer' || $kind === 'both') && $custName !== '') {
            return $custName;
        }
        if (($kind === 'both' || $kind === 'provider') && $provName !== '') {
            return $provName;
        }
        $wa = trim((string) ($waUser?->name ?? ''));

        return $wa !== '' ? $wa : '';
    }

    /**
     * @return array{provider: int, customer: int, invalid: int, unknown: int, future_customer: int}
     */
    private function emptyLeadTypeCountMap(): array
    {
        return [
            Lead::TYPE_PROVIDER => 0,
            Lead::TYPE_CUSTOMER => 0,
            Lead::TYPE_INVALID => 0,
            Lead::TYPE_UNKNOWN => 0,
            Lead::TYPE_FUTURE_CUSTOMER => 0,
        ];
    }

    /**
     * CRM lead counts by type for each normalized phone (last 10 digits).
     *
     * @param  array<int, string>  $phones
     * @return array<string, array{provider: int, customer: int, invalid: int, unknown: int, future_customer: int}>
     */
    private function resolveLeadTypeCountsByNormalizedPhone(array $phones): array
    {
        $normalizedPhones = collect($phones)
            ->map(fn ($phone) => $this->normalizeLeadPhone($phone))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($normalizedPhones === []) {
            return [];
        }

        $map = [];
        foreach ($normalizedPhones as $normalizedPhone) {
            $map[$normalizedPhone] = $this->emptyLeadTypeCountMap();
        }

        $rows = Lead::query()
            ->whereNotNull('phone_number')
            ->where('phone_number', '!=', '')
            ->where(function ($query) use ($normalizedPhones) {
                foreach ($normalizedPhones as $normalizedPhone) {
                    $query->orWhere('phone_number', $normalizedPhone)
                        ->orWhere('phone_number', 'like', '%'.$normalizedPhone);
                }
            })
            ->get(['phone_number', 'lead_type']);

        foreach ($rows as $row) {
            $phoneKey = $this->normalizeLeadPhone($row->phone_number);
            $type = (string) ($row->lead_type ?? '');
            if ($phoneKey === null || ! isset($map[$phoneKey]) || ! array_key_exists($type, $map[$phoneKey])) {
                continue;
            }
            $map[$phoneKey][$type]++;
        }

        return $map;
    }

    /**
     * @param array<int, string> $phones
     * @return array<string, array{primary_id:int, count:int}>
     */
    private function resolveLeadMetaByNormalizedPhone(array $phones): array
    {
        $normalizedPhones = collect($phones)
            ->map(fn ($phone) => $this->normalizeLeadPhone($phone))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($normalizedPhones)) {
            return [];
        }

        $rows = Lead::query()
            ->whereNotNull('phone_number')
            ->where('phone_number', '!=', '')
            ->where(function ($query) use ($normalizedPhones) {
                foreach ($normalizedPhones as $normalizedPhone) {
                    $query->orWhere('phone_number', $normalizedPhone)
                        ->orWhere('phone_number', 'like', '%'.$normalizedPhone);
                }
            })
            ->orderByDesc('id')
            ->get(['id', 'phone_number']);

        $map = [];
        foreach ($rows as $lead) {
            $phoneKey = $this->normalizeLeadPhone($lead->phone_number);
            if ($phoneKey === null) {
                continue;
            }
            if (! isset($map[$phoneKey])) {
                $map[$phoneKey] = [
                    'primary_id' => (int) $lead->id,
                    'count' => 0,
                ];
            }
            $map[$phoneKey]['count']++;
        }

        return $map;
    }

    /**
     * @param \Illuminate\Support\Collection<int, Lead> $leads
     * @return array<int, array{is_open: bool}>
     */
    private function buildLeadStatusMap(\Illuminate\Support\Collection $leads): array
    {
        if ($leads->isEmpty()) {
            return [];
        }

        $leadIds = $leads->pluck('id')->all();

        $histories = LeadTypeHistory::whereIn('lead_id', $leadIds)
            ->whereIn('type', [Lead::TYPE_CUSTOMER, Lead::TYPE_PROVIDER])
            ->currentFirst()
            ->get();

        $latestByComposite = [];
        foreach ($histories as $history) {
            $compositeKey = $history->lead_id . '|' . $history->type;
            if (!isset($latestByComposite[$compositeKey])) {
                $latestByComposite[$compositeKey] = $history;
            }
        }

        $customerStatusIds = [];
        $providerStatusIds = [];
        foreach ($latestByComposite as $key => $history) {
            $data = is_array($history->data) ? $history->data : [];
            if (str_ends_with((string) $key, '|' . Lead::TYPE_CUSTOMER) && !empty($data['customer_lead_status_id'])) {
                $customerStatusIds[] = (int) $data['customer_lead_status_id'];
            }
            if (str_ends_with((string) $key, '|' . Lead::TYPE_PROVIDER) && !empty($data['provider_lead_status_id'])) {
                $providerStatusIds[] = (int) $data['provider_lead_status_id'];
            }
        }

        $customerStatuses = !empty($customerStatusIds)
            ? CustomerLeadStatus::whereIn('id', array_unique($customerStatusIds))->get()->keyBy('id')
            : collect();
        $providerStatuses = !empty($providerStatusIds)
            ? ProviderLeadStatus::whereIn('id', array_unique($providerStatusIds))->get()->keyBy('id')
            : collect();

        $map = [];
        foreach ($leads as $lead) {
            $history = $latestByComposite[$lead->id . '|' . $lead->lead_type] ?? null;
            $map[$lead->id] = [
                'is_open' => $this->isLeadOpenByTypeHistory($lead, $history, $customerStatuses, $providerStatuses),
            ];
        }

        return $map;
    }

    /**
     * Mirror Lead module rules:
     * - Open: unknown, or customer/provider with base_type not in [completed, cancel], and not closed as non-responsive
     * - Closed: invalid, future_customer, future_provider, non-responsive, or base_type completed/cancel.
     *
     * @param \Illuminate\Support\Collection<int, CustomerLeadStatus>|null $customerStatuses
     * @param \Illuminate\Support\Collection<int, ProviderLeadStatus>|null $providerStatuses
     */
    private function isLeadOpenByTypeHistory(
        Lead $lead,
        ?\Modules\LeadManagement\Entities\LeadTypeHistory $typeHistory,
        ?\Illuminate\Support\Collection $customerStatuses = null,
        ?\Illuminate\Support\Collection $providerStatuses = null
    ): bool {
        if ($lead->lead_type === Lead::TYPE_UNKNOWN) {
            return ! $lead->isNonResponsive();
        }

        if (in_array($lead->lead_type, [Lead::TYPE_INVALID, Lead::TYPE_FUTURE_CUSTOMER, Lead::TYPE_FUTURE_PROVIDER], true)) {
            return false;
        }

        $data = ($typeHistory && is_array($typeHistory->data)) ? $typeHistory->data : [];

        if ($lead->lead_type === Lead::TYPE_CUSTOMER) {
            if ($lead->isNonResponsive()) {
                return false;
            }

            $statusId = $data['customer_lead_status_id'] ?? null;
            if (!$statusId) {
                return true;
            }
            $status = $customerStatuses?->get((int) $statusId) ?? CustomerLeadStatus::find($statusId);
            $baseType = strtolower((string) ($status?->base_type ?? 'pending'));
            return !in_array($baseType, ['completed', 'cancel'], true);
        }

        if ($lead->lead_type === Lead::TYPE_PROVIDER) {
            if ($lead->isNonResponsive()) {
                return false;
            }

            $statusId = $data['provider_lead_status_id'] ?? null;
            if (!$statusId) {
                return true;
            }
            $status = $providerStatuses?->get((int) $statusId) ?? ProviderLeadStatus::find($statusId);
            $baseType = strtolower((string) ($status?->base_type ?? 'pending'));
            return !in_array($baseType, ['completed', 'cancel'], true);
        }

        return false;
    }

    /**
     * @return array{
     *     chats: \Illuminate\Support\Collection<int, object>,
     *     chatHandlers: array<int, array{key: string, label: string}>,
     *     handlerFilters: array<int, string>,
     *     handlerFilter: string,
     *     list_counts?: array{total: int, unread: int, read: int}
     * }
     */
    private function resolveWhatsAppFilteredActiveChats(
        Request $request,
        bool $humanSupportTab,
        ?int $page = null,
        ?int $perPage = null
    ): array {
        $handlerFilters = $this->normalizeWaHandlerFilters($request);
        /** @deprecated Single-param UI; derived for header quick-select */
        $handlerFilter = $handlerFilters === [] ? 'all' : (count($handlerFilters) === 1 ? $handlerFilters[0] : 'all');
        $chatHandlers = $this->buildActiveChatHandlerFilterOptions($humanSupportTab);

        if ($page !== null && $perPage !== null && $this->canUseSqlPaginatedActiveChats($request, $humanSupportTab)) {
            $unreadState = $this->normalizeWaUnreadStateFilterForSql($request);
            $offset = ($page - 1) * $perPage;

            $chats = $this->enrichActiveChatRows($this->fetchActiveChatRows($offset, $perPage, $unreadState));
            if ($page === 1) {
                try {
                    $chats = $this->pinRequestedPhoneInChatPage($request, $chats, $humanSupportTab);
                } catch (\Throwable $e) {
                    \Log::warning('WhatsApp pinRequestedPhoneInChatPage failed.', ['error' => $e->getMessage()]);
                }
                if ($unreadState !== null) {
                    $chats = $this->applyWhatsAppUnreadStateFilter($chats, $request);
                }
            }

            return [
                'chats' => $chats,
                'chatHandlers' => $chatHandlers,
                'handlerFilters' => $handlerFilters,
                'handlerFilter' => $handlerFilter,
                'list_counts' => $this->buildActiveChatListCounts($unreadState),
            ];
        }

        $baseChats = $humanSupportTab
            ? $this->getHumanSupportChatsList()
            : $this->getActiveChatsList();

        $chats = $baseChats->filter(function ($chat) use ($handlerFilters) {
            return WhatsAppChatHandler::matchesFilters($chat->handled_by_key ?? null, $handlerFilters);
        })->values();

        $facetChats = $this->applyWhatsAppConversationFacetFilters($chats, $request);
        $facetChats = $this->applyWhatsAppSystemLinkAndDateFilters($facetChats, $request);
        $facetCounts = $this->computeWhatsAppActiveChatUnreadSplit($facetChats);

        $chats = $this->applyWhatsAppUnreadStateFilter($facetChats, $request);
        $filteredTotal = $chats->count();
        $listCounts = [
            'total' => $facetCounts['total'],
            'unread' => $facetCounts['unread'],
            'read' => $facetCounts['read'],
            'filtered_total' => $filteredTotal,
        ];

        if ($page !== null && $perPage !== null) {
            $offset = ($page - 1) * $perPage;
            $chats = $chats->slice($offset, $perPage)->values();
        }

        if ($page === null || $page === 1) {
            try {
                $chats = $this->pinRequestedPhoneInChatPage($request, $chats, $humanSupportTab);
            } catch (\Throwable $e) {
                \Log::warning('WhatsApp pinRequestedPhoneInChatPage failed.', ['error' => $e->getMessage()]);
            }
            $chats = $this->applyWhatsAppUnreadStateFilter($chats, $request);
        }

        return [
            'chats' => $chats,
            'chatHandlers' => $chatHandlers,
            'handlerFilters' => $handlerFilters,
            'handlerFilter' => $handlerFilter,
            'list_counts' => $listCounts,
        ];
    }

    /**
     * Keep the open thread on page 1 of the left list (deep-link / currently open chat).
     *
     * @param  \Illuminate\Support\Collection<int, object>  $chats
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function pinRequestedPhoneInChatPage(Request $request, \Illuminate\Support\Collection $chats, bool $humanSupportTab): \Illuminate\Support\Collection
    {
        $want = trim((string) $request->get('phone', ''));
        if ($want === '') {
            return $chats;
        }

        $matched = $chats->first(fn ($chat) => WhatsAppThreadPhoneKeys::matches($want, (string) ($chat->phone ?? '')));
        if ($matched) {
            if (! $this->whatsAppChatMatchesUnreadStateFilter($matched, $request)) {
                return $chats
                    ->reject(fn ($chat) => WhatsAppThreadPhoneKeys::matches($want, (string) ($chat->phone ?? '')))
                    ->values();
            }
            if ($request->ajax()) {
                return $chats;
            }

            return $chats
                ->reject(fn ($chat) => (string) ($chat->phone ?? '') === (string) ($matched->phone ?? ''))
                ->prepend($matched)
                ->values();
        }

        if ($humanSupportTab) {
            return $chats;
        }

        $row = $this->fetchActiveChatRowForPhone($want);
        if ($row === null) {
            return $chats;
        }

        $enriched = $this->enrichActiveChatRows(collect([$row]))->first();
        if ($enriched === null || ! $this->whatsAppChatMatchesUnreadStateFilter($enriched, $request)) {
            return $chats;
        }

        return $chats->prepend($enriched)->values();
    }

    private function fetchActiveChatRowForPhone(string $phone): ?object
    {
        $keys = WhatsAppThreadPhoneKeys::keys($phone);
        $digits = preg_replace('/\D+/', '', $phone) ?: '';
        $last10 = strlen($digits) >= 10 ? substr($digits, -10) : $digits;
        $table = config('whatsappmodule.tables.messages', 'whatsapp_messages');
        $channel = SocialInboxChannel::current();

        $messageQuery = DB::table($table)->where('channel', $channel);
        $messageQuery->where(function ($q) use ($keys, $last10) {
            if ($keys !== []) {
                $q->whereIn('phone', $keys);
            }
            if ($last10 !== '') {
                if ($keys !== []) {
                    $q->orWhere('phone', 'like', '%'.$last10);
                } else {
                    $q->where('phone', 'like', '%'.$last10);
                }
            }
        });
        $latest = $messageQuery
            ->orderByDesc('created_at')
            ->first(['phone', 'direction', 'status', 'message_text', 'created_at']);

        if ($latest !== null) {
            $latest->message_text = substr((string) ($latest->message_text ?? ''), 0, 80);
            $latest->unread_count = (int) DB::table($table)
                ->where('channel', $channel)
                ->where('phone', $latest->phone)
                ->where('direction', 'IN')
                ->whereNull('admin_seen_at')
                ->count();

            return $latest;
        }

        $userQuery = WhatsAppUser::query();
        $userQuery->where(function ($q) use ($keys, $last10) {
            if ($keys !== []) {
                $q->whereIn('phone', $keys);
            }
            if ($last10 !== '') {
                if ($keys !== []) {
                    $q->orWhere('phone', 'like', '%'.$last10);
                } else {
                    $q->where('phone', 'like', '%'.$last10);
                }
            }
        });
        $user = $userQuery->first(['phone', 'updated_at', 'created_at']);
        if ($user === null) {
            return null;
        }

        return (object) [
            'phone' => (string) $user->phone,
            'direction' => '',
            'status' => '',
            'message_text' => '',
            'created_at' => $user->updated_at ?? $user->created_at,
            'unread_count' => 0,
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, object>  $chats
     * @return array{total: int, unread: int, read: int}
     */
    private function computeWhatsAppActiveChatCounts(\Illuminate\Support\Collection $chats): array
    {
        return $this->computeWhatsAppActiveChatUnreadSplit($chats);
    }

    /**
     * @return array<int, string> assignee keys: "ai" or admin user id as string
     */
    private function normalizeWaHandlerFilters(Request $request): array
    {
        $raw = $request->get('handlers');
        if (is_array($raw)) {
            $out = [];
            foreach ($raw as $v) {
                if ($v === null || $v === '') {
                    continue;
                }
                $s = trim((string) $v);
                if ($s === '' || strcasecmp($s, 'all') === 0) {
                    continue;
                }
                $out[] = strcasecmp($s, 'ai') === 0 ? 'ai' : $s;
            }

            return array_values(array_unique($out));
        }

        $single = trim((string) $request->get('handler', ''));
        if ($single === '' || strcasecmp($single, 'all') === 0) {
            return [];
        }
        if (strcasecmp($single, 'ai') === 0) {
            return ['ai'];
        }

        return [$single];
    }

    /**
     * Normalize repeated query params (e.g. chat_status_ids[]) plus legacy single (e.g. chat_status_id).
     *
     * @param  mixed  $legacySingle
     * @return array<int, int>
     */
    private function normalizeWaIntIdArray(Request $request, string $arrayKey, $legacySingle): array
    {
        $raw = $request->get($arrayKey);
        $ids = [];
        if (is_array($raw)) {
            foreach ($raw as $v) {
                $i = (int) $v;
                if ($i > 0) {
                    $ids[] = $i;
                }
            }
        }
        if ($ids === [] && $legacySingle !== null && $legacySingle !== '') {
            $i = (int) $legacySingle;
            if ($i > 0) {
                $ids[] = $i;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return list<string>
     */
    private function normalizeWaChatStatusBuckets(Request $request): array
    {
        $raw = $request->get('chat_status_buckets', $request->get('chat_status_bucket'));
        if (! is_array($raw)) {
            $raw = $raw !== null && $raw !== '' ? [$raw] : [];
        }

        $out = [];
        foreach ($raw as $v) {
            $bucket = strtolower(trim((string) $v));
            if (in_array($bucket, [WhatsAppChatStatusBucket::OPEN, WhatsAppChatStatusBucket::CLOSED], true)) {
                $out[] = $bucket;
            }
        }

        $out = array_values(array_unique($out));
        if (in_array(WhatsAppChatStatusBucket::OPEN, $out, true)
            && in_array(WhatsAppChatStatusBucket::CLOSED, $out, true)
        ) {
            return [];
        }

        return $out;
    }

    /**
     * @return array<int, string> e.g. ["unread","read"]
     */
    private function normalizeWaUnreadStateFilter(Request $request): array
    {
        $raw = $request->get('unread_state');
        if (!is_array($raw)) {
            $one = $raw !== null && $raw !== '' ? strtolower(trim((string) $raw)) : '';

            return in_array($one, ['unread', 'read'], true) ? [$one] : [];
        }
        $out = [];
        foreach ($raw as $v) {
            $s = strtolower(trim((string) $v));
            if (in_array($s, ['unread', 'read'], true)) {
                $out[] = $s;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * @param  \Illuminate\Support\Collection<int, object>  $chats
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function whatsAppChatMatchesUnreadStateFilter(object $chat, Request $request): bool
    {
        $states = $this->normalizeWaUnreadStateFilter($request);
        if ($states === []) {
            return true;
        }
        $wantUnread = in_array('unread', $states, true);
        $wantRead = in_array('read', $states, true);
        if ($wantUnread && $wantRead) {
            return true;
        }
        $n = (int) ($chat->unread_count ?? 0);

        return $wantUnread ? $n > 0 : $n === 0;
    }

    private function applyWhatsAppUnreadStateFilter(\Illuminate\Support\Collection $chats, Request $request): \Illuminate\Support\Collection
    {
        $states = $this->normalizeWaUnreadStateFilter($request);
        if ($states === []) {
            return $chats;
        }
        $wantUnread = in_array('unread', $states, true);
        $wantRead = in_array('read', $states, true);
        if ($wantUnread && $wantRead) {
            return $chats;
        }

        return $chats->filter(function ($chat) use ($request) {
            return $this->whatsAppChatMatchesUnreadStateFilter($chat, $request);
        })->values();
    }

    /**
     * Narrow the left-rail chat list by configured thread status and/or tags (GET query).
     *
     * @param  \Illuminate\Support\Collection<int, object>  $chats
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function applyWhatsAppConversationFacetFilters(\Illuminate\Support\Collection $chats, Request $request): \Illuminate\Support\Collection
    {
        if (!$this->chatConfigurationTablesPresent()) {
            return $chats;
        }

        $statusIds = $this->normalizeWaIntIdArray($request, 'chat_status_ids', $request->get('chat_status_id'));
        if ($statusIds !== []) {
            $chats = $chats->filter(function ($chat) use ($statusIds) {
                $st = $chat->chat_status ?? null;
                $id = is_array($st) ? (int) ($st['id'] ?? 0) : 0;

                return in_array($id, $statusIds, true);
            })->values();
        }

        $statusBuckets = $this->normalizeWaChatStatusBuckets($request);
        if ($statusBuckets !== []) {
            $chats = $chats->filter(function ($chat) use ($statusBuckets) {
                $st = is_array($chat->chat_status ?? null) ? $chat->chat_status : null;

                return WhatsAppChatStatusBucket::matches($st, $statusBuckets);
            })->values();
        }

        $tagIds = $request->get('chat_tag_ids', []);
        if (!is_array($tagIds)) {
            $tagIds = $tagIds !== null && $tagIds !== '' ? [(int) $tagIds] : [];
        }
        $tagIds = array_values(array_unique(array_filter(array_map('intval', $tagIds), static fn (int $id): bool => $id > 0)));
        if ($tagIds !== []) {
            $chats = $chats->filter(function ($chat) use ($tagIds) {
                $tags = $chat->chat_tags ?? [];
                if (!is_array($tags) || $tags === []) {
                    return false;
                }
                $have = collect($tags)->map(static fn ($t) => (int) ($t['id'] ?? 0))->filter()->all();

                return count(array_intersect($have, $tagIds)) > 0;
            })->values();
        }

        return $chats;
    }

    /**
     * @return array<int, string>
     */
    private function normalizeWaSystemKindsFilter(Request $request): array
    {
        $raw = $request->get('system_kinds');
        if (!is_array($raw)) {
            $raw = $raw !== null && $raw !== '' ? [$raw] : [];
        }
        $allowed = ['none', 'customer', 'provider', 'both'];
        $out = [];
        foreach ($raw as $v) {
            $s = strtolower(trim((string) $v));
            if (in_array($s, $allowed, true)) {
                $out[] = $s;
            }
        }

        return array_values(array_unique($out));
    }

    private function parseWaFilterDateBoundary(Request $request, string $key, bool $endOfDay): ?Carbon
    {
        $raw = trim((string) $request->query($key, ''));
        if ($raw === '') {
            return null;
        }
        try {
            $c = Carbon::createFromFormat('Y-m-d', $raw, config('app.timezone'));

            return $endOfDay ? $c->copy()->endOfDay() : $c->copy()->startOfDay();
        } catch (\Throwable $e) {
            try {
                $c = Carbon::parse($raw, config('app.timezone'));

                return $endOfDay ? $c->copy()->endOfDay() : $c->copy()->startOfDay();
            } catch (\Throwable $e2) {
                return null;
            }
        }
    }

    private function waCarbonFromDbDateTime(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return Carbon::parse($value, config('app.timezone'));
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function waChatSystemLinkAsArray(object $chat): array
    {
        $sl = $chat->system_link ?? null;
        if (is_array($sl)) {
            return $sl;
        }
        if (is_object($sl)) {
            $decoded = json_decode(json_encode($sl), true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    /**
     * CRM link kind: none | customer | provider | both.
     *
     * @param  \Illuminate\Support\Collection<int, object>  $chats
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function applyWhatsAppSystemLinkAndDateFilters(\Illuminate\Support\Collection $chats, Request $request): \Illuminate\Support\Collection
    {
        $kinds = $this->normalizeWaSystemKindsFilter($request);
        if ($kinds !== []) {
            $chats = $chats->filter(function ($chat) use ($kinds) {
                $sl = $this->waChatSystemLinkAsArray($chat);
                $kind = strtolower((string) ($sl['kind'] ?? 'none'));

                return in_array($kind, $kinds, true);
            })->values();
        }

        $lmFrom = $this->parseWaFilterDateBoundary($request, 'last_inbound_from', false);
        $lmTo = $this->parseWaFilterDateBoundary($request, 'last_inbound_to', true);
        if ($lmFrom !== null || $lmTo !== null) {
            $chats = $chats->filter(function ($chat) use ($lmFrom, $lmTo) {
                $t = $this->waCarbonFromDbDateTime($chat->last_inbound_at ?? null);
                if ($t === null) {
                    return false;
                }
                if ($lmFrom !== null && $t->lt($lmFrom)) {
                    return false;
                }
                if ($lmTo !== null && $t->gt($lmTo)) {
                    return false;
                }

                return true;
            })->values();
        }

        $csFrom = $this->parseWaFilterDateBoundary($request, 'chat_started_from', false);
        $csTo = $this->parseWaFilterDateBoundary($request, 'chat_started_to', true);
        if ($csFrom !== null || $csTo !== null) {
            $chats = $chats->filter(function ($chat) use ($csFrom, $csTo) {
                $t = $this->waCarbonFromDbDateTime($chat->thread_started_at ?? null);
                if ($t === null) {
                    return false;
                }
                if ($csFrom !== null && $t->lt($csFrom)) {
                    return false;
                }
                if ($csTo !== null && $t->gt($csTo)) {
                    return false;
                }

                return true;
            })->values();
        }

        return $chats;
    }

    private function chatConfigurationTablesPresent(): bool
    {
        return Schema::hasTable('whatsapp_chat_statuses')
            && Schema::hasTable('whatsapp_chat_tags')
            && Schema::hasTable('whatsapp_chat_thread_meta')
            && Schema::hasTable('whatsapp_chat_thread_tags');
    }

    /**
     * Assign-only agents may send on threads they currently own; full reply permission sends on any human-handled thread.
     */
    private function authorizeWhatsappThreadSend(string $threadPhone): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(403);
        }
        if ($user->can('whatsapp_chat_reply')) {
            return;
        }
        if (!$user->can('whatsapp_chat_assign')) {
            abort(403);
        }

        $waUser = WhatsAppUser::query()
            ->where('phone', $threadPhone)
            ->where('channel', SocialInboxChannel::current())
            ->first();

        if (
            !$waUser
            || !Lead::assigneeIsHuman($waUser->handled_by)
            || (string) $waUser->handled_by !== (string) $user->id
        ) {
            abort(403);
        }
    }

    private function forgetWhatsappChatCaches(?string $phone = null): void
    {
        WhatsAppActiveChatsListCache::forgetAll();
        if ($phone !== null && $phone !== '') {
            WhatsAppActiveChatsListCache::forgetChatFull($phone);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildChatMetaPayloadForPhone(string $phone): array
    {
        if (!$this->chatConfigurationTablesPresent()) {
            return [
                'chat_status' => null,
                'chat_tags' => [],
                'chat_status_applied_id' => null,
                'chat_statuses_all' => [],
                'chat_tags_all' => [],
            ];
        }

        $defaultOpen = WhatsAppChatStatus::query()
            ->where('bucket', 'open')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();

        $meta = WhatsAppChatThreadMeta::query()->where('phone', $phone)->with('status')->first();
        $appliedId = $meta?->whatsapp_chat_status_id;
        $statusModel = $meta?->status ?? $defaultOpen;

        $chatStatus = null;
        if ($statusModel) {
            $chatStatus = [
                'id' => (int) $statusModel->id,
                'name' => (string) $statusModel->name,
                'bucket' => (string) $statusModel->bucket,
                'is_implicit' => $appliedId === null && $defaultOpen && (int) $statusModel->id === (int) $defaultOpen->id,
            ];
        }

        $tags = [];
        if ($meta) {
            $tags = $meta->tags()->get(['whatsapp_chat_tags.id', 'whatsapp_chat_tags.name', 'whatsapp_chat_tags.color'])
                ->map(static fn ($t) => [
                    'id' => (int) $t->id,
                    'name' => (string) $t->name,
                    'color' => (string) $t->color,
                ])
                ->values()
                ->all();
        }

        return [
            'chat_status' => $chatStatus,
            'chat_tags' => $tags,
            'chat_status_applied_id' => $appliedId !== null ? (int) $appliedId : null,
            'chat_statuses_all' => WhatsAppChatStatus::query()
                ->orderBy('bucket')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['id', 'name', 'bucket'])
                ->map(static fn ($s) => [
                    'id' => (int) $s->id,
                    'name' => (string) $s->name,
                    'bucket' => (string) $s->bucket,
                ])
                ->values()
                ->all(),
            'chat_tags_all' => WhatsAppChatTag::query()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['id', 'name', 'color'])
                ->map(static fn ($t) => [
                    'id' => (int) $t->id,
                    'name' => (string) $t->name,
                    'color' => (string) $t->color,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @param \Illuminate\Support\Collection<int, object> $rows
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function attachChatMetaToPhoneRows(\Illuminate\Support\Collection $rows): \Illuminate\Support\Collection
    {
        if (!$this->chatConfigurationTablesPresent() || $rows->isEmpty()) {
            return $rows;
        }

        $phones = $rows->pluck('phone')->unique()->filter()->values()->all();
        if ($phones === []) {
            return $rows;
        }

        $lookupPhones = [];
        foreach ($phones as $phone) {
            foreach (WhatsAppThreadPhoneKeys::keys((string) $phone) as $key) {
                $lookupPhones[] = $key;
            }
        }
        $lookupPhones = array_values(array_unique($lookupPhones));

        $defaultOpen = WhatsAppChatStatus::query()
            ->where('bucket', 'open')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();

        $metasByKey = [];
        foreach (WhatsAppChatThreadMeta::query()->whereIn('phone', $lookupPhones)->with('status')->get() as $meta) {
            foreach (WhatsAppThreadPhoneKeys::keys((string) $meta->phone) as $key) {
                $metasByKey[$key] ??= $meta;
            }
        }

        $ch = SocialInboxChannel::current();
        $pivotTags = DB::table('whatsapp_chat_thread_tags as tt')
            ->join('whatsapp_chat_thread_meta as tm', function ($join) {
                $join->on('tt.phone', '=', 'tm.phone');
            })
            ->join('whatsapp_chat_tags as t', 'tt.whatsapp_chat_tag_id', '=', 't.id')
            ->whereIn('tt.phone', $lookupPhones)
            ->where('tm.channel', $ch)
            ->whereColumn('t.channel', 'tm.channel')
            ->orderBy('t.sort_order')
            ->orderBy('t.id')
            ->get(['tt.phone', 't.id', 't.name', 't.color']);

        $tagsByPhone = collect();
        foreach ($pivotTags as $tag) {
            foreach (WhatsAppThreadPhoneKeys::keys((string) $tag->phone) as $key) {
                $existing = $tagsByPhone->get($key, collect());
                $tagsByPhone[$key] = $existing->push($tag);
            }
        }

        return $rows->map(function ($row) use ($metasByKey, $tagsByPhone, $defaultOpen) {
            $phone = $row->phone ?? null;
            if ($phone === null || $phone === '') {
                $row->chat_status = null;
                $row->chat_tags = [];

                return $row;
            }

            $meta = null;
            foreach (WhatsAppThreadPhoneKeys::keys((string) $phone) as $key) {
                if (isset($metasByKey[$key])) {
                    $meta = $metasByKey[$key];
                    break;
                }
            }
            $appliedId = $meta?->whatsapp_chat_status_id;
            $statusModel = $meta?->status ?? $defaultOpen;

            if ($statusModel) {
                $row->chat_status = [
                    'id' => (int) $statusModel->id,
                    'name' => (string) $statusModel->name,
                    'bucket' => (string) $statusModel->bucket,
                    'is_implicit' => $appliedId === null && $defaultOpen && (int) $statusModel->id === (int) $defaultOpen->id,
                ];
            } else {
                $row->chat_status = null;
            }

            $tagRows = collect();
            foreach (WhatsAppThreadPhoneKeys::keys((string) $phone) as $key) {
                $tagRows = $tagRows->merge($tagsByPhone->get($key, collect()));
            }

            $row->chat_tags = $tagRows
                ->unique(static fn ($t) => (int) ($t->id ?? 0))
                ->map(static fn ($t) => [
                    'id' => (int) $t->id,
                    'name' => (string) $t->name,
                    'color' => (string) $t->color,
                ])
                ->values()
                ->all();

            return $row;
        });
    }
}
