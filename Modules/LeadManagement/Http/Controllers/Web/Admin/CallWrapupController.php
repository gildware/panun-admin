<?php

namespace Modules\LeadManagement\Http\Controllers\Web\Admin;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\BookingModule\Entities\Booking;
use Modules\CategoryManagement\Entities\Category;
use Modules\LeadManagement\Entities\CustomerLeadArea;
use Modules\LeadManagement\Entities\CustomerLeadStatus;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadTypeHistory;
use Modules\LeadManagement\Entities\ProviderLeadStatus;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Services\CallLinkGuardService;
use Modules\LeadManagement\Services\CallWrapupService;
use Modules\LeadManagement\Services\ManualCallLogWrapupService;
use Modules\LeadManagement\Services\CallWrapupWhatsAppService;
use Modules\LeadManagement\Services\LeadOpenStatusService;
use Modules\LeadManagement\Services\SuperfoneCallService;
use Modules\ServiceManagement\Entities\Service;
use Modules\UserManagement\Entities\User;
use Modules\ZoneManagement\Entities\Zone;

class CallWrapupController extends Controller
{
    public function __construct(
        private readonly CallWrapupService $wrapup,
        private readonly SuperfoneCallService $calls,
        private readonly CallWrapupWhatsAppService $whatsapp,
    ) {}

    public function pending(): JsonResponse
    {
        $user = Auth::user();
        $this->wrapup->ensurePendingCallOwnersCached();
        $snoozes = $user instanceof User ? $this->wrapup->lockSnoozeStatesFor($user) : [];
        $call = $user instanceof User ? $this->wrapup->pendingLockFor($user) : null;
        $alert = ($user instanceof User && $call === null)
            ? $this->wrapup->pendingAlertFor($user)
            : null;

        return response()->json([
            'pending' => $call !== null,
            'call_id' => $call?->id,
            'url' => $call ? route('admin.calls.wrap-up.modal', $call) : null,
            'modal_url' => $call ? route('admin.calls.wrap-up.modal', $call) : null,
            'alert' => $alert,
            'snooze' => $snoozes[0] ?? null,
            'snoozes' => $snoozes,
        ]);
    }

    public function snooze(SuperfoneCall $call): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $ownsCall = (string) $call->employee_user_id === (string) $user->id
            || (function_exists('is_super_admin') && is_super_admin());
        if (! $ownsCall || $call->wrapup_completed_at || ! $call->wrapup_required_at) {
            return response()->json([
                'ok' => false,
                'message' => 'This call is no longer waiting to be finished.',
            ], 409);
        }

        if (! $this->wrapup->canSnoozeLockFor($user, (int) $call->id)) {
            return response()->json([
                'ok' => false,
                'message' => $this->wrapup->lockSnoozeDeniedMessageFor($user, (int) $call->id),
            ], 409);
        }

        $this->wrapup->snoozeLockFor($user, $call);
        $snoozes = $this->wrapup->lockSnoozeStatesFor($user);

        return response()->json([
            'ok' => true,
            'snoozed_minutes' => $this->wrapup->lockSnoozeMinutes(),
            'snooze' => $snoozes[0] ?? null,
            'snoozes' => $snoozes,
        ]);
    }

    public function resume(SuperfoneCall $call): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $this->wrapup->openLockSnoozeFor($user, (int) $call->id);

        return response()->json([
            'ok' => true,
            'call_id' => $call->id,
            'modal_url' => route('admin.calls.wrap-up.modal', $call),
        ]);
    }

    public function pick(Request $request, SuperfoneCall $call): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $result = $this->wrapup->claimUnassigned($call, $user);
        if (! $result['ok']) {
            return response()->json([
                'ok' => false,
                'message' => $result['message'] ?? 'Could not pick up this call.',
            ], 409);
        }

        $claimed = $result['call'];

        return response()->json([
            'ok' => true,
            'call_id' => $claimed->id,
            'modal_url' => route('admin.calls.wrap-up.modal', $claimed),
        ]);
    }

    public function dismiss(Request $request, SuperfoneCall $call): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $this->wrapup->passDismissedWrapupCall($call, $user);

        return response()->json([
            'ok' => true,
            'snoozed_minutes' => CallWrapupService::SNOOZE_MINUTES,
        ]);
    }

    public function dismissAll(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $callIds = $request->input('call_ids', []);
        if (! is_array($callIds)) {
            $callIds = [];
        }

        $count = 0;
        foreach (array_unique(array_map('intval', $callIds)) as $callId) {
            if ($callId <= 0) {
                continue;
            }
            $call = SuperfoneCall::query()->find($callId);
            if (! $call) {
                continue;
            }
            $this->wrapup->passDismissedWrapupCall($call, $user);
            $count++;
        }

        return response()->json([
            'ok' => true,
            'dismissed' => $count,
            'snoozed_minutes' => CallWrapupService::SNOOZE_MINUTES,
        ]);
    }

    public function index(): RedirectResponse
    {
        return redirect()->route('admin.dashboard');
    }

    public function show(SuperfoneCall $call): RedirectResponse
    {
        return redirect()->back(302, [], route('admin.dashboard'));
    }

    public function followupState(SuperfoneCall $call): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $call->loadMissing(['lead', 'booking']);

        return response()->json($this->wrapup->followupState($call));
    }

    public function modal(SuperfoneCall $call): View
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $editingWrapup = $call->wrapupStatus() === 'wrapped';
        if ($editingWrapup) {
            if (! $this->canManageWrapup($user, $call, true)) {
                abort(403);
            }
        } else {
            $this->calls->assignEmployee($call);
            if ($call->isDirty('employee_user_id')) {
                $call->save();
            }

            if ($this->wrapup->lockSnoozeIsHiddenFor($user, (int) $call->id)) {
                $this->wrapup->openLockSnoozeFor($user, (int) $call->id);
            }

            $locked = $this->wrapup->pendingLockFor($user);
            if ($locked && (int) $locked->id !== (int) $call->id) {
                $call = $locked;
            }

            if (! $this->canManageWrapup($user, $call, false)) {
                abort(403);
            }
        }

        $locked = $editingWrapup ? null : ($locked ?? $this->wrapup->pendingLockFor($user));

        $call->load([
            'lead.source:id,name',
            'lead.adSource:id,name',
            'booking.customer:id,first_name,last_name,phone',
            'booking.provider:id,company_name,contact_person_name',
            'booking.category:id,name',
            'booking.subCategory:id,name',
            'followup',
            'provider',
            'customer',
            'employee',
        ]);

        $reopenLead = null;
        $digits = (string) ($call->customer_phone_digits ?: '');
        $openStatus = app(LeadOpenStatusService::class);
        if (strlen($digits) >= 8) {
            $reopenCandidates = $openStatus->leadsForPhoneDigits($digits);
            if (filled($call->provider_id)) {
                $reopenCandidates = $reopenCandidates
                    ->reject(fn (Lead $lead) => in_array($lead->lead_type, [Lead::TYPE_PROVIDER, Lead::TYPE_FUTURE_PROVIDER], true))
                    ->values();
            }
            $reopenLead = $openStatus->firstReopenableNonResponsiveLead($reopenCandidates);
        }

        $existing = (! $call->lead_id && ! $call->booking_id)
            ? $this->calls->existingLinks($call, includeClosed: true)
            : ['leads' => collect(), 'bookings' => collect()];

        $linkGuard = app(CallLinkGuardService::class);
        $callerCtx = (! $call->lead_id && ! $call->booking_id)
            ? $linkGuard->resolveCallerContext($call)
            : null;
        $isRegisteredProviderCall = ($callerCtx['caller_kind'] ?? '') === CallLinkGuardService::CALLER_PROVIDER
            || filled($call->provider_id);
        $directLeads = $callerCtx
            ? $existing['leads']->filter(
                fn (Lead $l) => ($linkGuard->evaluateLead($call, $l, $callerCtx)['status'] ?? '') === CallLinkGuardService::STATUS_DIRECT
            )->values()
            : collect();
        $directBookings = $callerCtx
            ? $existing['bookings']->filter(
                fn (Booking $b) => ($linkGuard->evaluateBooking($call, $b, $callerCtx)['status'] ?? '') === CallLinkGuardService::STATUS_DIRECT
            )->values()
            : collect();
        $closedLeads = $callerCtx
            ? $existing['leads']->filter(function (Lead $lead) use ($linkGuard, $call, $callerCtx) {
                $guard = $linkGuard->evaluateLead($call, $lead, $callerCtx);

                return ($guard['status'] ?? '') === CallLinkGuardService::STATUS_CONFIRM
                    && ($guard['default_reason'] ?? '') === CallLinkGuardService::REASON_CLOSED_RECORD;
            })->values()
            : collect();
        $closedBookings = $callerCtx
            ? $existing['bookings']->filter(function (Booking $booking) use ($linkGuard, $call, $callerCtx) {
                $guard = $linkGuard->evaluateBooking($call, $booking, $callerCtx);

                return ($guard['status'] ?? '') === CallLinkGuardService::STATUS_CONFIRM
                    && ($guard['default_reason'] ?? '') === CallLinkGuardService::REASON_CLOSED_RECORD;
            })->values()
            : collect();
        $providerCustomerLeads = ($callerCtx && $isRegisteredProviderCall)
            ? $existing['leads']->filter(function (Lead $lead) use ($linkGuard, $call, $callerCtx) {
                if (in_array($lead->lead_type, [Lead::TYPE_PROVIDER, Lead::TYPE_FUTURE_PROVIDER], true)) {
                    return false;
                }
                $status = $linkGuard->evaluateLead($call, $lead, $callerCtx)['status'] ?? '';

                return in_array($status, [CallLinkGuardService::STATUS_DIRECT, CallLinkGuardService::STATUS_CONFIRM], true);
            })->values()
            : collect();
        $providerBookings = ($callerCtx && $isRegisteredProviderCall)
            ? $existing['bookings']->filter(function (Booking $booking) use ($linkGuard, $call, $callerCtx) {
                $status = $linkGuard->evaluateBooking($call, $booking, $callerCtx)['status'] ?? '';

                return in_array($status, [CallLinkGuardService::STATUS_DIRECT, CallLinkGuardService::STATUS_CONFIRM], true);
            })->values()
            : collect();
        $suggestedLeads = $isRegisteredProviderCall
            ? $providerCustomerLeads
            : ($directLeads->isNotEmpty() ? $directLeads : $closedLeads);
        $suggestedBookings = $isRegisteredProviderCall
            ? $providerBookings
            : ($directBookings->isNotEmpty() ? $directBookings : $closedBookings);

        $callHistory = $this->buildPreviousCalls($call);

        return view('leadmanagement::admin.calls.wrap-up-modal', [
            'call' => $call,
            'requirements' => $this->wrapup->requirements($call),
            'callStatusUi' => $this->wrapup->callStatusOptionsFor($call),
            'notRelevantReasons' => CallWrapupService::NOT_RELEVANT_REASONS,
            'notRelevantGuard' => $this->wrapup->evaluateNotRelevant($call, $user),
            'whatsappContext' => $this->whatsapp->contextFor($call),
            'whatsappSkipReasons' => CallWrapupWhatsAppService::skipReasonsForContext($this->whatsapp->contextFor($call)),
            'whatsappTemplatesUrl' => route('admin.calls.wrap-up.whatsapp-templates'),
            'whatsappDraftUrl' => route('admin.calls.wrap-up.whatsapp-draft', $call),
            'leadIsOpen' => $call->lead ? $openStatus->isLeadOpen($call->lead) : false,
            'bookingIsOpen' => $call->booking ? $call->booking->requiresMandatoryNextFollowup() : false,
            'wrapupFollowupState' => $this->wrapup->followupState($call),
            'linkedLeadDetails' => $call->lead ? $this->buildLeadDetails($call->lead) : null,
            'linkedBookingDetails' => $call->booking ? $this->buildBookingDetails($call->booking) : null,
            'previousCalls' => $callHistory['items'],
            'previousCallsTotal' => $callHistory['total'],
            'reopenLead' => $reopenLead,
            'suggestedLeads' => $call->lead_id ? collect() : $suggestedLeads->take(2)->values(),
            'suggestedBookings' => $call->booking_id ? collect() : $suggestedBookings->take(2)->values(),
            'suggestedLeadTotal' => $suggestedLeads->count(),
            'suggestedBookingTotal' => $suggestedBookings->count(),
            'locked' => ! $editingWrapup && $locked !== null && (int) $locked->id === (int) $call->id,
            'editingWrapup' => $editingWrapup,
            'lockSnoozeRemaining' => $this->wrapup->lockSnoozeRemainingFor($user, (int) $call->id),
            'lockSnoozeCount' => $this->wrapup->lockSnoozeCountFor($user, (int) $call->id),
            'lockSnoozeMinutes' => $this->wrapup->lockSnoozeMinutes(),
            'lockSnoozeMaxConcurrent' => $this->wrapup->lockSnoozeMaxConcurrent(),
            'canSnoozeLock' => $this->wrapup->canSnoozeLockFor($user, (int) $call->id),
        ]);
    }

    public function store(Request $request, SuperfoneCall $call): RedirectResponse|JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $editingWrapup = $call->wrapupStatus() === 'wrapped';
        if (! $this->canManageWrapup($user, $call, $editingWrapup)) {
            abort(403);
        }

        try {
            $completed = $this->wrapup->complete($call, $user, $request->all());
        } catch (\InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }
            toastr()->error($e->getMessage());

            return back()->withInput();
        } catch (\Throwable $e) {
            report($e);
            $msg = translate('Something_went_wrong');
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 500);
            }
            toastr()->error($msg);

            return back()->withInput();
        }

        $successMessage = $editingWrapup ? translate('Call_wrap_up_updated') : translate('Call_wrap_up_saved');
        $whatsappWarning = $this->wrapup->lastWhatsAppWarning;
        $whatsappStatus = $this->wrapup->lastWhatsAppStatus;

        if ($whatsappStatus === CallWrapupWhatsAppService::STATUS_SENT) {
            $successMessage = 'Call wrapped and WhatsApp update sent.';
        }

        $linkedUrls = [];
        try {
            $linkedUrls = $this->wrapup->linkedRecordUrls($completed, $user);
        } catch (\Throwable $e) {
            // The wrap-up is already saved; fall back to staying on the current page.
            report($e);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $successMessage,
                'whatsapp_status' => $whatsappStatus,
                'whatsapp_warning' => $whatsappWarning,
                'redirect_url' => $linkedUrls[0] ?? null,
                'linked_urls' => $linkedUrls,
            ]);
        }

        if ($whatsappWarning) {
            toastr()->warning($whatsappWarning);
        } else {
            toastr()->success($successMessage);
        }

        return $linkedUrls !== [] ? redirect()->to($linkedUrls[0]) : back();
    }

    public function saveConference(Request $request, SuperfoneCall $call): RedirectResponse|JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $ownsCall = (string) $call->employee_user_id === (string) $user->id
            || $call->employee_user_id === null
            || (function_exists('is_super_admin') && is_super_admin())
            || auth()->user()?->can('lead_update');
        if (! $ownsCall) {
            abort(403);
        }

        try {
            if (! $this->wrapup->isCustomerLeadCall($call)) {
                throw new \InvalidArgumentException('Conference can be marked on a call linked to a customer lead.');
            }
            $wrappedStatus = strtolower(trim((string) ($call->wrapup_call_status ?? '')));
            if ($wrappedStatus !== '' && $wrappedStatus !== CallWrapupService::CALL_STATUS_CONNECTED) {
                throw new \InvalidArgumentException('Conference can be marked on a connected customer call.');
            }
            $this->wrapup->saveCustomerConference($call, array_merge($request->all(), [
                'call_format' => ManualCallLogWrapupService::FORMAT_CONFERENCE,
            ]));
        } catch (\InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }
            toastr()->error($e->getMessage());

            return back()->withInput();
        }

        $message = 'Conference saved. This call can now be chosen for the provider.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }
        toastr()->success($message);

        return back();
    }

    public function revert(Request $request, SuperfoneCall $call): RedirectResponse|JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'revert_reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'revert_reason.required' => translate('Enter_call_revert_reason'),
            'revert_reason.min' => translate('Call_revert_reason_min_length'),
        ]);

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => $validator->errors()->first('revert_reason'),
                    'errors' => $validator->errors(),
                ], 422);
            }

            $label = ($call->customer_phone ?: ($call->cdr_uuid ?: ('#'.$call->id))).' · '.$call->formatIst('started_at');

            return back()
                ->withErrors($validator)
                ->withInput()
                ->with('revert_modal_action', route('admin.calls.wrap-up.revert', $call))
                ->with('revert_modal_label', $label)
                ->with('revert_modal_skip_reason', trim((string) ($call->wrapup_skip_reason ?: '')));
        }

        try {
            $reverted = $this->wrapup->revertNotRelevant($call, $user, (string) $request->input('revert_reason', ''));
        } catch (\InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }
            toastr()->error($e->getMessage());

            return back();
        } catch (\Throwable $e) {
            report($e);
            $msg = translate('Something_went_wrong');
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 500);
            }
            toastr()->error($msg);

            return back();
        }

        $message = translate('Call_reverted_to_pending');
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'call_id' => $reverted->id,
            ]);
        }

        toastr()->success($message);

        return back();
    }

    public function whatsappTemplates(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $result = $this->whatsapp->approvedTemplates($request->boolean('fresh'));

        return response()->json($result, $result['ok'] ? 200 : 502);
    }

    public function whatsappDraft(Request $request, SuperfoneCall $call): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $ownsCall = (string) $call->employee_user_id === (string) $user->id
            || $call->employee_user_id === null
            || (function_exists('is_super_admin') && is_super_admin());
        if (! $ownsCall) {
            abort(403);
        }

        $result = $this->whatsapp->draftFromRemarks(
            $call,
            (string) $request->input('remarks', ''),
            $request->filled('next_followup_at') ? (string) $request->input('next_followup_at') : null,
            $request->filled('next_followup_reason') ? (string) $request->input('next_followup_reason') : null,
            $request->boolean('for_template_summary'),
        );

        return response()->json([
            'ok' => true,
            'draft' => $result['draft'],
            'used_ai' => $result['used_ai'],
        ]);
    }

    public function whatsappRecipient(Request $request, SuperfoneCall $call): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $ownsCall = (string) $call->employee_user_id === (string) $user->id
            || $call->employee_user_id === null
            || (function_exists('is_super_admin') && is_super_admin());
        if (! $ownsCall) {
            abort(403);
        }

        try {
            $status = $this->whatsapp->recipientStatusForContext(
                $this->whatsapp->contextFor($call),
                (string) $request->query('phone', ''),
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json($status);
    }

    /**
     * @return array{
     *     id: int,
     *     name: string,
     *     type: string,
     *     type_label: string,
     *     temperature: ?string,
     *     temperature_key: ?string,
     *     status: ?string,
     *     fields: list<array{label: string, value: string}>,
     *     remarks: ?string,
     *     url: string
     * }
     */
    private function buildLeadDetails(Lead $lead): array
    {
        $type = (string) ($lead->lead_type ?: Lead::TYPE_UNKNOWN);
        $leadTypes = Lead::leadTypes();
        $typeLabel = translate(str_replace(' ', '_', $leadTypes[$type] ?? ucfirst($type)));

        $handledBy = translate('Unassigned');
        if ($lead->handled_by === Lead::HANDLED_BY_AI) {
            $handledBy = 'AI';
        } elseif (Lead::assigneeIsHuman($lead->handled_by)) {
            $assignee = User::query()->find($lead->handled_by, ['id', 'first_name', 'last_name', 'email']);
            if ($assignee) {
                $fullName = trim(($assignee->first_name ?? '').' '.($assignee->last_name ?? ''));
                $handledBy = $fullName !== '' ? $fullName : (string) ($assignee->email ?: $lead->handled_by);
            }
        }

        $typeHistory = LeadTypeHistory::currentFor((int) $lead->id, $type);
        $data = is_array($typeHistory?->data) ? $typeHistory->data : [];

        $openStatusMeta = app(LeadOpenStatusService::class)->buildLeadStatusMeta(collect([$lead]))[(int) $lead->id] ?? null;
        $openLabel = (string) ($openStatusMeta['label'] ?? 'Open');
        $pipelineStatus = null;
        $zoneArea = [];
        $serviceParts = [];
        $serviceDescription = null;
        $estimatedValue = null;

        if ($data !== []) {
            if (! empty($data['customer_lead_status_id'])) {
                $pipelineStatus = CustomerLeadStatus::query()->whereKey($data['customer_lead_status_id'])->value('name');
            } elseif (! empty($data['provider_lead_status_id'])) {
                $pipelineStatus = ProviderLeadStatus::query()->whereKey($data['provider_lead_status_id'])->value('name');
            } elseif (! empty($data['booking_status']) && is_string($data['booking_status'])) {
                $pipelineStatus = ucfirst(str_replace('_', ' ', trim($data['booking_status'])));
            }

            if (! empty($data['zone_id'])) {
                $zoneName = Zone::withoutGlobalScopes()->whereKey($data['zone_id'])->value('name');
                if ($zoneName) {
                    $zoneArea[] = $zoneName;
                }
            }
            if (! empty($data['area_id'])) {
                $areaName = CustomerLeadArea::query()->whereKey($data['area_id'])->value('name');
                if ($areaName) {
                    $zoneArea[] = $areaName;
                }
            }

            if (! empty($data['service_category'])) {
                $catName = Category::withoutGlobalScopes()->whereKey($data['service_category'])->value('name');
                if ($catName) {
                    $serviceParts[] = $catName;
                }
            }
            if (! empty($data['service_subcategory'])) {
                $subName = Category::withoutGlobalScopes()->whereKey($data['service_subcategory'])->value('name');
                if ($subName) {
                    $serviceParts[] = $subName;
                }
            }
            if (! empty($data['service_name'])) {
                $svcName = Service::withoutGlobalScopes()->whereKey($data['service_name'])->value('name');
                if ($svcName) {
                    $serviceParts[] = $svcName;
                }
            }

            if (! empty($data['service_description'])) {
                $serviceDescription = trim((string) $data['service_description']);
            }
            if (isset($data['estimated_service_value']) && is_numeric($data['estimated_service_value'])) {
                $estimatedValue = '₹'.number_format((float) $data['estimated_service_value'], 0);
            }
        }

        $statusLabel = $openLabel;
        if ($pipelineStatus && strcasecmp(trim((string) $pipelineStatus), $openLabel) !== 0) {
            $statusLabel = $openLabel.' · '.trim((string) $pipelineStatus);
        }

        $sourceParts = array_filter([
            $lead->source?->name,
            $lead->adSource?->name,
        ]);

        $fields = [];
        $push = static function (string $label, ?string $value, ?string $subvalue = null, bool $wide = false) use (&$fields): void {
            $value = trim((string) $value);
            $subvalue = $subvalue !== null ? trim($subvalue) : null;
            if ($value !== '') {
                $fields[] = [
                    'label' => $label,
                    'value' => $value,
                    'subvalue' => ($subvalue !== null && $subvalue !== '') ? $subvalue : null,
                    'wide' => $wide,
                ];
            }
        };

        $push(translate('Phone'), $lead->phone_number);
        $push(translate('Status'), $statusLabel);
        $push(translate('Handled_By'), $handledBy);
        $push(translate('Source'), implode(' · ', $sourceParts));
        $push(translate('Received'), $lead->date_time_of_lead_received?->format('d M Y, h:i A'));
        if ($serviceParts !== []) {
            $push(translate('Service'), implode(' › ', $serviceParts));
        }
        if ($zoneArea !== []) {
            $push(translate('Location'), implode(' · ', $zoneArea));
        }
        if ($estimatedValue !== null) {
            $push(translate('Est_Value'), $estimatedValue);
        }
        $nextFollowupMessage = null;
        if ($lead->next_followup_at) {
            $push(translate('Next_followup'), $lead->next_followup_at->format('d M Y, h:i A'));
            $msg = trim((string) $lead->next_followup_reason);
            if ($msg !== '') {
                $nextFollowupMessage = $msg;
            }
        }

        $remarksText = trim((string) ($lead->remarks ?: $serviceDescription ?: ''));

        return [
            'id' => (int) $lead->id,
            'name' => trim((string) ($lead->name ?: translate('Unknown'))),
            'type' => $type,
            'type_label' => $typeLabel,
            'temperature' => $lead->lead_temperature ? Lead::leadTemperatureShortLabel($lead->lead_temperature) : null,
            'temperature_key' => $lead->lead_temperature ? strtolower((string) $lead->lead_temperature) : null,
            'status' => $statusLabel,
            'is_open' => (bool) ($openStatusMeta['is_open'] ?? true),
            'fields' => $fields,
            'next_followup_message' => $nextFollowupMessage,
            'remarks' => $remarksText !== '' ? $remarksText : null,
            'url' => route('admin.lead.show', $lead->id),
        ];
    }

    /**
     * @return array{
     *     id: string,
     *     readable_id: string,
     *     status: string,
     *     fields: list<array{label: string, value: string, subvalue: ?string, wide: bool}>,
     *     url: string
     * }
     */
    private function buildBookingDetails(Booking $booking): array
    {
        $customer = $booking->customer;
        $customerName = trim((string) (($customer->first_name ?? '').' '.($customer->last_name ?? '')));
        $customerText = trim($customerName.($customer?->phone ? ' · '.$customer->phone : ''));
        $providerName = trim((string) ($booking->provider->company_name ?? $booking->provider->contact_person_name ?? ''));
        $service = trim(implode(' · ', array_filter([
            $booking->category?->name,
            $booking->subCategory?->name,
        ])));
        $when = $booking->service_schedule
            ? \Carbon\Carbon::parse($booking->service_schedule)->format('d M Y, h:i A')
            : null;
        $amount = $booking->total_booking_amount !== null && $booking->total_booking_amount !== ''
            ? '₹'.number_format((float) $booking->total_booking_amount, 0).' · '.($booking->is_paid ? translate('Paid') : translate('Unpaid'))
            : null;
        $statusText = ucfirst(str_replace('_', ' ', (string) $booking->booking_status));

        $fields = [];
        $push = static function (string $label, ?string $value, ?string $subvalue = null, bool $wide = false) use (&$fields): void {
            $value = trim((string) $value);
            if ($value !== '') {
                $fields[] = [
                    'label' => $label,
                    'value' => $value,
                    'subvalue' => $subvalue,
                    'wide' => $wide,
                ];
            }
        };

        $push(translate('Status'), $statusText);
        $push(translate('Customer'), $customerText);
        $push(translate('Provider'), $providerName);
        $push(translate('Service'), $service);
        $push(translate('Schedule'), $when);
        $push(translate('Amount'), $amount);

        return [
            'id' => (string) $booking->id,
            'readable_id' => (string) ($booking->readable_id ?: $booking->id),
            'status' => $statusText,
            'fields' => $fields,
            'url' => route('admin.booking.details', [$booking->id, 'web_page' => 'details']),
        ];
    }

    /**
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    private function buildPreviousCalls(SuperfoneCall $call): array
    {
        $digits = SuperfoneCallService::lastTenDigits((string) ($call->customer_phone_digits ?: $call->customer_phone));
        if (strlen($digits) < 8) {
            return ['total' => 0, 'items' => []];
        }

        $query = SuperfoneCall::query()
            ->with([
                'lead.source:id,name',
                'lead.adSource:id,name',
                'booking.customer:id,first_name,last_name,phone',
                'booking.provider:id,company_name,contact_person_name',
                'booking.category:id,name',
                'booking.subCategory:id,name',
                'employee:id,first_name,last_name',
                'followup:id,remarks',
            ])
            ->where('id', '!=', $call->id)
            ->where('customer_phone_digits', 'like', '%'.$digits)
            ->when($call->started_at, function ($q) use ($call) {
                $q->where(function ($inner) use ($call) {
                    $inner->where('started_at', '<=', $call->started_at)
                        ->orWhere('id', '<', $call->id);
                });
            })
            ->orderByDesc('started_at')
            ->orderByDesc('id');

        $total = (clone $query)->count();
        if ($total === 0) {
            return ['total' => 0, 'items' => []];
        }

        $items = $query->limit(3)->get()->map(function (SuperfoneCall $prev): array {
            $outcomeClass = match ($prev->outcome) {
                'answered' => 'is-answered',
                'missed', 'unanswered' => 'is-missed',
                default => 'is-other',
            };

            $staff = trim((string) ($prev->staff_name ?: ''));
            if ($staff === '' && $prev->employee) {
                $staff = trim(($prev->employee->first_name ?? '').' '.($prev->employee->last_name ?? ''));
            }

            $linked = null;
            if ($prev->lead) {
                $details = $this->buildLeadDetails($prev->lead);
                $phoneLabel = translate('Phone');
                $fields = array_values(array_filter(
                    $details['fields'],
                    static fn (array $f): bool => $f['label'] !== $phoneLabel
                ));
                $linked = [
                    'kind' => 'lead',
                    'kind_label' => translate('Lead'),
                    'title' => '#'.$details['id'].' '.$details['name'],
                    'url' => $details['url'],
                    'type' => $details['type'],
                    'type_label' => $details['type_label'],
                    'temperature' => $details['temperature'],
                    'temperature_key' => $details['temperature_key'],
                    'status' => $details['status'],
                    'fields' => $fields,
                    'next_followup_message' => $details['next_followup_message'] ?? null,
                    'remarks' => $details['remarks'] ?? null,
                ];
            } elseif ($prev->booking) {
                $details = $this->buildBookingDetails($prev->booking);
                $linked = [
                    'kind' => 'booking',
                    'kind_label' => translate('Booking'),
                    'title' => '#'.$details['readable_id'],
                    'url' => $details['url'],
                    'type_label' => null,
                    'temperature' => null,
                    'temperature_key' => null,
                    'status' => $details['status'],
                    'fields' => $details['fields'],
                ];
            }

            $remarks = '';
            if (filled($prev->wrapup_skip_reason)) {
                $remarks = translate('Not_relevant').': '.trim((string) $prev->wrapup_skip_reason);
            } else {
                $human = CallWrapupService::humanRemarksText(
                    $prev->wrapup_remarks ?: $prev->followup?->remarks,
                    is_string($prev->summary_text) ? $prev->summary_text : null
                );
                $remarks = $human !== '' ? $human : '';
            }
            if (mb_strlen($remarks) > 150) {
                $remarks = mb_substr($remarks, 0, 147).'…';
            }

            $whenLabel = $prev->direction === 'outbound'
                ? translate('Contacted_on')
                : translate('Received_on');

            return [
                'id' => (int) $prev->id,
                'direction' => $prev->directionLabel(),
                'outcome' => $prev->outcomeLabel(),
                'outcome_class' => $outcomeClass,
                'wrapup_call_status_label' => $prev->wrapupCallStatusShortLabel(),
                'wrapup_call_status_tone' => $prev->wrapupCallStatusTone(),
                'duration' => $prev->durationLabel(),
                'when_label' => $whenLabel,
                'when' => $prev->formatIst('started_at'),
                'staff' => $staff !== '' ? $staff : '—',
                'linked' => $linked,
                'remarks' => $remarks !== '' ? $remarks : null,
            ];
        })->values()->all();

        return ['total' => $total, 'items' => $items];
    }

    private function canManageWrapup(User $user, SuperfoneCall $call, bool $editingWrapup): bool
    {
        $ownsCall = (string) $call->employee_user_id === (string) $user->id
            || $call->employee_user_id === null
            || (function_exists('is_super_admin') && is_super_admin());

        if ($ownsCall) {
            return true;
        }

        return $editingWrapup && $user->can('lead_update');
    }
}
