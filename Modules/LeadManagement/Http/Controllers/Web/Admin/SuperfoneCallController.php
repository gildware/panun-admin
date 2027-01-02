<?php

namespace Modules\LeadManagement\Http\Controllers\Web\Admin;

use App\Support\AdminMenuCounts;
use App\Support\SeekableRecordingResponse;
use App\Support\StoragePathPrefix;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Modules\BookingModule\Entities\Booking;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Entities\SuperfoneCallChangeLog;
use Modules\LeadManagement\Entities\SuperfoneCallContact;
use Modules\LeadManagement\Services\CallLinkGuardService;
use Modules\LeadManagement\Services\CallWrapupService;
use Modules\LeadManagement\Services\LeadOpenStatusService;
use Modules\LeadManagement\Services\SuperfoneCallChangeLogService;
use Modules\LeadManagement\Services\SuperfoneCallExcelExport;
use Modules\LeadManagement\Services\SuperfoneCallReport;
use Modules\LeadManagement\Services\SuperfoneCallService;
use Modules\LeadManagement\Services\SuperfoneLeadCharts;
use Modules\UserManagement\Entities\User;
use Rap2hpoutre\FastExcel\FastExcel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SuperfoneCallController extends Controller
{
    public function __construct(
        private readonly SuperfoneCallService $calls,
        private readonly CallLinkGuardService $linkGuard,
        private readonly SuperfoneCallChangeLogService $changeLogs,
    ) {
    }

    public function index(Request $request, SuperfoneCallExcelExport $export): View|JsonResponse
    {
        [$sort, $direction] = $export->resolveSort($request);
        $showingDeleted = $export->showingDeleted($request);
        $query = $export->query($request);

        $rowsOnly = $request->boolean('rows');
        $page = $rowsOnly ? max(1, (int) $request->query('page', 1)) : 1;
        $calls = $query->paginate(20, ['*'], 'page', $page)->withQueryString();
        if (\Illuminate\Support\Facades\Schema::hasTable('superfone_call_panel_audits')) {
            $calls->getCollection()->load('panelAudit');
        }
        $awaitingCallbackIds = [];
        $contactMarks = [];
        $bookingChoices = [];
        $reopenLeadByCall = [];

        if (! $showingDeleted) {
            $awaitingCallbackIds = SuperfoneCall::query()
                ->awaitingCallback()
                ->whereIn('superfone_calls.id', $calls->getCollection()->pluck('id'))
                ->pluck('superfone_calls.id')
                ->flip()
                ->all();
            $contactMarks = SuperfoneCallContact::marksForCalls($calls->getCollection());

            foreach ($calls as $call) {
                if ($call->booking_id || $call->needsLeadLink()) {
                    continue;
                }
                $open = $this->calls->openBookings($call);
                if ($open->count() > 1) {
                    $bookingChoices[$call->id] = $open;
                }
            }

            $openStatus = app(LeadOpenStatusService::class);
            foreach ($calls as $call) {
                $digits = (string) ($call->customer_phone_digits ?: '');
                if (strlen($digits) < 8) {
                    continue;
                }
                $reopenCandidates = $openStatus->leadsForPhoneDigits($digits);
                if (filled($call->provider_id)) {
                    $reopenCandidates = $reopenCandidates
                        ->reject(fn (Lead $lead) => in_array($lead->lead_type, [Lead::TYPE_PROVIDER, Lead::TYPE_FUTURE_PROVIDER], true))
                        ->values();
                }
                $reopen = $openStatus->firstReopenableNonResponsiveLead($reopenCandidates);
                if ($reopen) {
                    $reopenLeadByCall[$call->id] = $reopen;
                }
            }
        }

        $agents = $rowsOnly ? collect() : $export->agents();

        $rowData = [
            'calls' => $calls,
            'awaitingCallbackIds' => $awaitingCallbackIds,
            'contactMarks' => $contactMarks,
            'bookingChoices' => $bookingChoices,
            'reopenLeadByCall' => $reopenLeadByCall,
            'rowsOnly' => $rowsOnly,
            'showingDeleted' => $showingDeleted,
        ];

        if ($rowsOnly) {
            return response()->json([
                'html' => view('leadmanagement::admin.calls._rows', $rowData)->render(),
                'has_more' => $calls->hasMorePages(),
                'next_page' => $calls->currentPage() + 1,
            ]);
        }

        return view('leadmanagement::admin.calls.index', $rowData + [
            'agents' => $agents,
            'sort' => $sort,
            'dir' => $direction,
        ]);
    }

    public function export(Request $request, SuperfoneCallExcelExport $export): Renderable
    {
        $step = (int) $request->input('step', 1);
        if (! in_array($step, [1, 2, 3], true)) {
            $step = 1;
        }

        $keys = $export->resolveKeys($request);
        if ($step === 3 && $keys === []) {
            $step = 2;
            toastr()->error(translate('Select_at_least_one_column'));
        }

        $sharedQuery = $export->sharedQuery($request);
        [$sort, $direction] = $export->resolveSort($request);
        $columns = $export->flatColumns();
        $total = 0;
        $previewRows = [];
        if ($step === 3) {
            $query = $export->query($request);
            $total = (clone $query)->count();
            $previewCalls = (clone $query)->limit(SuperfoneCallExcelExport::PREVIEW_LIMIT)->get();
            $previewRows = $export->valueRows($previewCalls, $keys);
        }

        return view('leadmanagement::admin.calls.export', [
            'step' => $step,
            'groups' => $export->groups(),
            'columns' => $columns,
            'selectedKeys' => $keys,
            'previewRows' => $previewRows,
            'total' => $total,
            'sharedQuery' => $sharedQuery,
            'agents' => $export->agents(),
            'outcomeOptions' => $export->outcomeOptions(),
            'sortOptions' => $export->sortOptions(),
            'sort' => $sort,
            'dir' => $direction,
            'q' => trim((string) $request->input('q', '')),
            'outcome' => (string) $request->input('outcome', ''),
            'agent' => (string) $request->input('agent', ''),
            'matched' => (string) $request->input('matched', ''),
            'callDirection' => (string) $request->input('direction', ''),
            'from' => (string) $request->input('from', ''),
            'to' => (string) $request->input('to', ''),
            'backUrl' => route('admin.calls.index', $sharedQuery),
        ]);
    }

    public function exportDownload(Request $request, SuperfoneCallExcelExport $export): StreamedResponse|RedirectResponse
    {
        $keys = $export->resolveKeys($request);
        if ($keys === []) {
            toastr()->error(translate('Select_at_least_one_column'));

            return back();
        }

        $calls = $export->query($request)->get();
        if ($calls->isEmpty()) {
            toastr()->error(translate('No_results_found'));

            return back();
        }

        $rows = $export->labeledRows($calls, $keys);
        $fileName = 'calls-'.now('Asia/Kolkata')->format('Y-m-d-His').'.xlsx';

        return (new FastExcel(collect($rows)))->download($fileName);
    }

    public function report(Request $request, SuperfoneCallReport $report, SuperfoneLeadCharts $leadCharts)
    {
        try {
            $data = $report->build($request);
            try {
                $data['leadCharts'] = $leadCharts->build($request);
            } catch (\Throwable $e) {
                report($e);
                $data['leadCharts'] = [
                    'filters' => ['period' => 'overall', 'category' => null, 'service' => null, 'zone' => null],
                    'options' => ['categories' => [], 'services' => [], 'zones' => []],
                    'total' => 0,
                    'types' => ['summary' => []],
                    'customer' => ['total' => 0, 'summary' => []],
                    'provider' => ['total' => 0, 'summary' => []],
                    'bookings' => ['total' => 0, 'lead_count' => 0, 'summary' => []],
                    'breakdown' => [
                        'category' => ['categories' => [], 'series' => []],
                        'service' => ['categories' => [], 'series' => []],
                        'zone' => ['categories' => [], 'series' => []],
                    ],
                ];
            }

            return response(view('leadmanagement::admin.calls.report', $data)->render());
        } catch (\Throwable $e) {
            report($e);

            return response($e::class.': '.$e->getMessage(), 500);
        }
    }

    public function searchLeads(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        $idTerm = ltrim($term, '#');
        $isId = $idTerm !== '' && ctype_digit($idTerm);
        if (mb_strlen($term) < 2 && ! $isId) {
            return response()->json(['leads' => []]);
        }

        $includeClosed = ! $request->has('include_closed') || $request->boolean('include_closed');
        $call = $this->resolveCallForSearch($request);
        $callerCtx = $call ? $this->linkGuard->resolveCallerContext($call) : null;

        $digits = SuperfoneCallService::lastTenDigits($term);
        $query = Lead::query()
            ->with('source:id,name')
            ->where('lead_type', '!=', Lead::TYPE_INVALID)
            ->where(function ($query) use ($term, $digits) {
                $query->where('name', 'like', '%'.$term.'%')
                    ->orWhere('phone_number', 'like', '%'.$term.'%');
                $idTerm = ltrim($term, '#');
                if ($idTerm !== '' && ctype_digit($idTerm)) {
                    $query->orWhere('id', (int) $idTerm);
                }
                if ($digits !== '') {
                    $query->orWhere('phone_number', 'like', '%'.$digits);
                }
            })
            ->orderByDesc('updated_at')
            ->limit(15);

        if (! $includeClosed) {
            app(LeadOpenStatusService::class)->restrictQueryToOpenLeads($query);
        }

        $leads = $query->get([
            'id',
            'name',
            'phone_number',
            'lead_type',
            'lead_temperature',
            'source_id',
            'non_responsive_at',
            'date_time_of_lead_received',
            'next_followup_at',
            'remarks',
        ]);

        if ($call && (($callerCtx['caller_kind'] ?? '') === CallLinkGuardService::CALLER_PROVIDER || filled($call->provider_id))) {
            $leads = $leads
                ->reject(fn (Lead $lead) => in_array($lead->lead_type, [Lead::TYPE_PROVIDER, Lead::TYPE_FUTURE_PROVIDER], true))
                ->values();
        }

        $options = $leads->map(function (Lead $lead) use ($call, $callerCtx) {
            $guard = $call ? $this->linkGuard->evaluateLead($call, $lead, $callerCtx) : null;

            return $this->leadLinkOption($lead, $guard);
        })->values();

        if ($call) {
            $options = $this->sortOptionsByGuard($options);
        }

        return response()->json([
            'leads' => $options->values(),
        ]);
    }

    public function searchBookings(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        $idTerm = ltrim($term, '#');
        $isId = $idTerm !== '' && ctype_digit($idTerm);
        if (mb_strlen($term) < 2 && ! $isId) {
            return response()->json(['bookings' => []]);
        }

        $includeClosed = ! $request->has('include_closed') || $request->boolean('include_closed');
        $call = $this->resolveCallForSearch($request);
        $callerCtx = $call ? $this->linkGuard->resolveCallerContext($call) : null;

        $query = Booking::query()
            ->with([
                'customer:id,first_name,last_name,phone',
                'provider:id,company_name,contact_person_name',
                'category:id,name',
                'subCategory:id,name',
                'service_address:id,contact_person_number',
                'lead:id,phone_number',
            ])
            ->where(function ($query) use ($term, $idTerm, $isId) {
                $query->where('readable_id', 'like', '%'.$term.'%')
                    ->orWhere('id', 'like', '%'.$term.'%')
                    ->orWhereHas('customer', function ($customer) use ($term) {
                        $customer->where('first_name', 'like', '%'.$term.'%')
                            ->orWhere('last_name', 'like', '%'.$term.'%')
                            ->orWhere('phone', 'like', '%'.$term.'%');
                    })
                    ->orWhereHas('provider', function ($provider) use ($term) {
                        $provider->where('company_name', 'like', '%'.$term.'%')
                            ->orWhere('contact_person_name', 'like', '%'.$term.'%');
                    });
                if ($isId) {
                    $query->orWhere('id', (int) $idTerm);
                }
            })
            ->orderByDesc('created_at')
            ->limit(15);

        if (! $includeClosed) {
            $query->whereNotIn('booking_status', Booking::CLOSED_STATUSES_FOR_INBOUND_LEAD_MATCH);
        }

        $bookings = $query->get([
            'id',
            'readable_id',
            'booking_status',
            'customer_id',
            'provider_id',
            'service_address_id',
            'lead_id',
            'category_id',
            'sub_category_id',
            'service_schedule',
            'total_booking_amount',
            'is_paid',
            'created_at',
        ]);

        $options = $bookings->map(function (Booking $booking) use ($call, $callerCtx) {
            $guard = $call ? $this->linkGuard->evaluateBooking($call, $booking, $callerCtx) : null;

            return $this->bookingLinkOption($booking, $guard);
        })->values();

        if ($call) {
            $options = $this->sortOptionsByGuard($options);
        }

        return response()->json([
            'bookings' => $options->values(),
        ]);
    }

    public function linkOptions(SuperfoneCall $call): JsonResponse
    {
        $call->loadMissing(['provider:id,company_name,contact_person_name', 'customer:id,first_name,last_name,phone', 'lead:id,name,lead_type']);
        $existing = $this->calls->existingLinks($call, includeClosed: true);
        $callerCtx = $this->linkGuard->resolveCallerContext($call);

        if ($call->provider) {
            $party = 'provider';
            $partyName = trim((string) ($call->provider->company_name ?: $call->provider->contact_person_name)) ?: translate('Provider');
        } elseif ($call->customer) {
            $party = 'customer';
            $partyName = trim((string) ($call->customer->first_name.' '.$call->customer->last_name)) ?: translate('Customer');
        } elseif ($call->lead) {
            $party = 'lead';
            $partyName = $call->lead->name ?: translate('Lead');
        } else {
            $party = 'none';
            $partyName = '';
        }

        $leadOptions = $this->sortOptionsByGuard(
            $existing['leads']->map(fn (Lead $lead) => $this->leadLinkOption(
                $lead,
                $this->linkGuard->evaluateLead($call, $lead, $callerCtx)
            ))
        );
        $bookingOptions = $this->sortOptionsByGuard(
            $existing['bookings']->map(fn (Booking $booking) => $this->bookingLinkOption(
                $booking,
                $this->linkGuard->evaluateBooking($call, $booking, $callerCtx)
            ))
        );

        return response()->json([
            'party' => $party,
            'party_name' => $partyName,
            'caller_kind' => $callerCtx['caller_kind'] ?? CallLinkGuardService::CALLER_UNKNOWN,
            'caller_label' => $callerCtx['caller_label'] ?? '',
            'phone' => $call->customer_phone,
            'leads' => $leadOptions->values(),
            'bookings' => $bookingOptions->values(),
        ]);
    }

    private function resolveCallForSearch(Request $request): ?SuperfoneCall
    {
        $callId = (int) $request->query('call_id', 0);
        if ($callId < 1) {
            return null;
        }

        return SuperfoneCall::query()
            ->with(['provider:id,company_name,contact_person_name'])
            ->find($callId);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $options
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function sortOptionsByGuard(\Illuminate\Support\Collection $options): \Illuminate\Support\Collection
    {
        return $options->sortBy(static function (array $item): int {
            $guard = is_array($item['guard'] ?? null) ? $item['guard'] : null;
            if (! $guard) {
                return 2;
            }

            return match ($guard['status'] ?? '') {
                CallLinkGuardService::STATUS_DIRECT => 0,
                CallLinkGuardService::STATUS_CONFIRM => empty($guard['warnings']) ? 1 : 2,
                CallLinkGuardService::STATUS_BLOCKED => 3,
                default => 2,
            };
        })->values();
    }

    /**
     * @return array{label: string, value: string}|null
     */
    private function linkDetail(string $label, ?string $value): ?array
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return ['label' => $label, 'value' => $value];
    }

    /**
     * @param  array<string, mixed>|null  $guard
     * @return array<string, mixed>
     */
    private function leadLinkOption(Lead $lead, ?array $guard = null): array
    {
        $type = (string) ($lead->lead_type ?: Lead::TYPE_UNKNOWN);
        $typeLabel = Lead::leadTypes()[$type] ?? ucfirst($type);
        $typeLabel = translate(str_replace(' ', '_', $typeLabel));
        $remarks = trim((string) $lead->remarks);
        if (mb_strlen($remarks) > 140) {
            $remarks = mb_substr($remarks, 0, 137).'…';
        }

        $temperature = $lead->lead_temperature ? Lead::leadTemperatureShortLabel($lead->lead_temperature) : null;

        $details = array_values(array_filter([
            $this->linkDetail(translate('Type'), $typeLabel),
            $this->linkDetail(translate('Phone'), $lead->phone_number),
            $this->linkDetail(translate('Temperature'), $temperature),
            $this->linkDetail(translate('Source'), $lead->source?->name),
            $this->linkDetail(translate('Received'), $lead->date_time_of_lead_received?->format('d M Y, h:i A')),
            $this->linkDetail(translate('Next_followup'), $lead->next_followup_at?->format('d M Y, h:i A')),
            $this->linkDetail(translate('Remarks'), $remarks !== '' ? $remarks : null),
        ]));

        return [
            'id' => $lead->id,
            'name' => $lead->name ?: 'Unknown',
            'phone_number' => $lead->phone_number,
            'lead_type' => $type,
            'lead_type_label' => $typeLabel,
            'temperature' => $temperature,
            'title' => '#'.$lead->id.' '.($lead->name ?: translate('Unknown')),
            'details' => $details,
            'guard' => $guard,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $guard
     * @return array<string, mixed>
     */
    private function bookingLinkOption(Booking $booking, ?array $guard = null): array
    {
        $customer = $booking->customer;
        $customerName = trim((string) (($customer->first_name ?? '').' '.($customer->last_name ?? '')));
        $providerName = trim((string) ($booking->provider->company_name ?? $booking->provider->contact_person_name ?? ''));
        $service = trim(implode(' · ', array_filter([
            $booking->category?->name,
            $booking->subCategory?->name,
        ])));
        $when = $booking->service_schedule ?: null;
        $whenLabel = $when ? \Carbon\Carbon::parse($when)->format('d M Y, h:i A') : '';
        $amount = $booking->total_booking_amount;
        $status = ucfirst(str_replace('_', ' ', (string) $booking->booking_status));

        $details = array_values(array_filter([
            $this->linkDetail(translate('Status'), $status),
            $this->linkDetail(translate('Customer'), trim($customerName.($customer?->phone ? ' · '.$customer->phone : ''))),
            $this->linkDetail(translate('Provider'), $providerName),
            $this->linkDetail(translate('Schedule'), $whenLabel),
            $this->linkDetail(translate('Service'), $service),
            $this->linkDetail(translate('Amount'), $amount !== null && $amount !== '' ? number_format((float) $amount, 0) : null),
            $this->linkDetail(translate('Payment'), $booking->is_paid ? translate('Paid') : translate('Unpaid')),
        ]));

        return [
            'id' => $booking->id,
            'readable_id' => $booking->readable_id ?: $booking->id,
            'status' => $status,
            'title' => (string) ($booking->readable_id ?: $booking->id),
            'details' => $details,
            'guard' => $guard,
        ];
    }

    public function linkLead(Request $request, SuperfoneCall $call): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'lead_id' => 'required|integer|exists:leads,id',
            'confirmed' => 'nullable|boolean',
            'link_reason' => 'nullable|string|in:'.implode(',', CallLinkGuardService::ALL_REASONS),
            'save_alternate_phone' => 'nullable|boolean',
        ]);

        $call->loadMissing(['lead', 'booking']);
        $previousLink = $this->changeLogs->linkLabel($call->lead, $call->booking);
        $lead = Lead::query()->findOrFail($validated['lead_id']);

        try {
            $linked = $this->calls->linkToLead($call, $lead, [
                'confirmed' => $request->boolean('confirmed'),
                'link_reason' => $validated['link_reason'] ?? null,
                'save_alternate_phone' => $request->boolean('save_alternate_phone'),
                'actor_user_id' => Auth::id() ? (string) Auth::id() : null,
            ]);
        } catch (\InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }
            toastr()->error($e->getMessage());

            return back();
        }

        $linked->loadMissing(['lead', 'booking']);
        $newLink = $this->changeLogs->linkLabel($linked->lead, $linked->booking);
        $this->changeLogs->record(
            (int) $call->id,
            SuperfoneCallChangeLog::ACTION_LINKED_LEAD,
            $newLink ? translate('Linked_to').' '.$newLink : translate('Call_linked_to_lead'),
            [
                'from' => $previousLink,
                'to' => $newLink,
                'link_reason' => $validated['link_reason'] ?? null,
            ]
        );

        $message = translate('Call_linked_to_lead');

        return $this->afterSuccessfulLink($request, $call->fresh() ?? $call, $message);
    }

    public function linkBooking(Request $request, SuperfoneCall $call): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'booking_id' => 'required|uuid|exists:bookings,id',
            'confirmed' => 'nullable|boolean',
            'link_reason' => 'nullable|string|in:'.implode(',', CallLinkGuardService::ALL_REASONS),
            'save_alternate_phone' => 'nullable|boolean',
        ]);

        $call->loadMissing(['lead', 'booking']);
        $previousLink = $this->changeLogs->linkLabel($call->lead, $call->booking);

        try {
            $linked = $this->calls->linkToBooking($call, $validated['booking_id'], [
                'confirmed' => $request->boolean('confirmed'),
                'link_reason' => $validated['link_reason'] ?? null,
                'save_alternate_phone' => $request->boolean('save_alternate_phone'),
                'actor_user_id' => Auth::id() ? (string) Auth::id() : null,
            ]);
        } catch (\InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }
            toastr()->error($e->getMessage());

            return back();
        }

        $linked->loadMissing(['lead', 'booking']);
        $newLink = $this->changeLogs->linkLabel($linked->lead, $linked->booking);
        $this->changeLogs->record(
            (int) $call->id,
            SuperfoneCallChangeLog::ACTION_LINKED_BOOKING,
            $newLink ? translate('Linked_to').' '.$newLink : translate('Call_linked_to_booking'),
            [
                'from' => $previousLink,
                'to' => $newLink,
                'link_reason' => $validated['link_reason'] ?? null,
            ]
        );

        $message = translate('Call_linked_to_booking');

        return $this->afterSuccessfulLink($request, $call->fresh() ?? $call, $message);
    }

    public function unmatch(Request $request, SuperfoneCall $call): RedirectResponse|JsonResponse
    {
        $call->loadMissing(['lead', 'booking']);
        $previousLink = $this->changeLogs->linkLabel($call->lead, $call->booking);
        $wasWrapped = $call->wrapup_completed_at !== null && blank($call->wrapup_skip_reason);
        $this->calls->unmatch($call);
        if ($wasWrapped) {
            $call->refresh();
            $call->wrapup_completed_at = null;
            $call->wrapup_completed_by = null;
            $call->save();
        }
        $this->changeLogs->record(
            (int) $call->id,
            SuperfoneCallChangeLog::ACTION_UNMATCHED,
            $previousLink ? translate('Call_unlinked').' ('.$previousLink.')' : translate('Call_unlinked'),
            [
                'from' => $previousLink,
                'wrapup_reset' => $wasWrapped ? true : null,
            ]
        );
        $message = translate('Call_unlinked');
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        toastr()->success(translate('Call_unmatched'));

        return back();
    }

    /**
     * Staff override: force a new Unknown lead for this call.
     */
    public function createLead(Request $request, SuperfoneCall $call): RedirectResponse|JsonResponse
    {
        $digits = (string) ($call->customer_phone_digits ?: '');
        if (strlen($digits) < 8) {
            $msg = translate('Phone_number_is_required');
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 422);
            }
            toastr()->error($msg);

            return back();
        }

        $call->loadMissing(['lead', 'booking']);
        $previousLink = $this->changeLogs->linkLabel($call->lead, $call->booking);

        try {
            $fresh = $this->calls->createLeadFromCall($call);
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

        $fresh->loadMissing(['lead', 'booking']);
        $newLink = $this->changeLogs->linkLabel($fresh->lead, $fresh->booking);
        $this->changeLogs->record(
            (int) $call->id,
            SuperfoneCallChangeLog::ACTION_CREATED_LEAD,
            $newLink ? translate('New_lead_created_from_call').' · '.$newLink : translate('New_lead_created_from_call'),
            [
                'from' => $previousLink,
                'to' => $newLink,
            ]
        );

        $message = translate('New_lead_created_from_call');

        return $this->afterSuccessfulLink(
            $request,
            $fresh,
            $message,
            ['lead_id' => $fresh->lead_id],
            $fresh->lead_id ? redirect()->route('admin.lead.show', $fresh->lead_id) : back()
        );
    }

    /**
     * Staff override: reopen a non-responsive lead and attach this call.
     */
    public function reopenAndLink(Request $request, SuperfoneCall $call): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'lead_id' => 'required|integer|exists:leads,id',
        ]);

        $lead = Lead::query()->findOrFail($validated['lead_id']);
        if (! $lead->isNonResponsive()) {
            $msg = translate('This_lead_is_not_closed_as_non_responsive');
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 422);
            }
            toastr()->error($msg);

            return back();
        }

        $call->loadMissing(['lead', 'booking']);
        $previousLink = $this->changeLogs->linkLabel($call->lead, $call->booking);

        try {
            $linked = $this->calls->linkToLead($call, $lead, [
                'confirmed' => true,
                'link_reason' => CallLinkGuardService::REASON_CLOSED_RECORD,
                'actor_user_id' => Auth::id() ? (string) Auth::id() : null,
            ]);
        } catch (\InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }
            toastr()->error($e->getMessage());

            return back();
        }

        $linked->loadMissing(['lead', 'booking']);
        $newLink = $this->changeLogs->linkLabel($linked->lead, $linked->booking);
        $this->changeLogs->record(
            (int) $call->id,
            SuperfoneCallChangeLog::ACTION_REOPENED_LEAD,
            $newLink ? translate('Lead_reopened_and_call_linked').' · '.$newLink : translate('Lead_reopened_and_call_linked'),
            [
                'from' => $previousLink,
                'to' => $newLink,
            ]
        );

        $message = translate('Lead_reopened_and_call_linked');

        return $this->afterSuccessfulLink(
            $request,
            $call->fresh() ?? $call,
            $message,
            [],
            redirect()->route('admin.lead.show', $lead->id)
        );
    }

    public function destroy(SuperfoneCall $call): RedirectResponse
    {
        abort_unless(is_super_admin(), 403);

        $this->calls->delete($call, Auth::id() !== null ? (string) Auth::id() : null);

        toastr()->success(translate('Call_moved_to_deleted_calls'));

        return redirect()->route('admin.calls.index', ['status' => 'deleted']);
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        abort_unless(is_super_admin(), 403);

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:2'],
            'ids.*' => ['integer', 'distinct', 'min:1'],
        ]);

        $deleted = $this->calls->deleteMany(
            $validated['ids'],
            Auth::id() !== null ? (string) Auth::id() : null
        );

        if ($deleted === 0) {
            toastr()->error(translate('No_calls_selected'));

            return back();
        }

        toastr()->success(translate('Calls_moved_to_deleted_calls'));

        return redirect()->route('admin.calls.index', ['status' => 'deleted']);
    }

    public function markContacted(Request $request, SuperfoneCall $call): RedirectResponse
    {
        $stillOpen = SuperfoneCall::query()->awaitingCallback()->whereKey($call->id)->exists();
        if (! $stillOpen) {
            toastr()->error(translate('This_call_no_longer_needs_a_callback'));

            return back();
        }

        $channel = (string) $request->input('channel', '');
        $phoneResult = (string) $request->input('phone_result', 'picked');
        $validator = Validator::make($request->all(), [
            'channel' => ['required', 'in:phone,chat'],
            'phone_result' => ['nullable', 'in:picked,not_picked'],
            'remarks' => ['required', 'string', 'max:2000'],
            'recording' => [
                $channel === 'phone' && $phoneResult !== 'not_picked' ? 'required' : 'nullable',
                'file',
                'mimes:mp3,wav,m4a,aac,ogg,webm,mp4',
                'max:40960',
            ],
            'screenshot' => [
                $channel === 'chat' ? 'required' : 'nullable',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:8192',
            ],
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors($validator)
                ->withInput()
                ->with('contact_modal_action', route('admin.calls.contact', $call))
                ->with('contact_modal_phone', $call->customer_phone);
        }

        $validated = $validator->validated();
        $channel = $validated['channel'] === 'phone' && ($validated['phone_result'] ?? 'picked') === 'not_picked'
            ? 'not_picked'
            : $validated['channel'];
        $file = $channel === 'chat' ? $request->file('screenshot') : $request->file('recording');
        $attachment = $file instanceof UploadedFile ? $this->storeContactAttachment($file) : [];

        $contact = SuperfoneCallContact::query()->create([
            'superfone_call_id' => $call->id,
            'customer_phone_digits' => $call->customer_phone_digits !== '' ? $call->customer_phone_digits : null,
            'channel' => $channel,
            'remarks' => trim($validated['remarks']),
            'employee_user_id' => $request->user()?->id,
            'contacted_at' => now('Asia/Kolkata')->format('Y-m-d H:i:s'),
            ...$attachment,
        ]);

        $this->changeLogs->record(
            (int) $call->id,
            SuperfoneCallChangeLog::ACTION_CONTACTED,
            $contact->channelLabel(),
            [
                'contact_id' => $contact->id,
                'channel' => $channel,
                'remarks' => $contact->remarks,
                'attachment' => $contact->attachment_original_name,
            ],
            $request->user()?->id !== null ? (string) $request->user()->id : null
        );
        AdminMenuCounts::forget();

        if ($channel === 'not_picked') {
            toastr()->warning(translate('Call_logged_as_not_picked_callback_still_needed'));
        } else {
            toastr()->success(translate('Marked_as_contacted'));
        }

        return back();
    }

    /**
     * @return array{attachment_disk: string, attachment_path: string, attachment_mime: string, attachment_original_name: string}
     */
    private function storeContactAttachment(UploadedFile $file): array
    {
        $disk = getDisk();
        $dir = StoragePathPrefix::apply('superfone-call-contacts/');
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        $name = now()->format('YmdHis').'-'.uniqid().'.'.$extension;
        Storage::disk($disk)->putFileAs($dir, $file, $name);

        return [
            'attachment_disk' => $disk,
            'attachment_path' => $name,
            'attachment_mime' => (string) ($file->getMimeType() ?: 'application/octet-stream'),
            'attachment_original_name' => $file->getClientOriginalName() ?: $name,
        ];
    }

    public function show(int $call): View
    {
        $model = SuperfoneCall::withTrashed()->findOrFail($call);
        $model->load(['lead', 'followup', 'employee', 'provider', 'booking', 'customer', 'deletedByUser', 'wrapupCompletedByUser', 'wrapupRevertedByUser']);
        if (\Illuminate\Support\Facades\Schema::hasTable('superfone_call_panel_audits')) {
            $model->load('panelAudit');
        }
        try {
            app(\Modules\AdminModule\Services\StaffActivityTracker::class)->logCallView(
                auth()->user(),
                $model->id,
                $model->customer_phone_digits ?: $model->customer_phone,
                $model->lead_id ? (int) $model->lead_id : null
            );
        } catch (\Throwable) {
        }
        $bookingChoices = collect();
        if (! $model->trashed() && ! $model->booking_id && ! $model->needsLeadLink()) {
            $open = $this->calls->openBookings($model);
            if ($open->count() > 1) {
                $bookingChoices = $open;
            }
        }

        $reopenLead = null;
        $digits = (string) ($model->customer_phone_digits ?: '');
        if (! $model->trashed() && strlen($digits) >= 8) {
            $openStatus = app(LeadOpenStatusService::class);
            $reopenCandidates = $openStatus->leadsForPhoneDigits($digits);
            if (filled($model->provider_id)) {
                $reopenCandidates = $reopenCandidates
                    ->reject(fn (Lead $lead) => in_array($lead->lead_type, [Lead::TYPE_PROVIDER, Lead::TYPE_FUTURE_PROVIDER], true))
                    ->values();
            }
            $reopenLead = $openStatus->firstReopenableNonResponsiveLead($reopenCandidates);
        }

        $contactMarks = SuperfoneCallContact::allForCall($model);
        $callHistory = $this->changeLogs->historyForCall($model);

        return view('leadmanagement::admin.calls.show', [
            'call' => $model,
            'bookingChoices' => $bookingChoices,
            'reopenLead' => $reopenLead,
            'contactMarks' => $contactMarks,
            'callHistory' => $callHistory,
        ]);
    }

    public function contactAttachment(SuperfoneCallContact $contact): BinaryFileResponse
    {
        abort_unless($contact->hasAttachment(), 404);

        $path = $contact->attachmentStoragePath();
        abort_unless($path, 404);

        return SeekableRecordingResponse::fromDisk(
            $contact->attachmentDisk(),
            $path,
            $contact->attachment_mime ?: 'application/octet-stream',
            $contact->attachment_original_name ?: basename($path)
        );
    }

    public function recording(int $call): BinaryFileResponse
    {
        $model = SuperfoneCall::withTrashed()->findOrFail($call);
        abort_unless($model->hasRecording(), 404);

        $path = $model->recordingStoragePath();
        abort_unless($path, 404);

        return SeekableRecordingResponse::fromDisk(
            $model->recordingDisk(),
            $path,
            $model->recording_mime ?: 'audio/mpeg',
            $model->recording_original_name ?: basename($path)
        );
    }

    public function downloadRecording(int $call): RedirectResponse
    {
        $model = SuperfoneCall::withTrashed()->findOrFail($call);
        abort_if($model->trashed(), 404);

        $this->calls->downloadRecording($model);
        $model->refresh();

        if ($model->hasRecording()) {
            toastr()->success(translate('Recording_saved'));
        } else {
            toastr()->error($model->recording_error ?: translate('Recording_download_failed'));
        }

        return redirect()->route('admin.calls.show', $model);
    }

    /**
     * @param  array<string, mixed>  $jsonExtra
     */
    private function afterSuccessfulLink(
        Request $request,
        SuperfoneCall $call,
        string $message,
        array $jsonExtra = [],
        ?RedirectResponse $fallback = null,
    ): RedirectResponse|JsonResponse {
        $user = Auth::user();
        $wrapup = app(CallWrapupService::class);
        if ($user instanceof User) {
            $call = $wrapup->claimLinkerForPendingWrapup($call, $user);
        }

        $wrapupPending = $this->wrapupRedirect($call) !== null;

        if ($request->expectsJson()) {
            $payload = array_merge(['ok' => true, 'message' => $message], $jsonExtra);
            if ($wrapupPending) {
                $payload['wrapup_pending'] = true;
                $payload['call_id'] = (int) $call->id;
                $payload['modal_url'] = route('admin.calls.wrap-up.modal', $call);
            }

            return response()->json($payload);
        }

        toastr()->success($message);

        if ($wrapupPending) {
            return back();
        }

        return $fallback ?? back();
    }

    private function wrapupRedirect(SuperfoneCall $call): ?RedirectResponse
    {
        $user = Auth::user();
        if (! $user) {
            return null;
        }

        $wrapup = app(CallWrapupService::class);
        if (! $wrapup->tablesReady()) {
            return null;
        }

        $call = $wrapup->refreshCompletion($call);
        if ($call->wrapup_completed_at || ! $call->wrapup_required_at) {
            return null;
        }

        if ((string) $call->employee_user_id !== (string) $user->id && ! is_super_admin()) {
            return null;
        }

        return back();
    }
}
