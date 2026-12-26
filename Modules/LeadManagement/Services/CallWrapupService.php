<?php

namespace Modules\LeadManagement\Services;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Services\StaffPresenceService;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingFollowup;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\LeadFutureCustomerReason;
use Modules\LeadManagement\Entities\LeadFutureProviderReason;
use Modules\LeadManagement\Entities\LeadInvalidReason;
use Modules\LeadManagement\Entities\LeadTypeHistory;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\UserManagement\Entities\User;

class CallWrapupService
{
    public const MIN_REMARKS = 12;

    public const OPEN_WORK_DAYS = 7;

    public const SNOOZE_MINUTES = 15;

    /** @var list<string> */
    public const NOT_RELEVANT_REASONS = [
        'Wrong number',
        'Spam / telemarketing',
        'Personal / internal call',
        'Duplicate / test call',
        'General enquiry (not a lead or booking)',
        'Other',
    ];

    public static function buildSkipReason(?string $category, ?string $details, ?string $fallbackReason = null): string
    {
        $category = trim((string) $category);
        $details = trim((string) $details);
        $fallback = trim((string) $fallbackReason);

        if ($category !== '') {
            if (mb_strlen($details) < 8) {
                throw new \InvalidArgumentException(translate('Say_why_this_call_is_not_relevant'));
            }

            if ($category === 'Other') {
                return $details;
            }

            return $category.' — '.$details;
        }

        if (mb_strlen($fallback) < 8) {
            throw new \InvalidArgumentException(translate('Say_why_this_call_is_not_relevant'));
        }

        return $fallback;
    }

    public function __construct(
        private readonly LeadOpenStatusService $openLeads,
    ) {}

    private function calls(): SuperfoneCallService
    {
        return app(SuperfoneCallService::class);
    }

    public static function remarksAreHuman(?string $remarks, ?string $ignoreSummary = null): bool
    {
        $human = self::humanRemarksText($remarks, $ignoreSummary);

        return $human !== '' && mb_strlen($human) >= self::MIN_REMARKS;
    }

    public static function remarksAreAutoOnly(?string $remarks, ?string $ignoreSummary = null): bool
    {
        return self::humanRemarksText($remarks, $ignoreSummary) === '';
    }

    public static function humanRemarksText(?string $remarks, ?string $ignoreSummary = null): string
    {
        $remarks = trim((string) $remarks);
        if ($remarks === '') {
            return '';
        }

        $ignoreSummary = trim((string) $ignoreSummary);
        $kept = [];
        foreach (preg_split("/\r\n|\n|\r/", $remarks) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (str_starts_with($line, 'Superfone ')) {
                continue;
            }
            if (preg_match('/^(Answered|Unanswered|Missed)(\s*·.*)?$/i', $line)) {
                continue;
            }
            if (preg_match('/^(Agent|Provider):\s+/i', $line)) {
                continue;
            }
            if ($ignoreSummary !== '' && $line === $ignoreSummary) {
                continue;
            }
            $kept[] = $line;
        }

        $human = trim(implode("\n", $kept));
        if ($ignoreSummary !== '' && $human === $ignoreSummary) {
            return '';
        }

        return $human;
    }

    public static function callIsFinished(SuperfoneCall $call): bool
    {
        if ($call->ended_at) {
            return true;
        }

        $outcome = (string) ($call->outcome ?? '');
        if (! in_array($outcome, ['answered', 'missed', 'unanswered', 'other'], true)) {
            return false;
        }

        return ! SuperfoneCallService::isProvisionalDisposition($call->disposition);
    }

    public static function normalizeStaffName(?string $name): string
    {
        $name = strtolower(trim((string) $name));
        $name = preg_replace('/\s+/', ' ', $name) ?? '';

        return $name;
    }

    public function tablesReady(): bool
    {
        return Schema::hasTable('superfone_calls')
            && Schema::hasColumn('superfone_calls', 'wrapup_required_at');
    }

    public function markRequiredIfFinished(SuperfoneCall $call): void
    {
        if (! $this->tablesReady() || $call->trashed() || ! self::callIsFinished($call)) {
            return;
        }

        if ($call->wrapup_completed_at) {
            return;
        }

        if (! $call->wrapup_required_at) {
            $call->wrapup_required_at = now();
            $call->save();
        }

        $this->refreshCompletion($call);
    }

    public function refreshCompletion(SuperfoneCall $call): SuperfoneCall
    {
        if (! $this->tablesReady() || $call->trashed()) {
            return $call;
        }

        return $call->fresh() ?? $call;
    }

    public function pendingLockFor(?User $user): ?SuperfoneCall
    {
        if (! $user || ! $this->tablesReady()) {
            return null;
        }

        $calls = SuperfoneCall::query()
            ->where('employee_user_id', (string) $user->id)
            ->whereNotNull('wrapup_required_at')
            ->whereNull('wrapup_completed_at')
            ->orderBy('wrapup_required_at')
            ->orderBy('id')
            ->limit(20)
            ->get();

        foreach ($calls as $call) {
            $fresh = $this->refreshCompletion($call);
            if (! $fresh->wrapup_completed_at) {
                return $fresh;
            }
        }

        return null;
    }

    public function snoozeKey(User $user, int $callId): string
    {
        return 'superfone.wrapup.snooze.'.(string) $user->id.'.'.$callId;
    }

    public function isSnoozedFor(User $user, int $callId): bool
    {
        return (bool) Cache::get($this->snoozeKey($user, $callId), false);
    }

    public function snoozeFor(User $user, SuperfoneCall $call, int $minutes = self::SNOOZE_MINUTES): void
    {
        Cache::put(
            $this->snoozeKey($user, (int) $call->id),
            1,
            now()->addMinutes(max(1, $minutes))
        );
    }

    /**
     * @param  list<int|string>  $callIds
     */
    public function snoozeManyFor(User $user, array $callIds, int $minutes = self::SNOOZE_MINUTES): int
    {
        $ttl = now()->addMinutes(max(1, $minutes));
        $count = 0;

        foreach (array_unique(array_map('intval', $callIds)) as $callId) {
            if ($callId <= 0) {
                continue;
            }
            Cache::put($this->snoozeKey($user, $callId), 1, $ttl);
            $count++;
        }

        return $count;
    }

    /**
     * Resolve the best suggested employee + last-link context for an unassigned call.
     *
     * Priority:
     *  1. Current call's linked lead (`handled_by`) or booking (`assignee_id`)
     *  2. Most recent earlier call for the same phone -> linked lead/booking owner or handler
     *  3. Most recent lead for the same phone (`handled_by`)
     *  4. Unowned (`employee_id = null`) -> eligible for all active employees
     *
     * @return array{
     *     employee_id: ?string,
     *     source: string,
     *     link: ?array{kind: string, kind_label: string, title: string, status: ?string, url: string}
     * }
     */
    public function resolveSuggestedOwner(SuperfoneCall $call): array
    {
        $call->loadMissing(['lead', 'booking']);

        $employeeId = null;
        $source = 'unowned';
        $link = null;

        if ($call->lead) {
            $link = $this->briefLeadLink($call->lead);
            if (Lead::assigneeIsHuman($call->lead->handled_by)) {
                $employeeId = (string) $call->lead->handled_by;
                $source = 'linked_lead';
            }
        } elseif ($call->booking) {
            $link = $this->briefBookingLink($call->booking);
            if (! empty($call->booking->assignee_id)) {
                $employeeId = (string) $call->booking->assignee_id;
                $source = 'linked_booking';
            }
        }

        $digits = SuperfoneCallService::lastTenDigits((string) ($call->customer_phone_digits ?: $call->customer_phone));

        if ($employeeId === null && strlen($digits) >= 8) {
            $prevCall = SuperfoneCall::query()
                ->with(['lead', 'booking'])
                ->where('id', '!=', $call->id)
                ->where('customer_phone_digits', 'like', '%'.$digits)
                ->orderByDesc('started_at')
                ->orderByDesc('id')
                ->first();

            if ($prevCall) {
                if ($prevCall->lead) {
                    $link ??= $this->briefLeadLink($prevCall->lead);
                    if (Lead::assigneeIsHuman($prevCall->lead->handled_by)) {
                        $employeeId = (string) $prevCall->lead->handled_by;
                        $source = 'last_call_lead';
                    }
                } elseif ($prevCall->booking) {
                    $link ??= $this->briefBookingLink($prevCall->booking);
                    if (! empty($prevCall->booking->assignee_id)) {
                        $employeeId = (string) $prevCall->booking->assignee_id;
                        $source = 'last_call_booking';
                    }
                }

                if ($employeeId === null && ! empty($prevCall->employee_user_id)) {
                    $employeeId = (string) $prevCall->employee_user_id;
                    $source = 'last_call_employee';
                }
            }
        }

        if ($employeeId === null && strlen($digits) >= 8) {
            $phoneLeads = $this->openLeads->leadsForPhoneDigits($digits);
            foreach ($phoneLeads as $phoneLead) {
                $link ??= $this->briefLeadLink($phoneLead);
                if (Lead::assigneeIsHuman($phoneLead->handled_by)) {
                    $employeeId = (string) $phoneLead->handled_by;
                    $source = 'phone_lead';
                    break;
                }
            }
        }

        return [
            'employee_id' => $employeeId,
            'source' => $source,
            'link' => $link,
        ];
    }

    /**
     * Find the highest-priority unassigned unfinished call to show as a non-blocking
     * floating popup for this employee (either matched via last link, or unowned for active staff).
     *
     * @return ?array<string, mixed>
     */
    public function pendingAlertFor(?User $user, int $days = self::OPEN_WORK_DAYS): ?array
    {
        if (! $user || ! $this->tablesReady()) {
            return null;
        }

        $since = now('Asia/Kolkata')->subDays(max(1, $days))->format('Y-m-d H:i:s');
        $userIsActive = (string) ($user->staff_presence_status ?? StaffPresenceService::STATUS_ONLINE) !== StaffPresenceService::STATUS_ON_BREAK;

        $candidates = SuperfoneCall::query()
            ->with(['lead', 'booking'])
            ->whereNull('employee_user_id')
            ->whereNull('wrapup_completed_at')
            ->where(function (Builder $outer) use ($since) {
                $outer->whereNotNull('wrapup_required_at')
                    ->orWhere(function (Builder $recent) use ($since) {
                        $recent->where('started_at', '>=', $since)
                            ->where(function (Builder $finished) {
                                $finished->whereNotNull('ended_at')
                                    ->orWhereIn('outcome', ['answered', 'missed', 'unanswered', 'other']);
                            });
                    });
            })
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $matches = [];
        foreach ($candidates as $call) {
            if (! self::callIsFinished($call) || $this->isSnoozedFor($user, (int) $call->id)) {
                continue;
            }
            if ($this->requirements($call)['done']) {
                continue;
            }

            $resolved = $this->resolveSuggestedOwner($call);
            $targetId = $resolved['employee_id'];
            if ($targetId !== null) {
                if ((string) $targetId !== (string) $user->id) {
                    continue;
                }
            } elseif (! $userIsActive) {
                continue;
            }

            $matches[] = $this->formatAlertItem($call, $resolved);
        }

        if ($matches === []) {
            return null;
        }

        $top = $matches[0];

        return array_merge($top, [
            'queue_count' => count($matches),
            'items' => $matches,
            'dismiss_all_url' => route('admin.calls.wrap-up.dismiss-all'),
            'calls_url' => route('admin.calls.index'),
        ]);
    }

    /**
     * @param  array{employee_id: ?string, source: string, link: ?array<string, mixed>}  $resolved
     * @return array<string, mixed>
     */
    private function formatAlertItem(SuperfoneCall $call, array $resolved): array
    {
        $outcomeClass = match ($call->outcome) {
            'answered' => 'is-answered',
            'missed', 'unanswered' => 'is-missed',
            default => 'is-other',
        };

        $reasonLabel = match ($resolved['source']) {
            'linked_lead', 'phone_lead' => 'Your lead',
            'linked_booking' => 'Your booking',
            'last_call_lead', 'last_call_booking' => 'Matched via last link',
            'last_call_employee' => 'You handled last call',
            default => 'New unassigned call',
        };

        return [
            'call_id' => (int) $call->id,
            'phone' => (string) ($call->customer_phone ?: '—'),
            'direction' => $call->directionLabel(),
            'outcome' => $call->outcomeLabel(),
            'outcome_class' => $outcomeClass,
            'when' => $call->formatIst('started_at'),
            'matched_reason' => $reasonLabel,
            'link' => $resolved['link'],
            'pick_url' => route('admin.calls.wrap-up.pick', $call),
            'dismiss_url' => route('admin.calls.wrap-up.dismiss', $call),
            'snooze_minutes' => self::SNOOZE_MINUTES,
        ];
    }

    /**
     * Atomically assign an unassigned call to this employee so they can finish it in the modal.
     *
     * @return array{ok: bool, message?: string, call?: SuperfoneCall}
     */
    public function claimUnassigned(SuperfoneCall $call, User $user): array
    {
        return DB::transaction(function () use ($call, $user) {
            $locked = SuperfoneCall::query()->lockForUpdate()->findOrFail($call->id);

            if ($locked->wrapup_completed_at) {
                return [
                    'ok' => false,
                    'message' => 'This call is already finished.',
                ];
            }

            if ($locked->employee_user_id && (string) $locked->employee_user_id !== (string) $user->id) {
                $owner = User::query()->find($locked->employee_user_id, ['first_name', 'last_name']);
                $ownerName = trim((string) (($owner->first_name ?? '').' '.($owner->last_name ?? ''))) ?: 'another employee';

                return [
                    'ok' => false,
                    'message' => 'Already picked up by '.$ownerName.'.',
                ];
            }

            $locked->employee_user_id = (string) $user->id;
            if (empty($locked->staff_name)) {
                $fullName = trim((string) (($user->first_name ?? '').' '.($user->last_name ?? '')));
                $locked->staff_name = $fullName !== '' ? $fullName : null;
            }
            if (! $locked->wrapup_required_at) {
                $locked->wrapup_required_at = now();
            }
            $locked->save();

            Cache::forget($this->snoozeKey($user, (int) $locked->id));

            return [
                'ok' => true,
                'call' => $locked->fresh() ?? $locked,
            ];
        });
    }

    /**
     * @return array{kind: string, kind_label: string, title: string, status: ?string, url: string}
     */
    private function briefLeadLink(Lead $lead): array
    {
        $meta = $this->openLeads->buildLeadStatusMeta(collect([$lead]))[(int) $lead->id] ?? null;

        return [
            'kind' => 'lead',
            'kind_label' => translate('Lead'),
            'title' => '#'.$lead->id.' '.trim((string) ($lead->name ?: translate('Unknown'))),
            'status' => $meta['label'] ?? null,
            'url' => route('admin.lead.show', $lead->id),
        ];
    }

    /**
     * @return array{kind: string, kind_label: string, title: string, status: ?string, url: string}
     */
    private function briefBookingLink(Booking $booking): array
    {
        return [
            'kind' => 'booking',
            'kind_label' => translate('Booking'),
            'title' => '#'.($booking->readable_id ?: $booking->id),
            'status' => ucfirst(str_replace('_', ' ', (string) $booking->booking_status)),
            'url' => route('admin.booking.details', [$booking->id, 'web_page' => 'details']),
        ];
    }

    /**
     * @return Collection<int, SuperfoneCall>
     */
    public function pendingQueue(?string $employeeUserId = null, int $days = self::OPEN_WORK_DAYS): Collection
    {
        if (! $this->tablesReady()) {
            return collect();
        }

        $since = now('Asia/Kolkata')->subDays(max(1, $days))->format('Y-m-d H:i:s');

        $query = SuperfoneCall::query()
            ->with(['lead', 'booking', 'employee'])
            ->where(function (Builder $outer) use ($since) {
                $outer->where(function (Builder $locked) {
                    $locked->whereNotNull('wrapup_required_at')
                        ->whereNull('wrapup_completed_at');
                })->orWhere(function (Builder $recent) use ($since) {
                    $recent->whereNull('wrapup_completed_at')
                        ->where('started_at', '>=', $since)
                        ->where(function (Builder $finished) {
                            $finished->whereNotNull('ended_at')
                                ->orWhereIn('outcome', ['answered', 'missed', 'unanswered', 'other']);
                        });
                });
            })
            ->when($employeeUserId !== null, fn (Builder $q) => $q->where('employee_user_id', $employeeUserId))
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->limit(200);

        return $query->get()->filter(function (SuperfoneCall $call) {
            if (! self::callIsFinished($call) || $call->wrapup_completed_at) {
                return false;
            }

            return ! $this->requirements($call)['done'];
        })->values();
    }

    /**
     * @return array{
     *     needs_link: bool,
     *     needs_remarks: bool,
     *     needs_classification: bool,
     *     needs_followup: bool,
     *     missing: list<string>,
     *     done: bool
     * }
     */
    public function requirements(SuperfoneCall $call): array
    {
        $call->loadMissing(['lead', 'booking', 'followup']);

        $linked = $this->isLinked($call);
        $notRelevant = (bool) $call->manual_unmatched && filled($call->wrapup_skip_reason);
        $needsLink = ! $linked && ! $notRelevant;

        $summary = is_string($call->summary_text) ? $call->summary_text : null;
        $humanRemarks = self::remarksAreHuman($call->wrapup_remarks)
            || self::remarksAreHuman($call->followup?->remarks, $summary)
            || $this->bookingFollowupHasHumanRemarks($call);

        $needsRemarks = ! $notRelevant && ! $humanRemarks;

        $lead = $call->lead;
        $needsClassification = false;
        $needsFollowup = false;
        if ($linked && $lead && $this->openLeads->isLeadOpen($lead)) {
            $hasFutureFollowup = $lead->next_followup_at !== null
                && $lead->next_followup_at->gt(now('Asia/Kolkata'))
                && trim((string) $lead->next_followup_reason) !== '';
            $needsFollowup = ! $hasFutureFollowup;
        }

        $missing = [];
        if ($needsLink) {
            $missing[] = 'link';
        }
        if ($needsRemarks) {
            $missing[] = 'remarks';
        }
        if ($needsFollowup) {
            $missing[] = 'followup';
        }

        $done = $notRelevant || ($linked && $missing === []);

        return [
            'needs_link' => $needsLink,
            'needs_remarks' => $needsRemarks,
            'needs_classification' => $needsClassification,
            'needs_followup' => $needsFollowup,
            'missing' => $missing,
            'done' => $done,
        ];
    }

    public function isLinked(SuperfoneCall $call): bool
    {
        $call->loadMissing(['lead', 'booking']);

        return (bool) ($call->lead || $call->booking);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function complete(SuperfoneCall $call, User $user, array $input): SuperfoneCall
    {
        return DB::transaction(function () use ($call, $user, $input) {
            $call = SuperfoneCall::query()->lockForUpdate()->findOrFail($call->id);

            if (! empty($input['not_relevant'])) {
                $reason = self::buildSkipReason(
                    isset($input['skip_category']) ? (string) $input['skip_category'] : null,
                    isset($input['skip_details']) ? (string) $input['skip_details'] : null,
                    isset($input['skip_reason']) ? (string) $input['skip_reason'] : null,
                );

                $this->calls()->unmatch($call);
                $call->refresh();
                $call->wrapup_skip_reason = $reason;
                $call->wrapup_remarks = $reason;
                if (! $call->wrapup_required_at) {
                    $call->wrapup_required_at = now();
                }
                $call->wrapup_completed_at = now();
                $call->wrapup_completed_by = (string) $user->id;
                $call->save();

                return $call->fresh() ?? $call;
            }

            $linkOptions = [
                'confirmed' => ! empty($input['confirmed']),
                'link_reason' => isset($input['link_reason']) ? (string) $input['link_reason'] : null,
                'save_alternate_phone' => ! empty($input['save_alternate_phone']),
                'actor_user_id' => (string) $user->id,
            ];

            if (! empty($input['lead_id'])) {
                $lead = Lead::query()->findOrFail((int) $input['lead_id']);
                $this->calls()->linkToLead($call, $lead, $linkOptions);
                $call->refresh();
            }

            if (! empty($input['booking_id'])) {
                $this->calls()->linkToBooking($call, (string) $input['booking_id'], $linkOptions);
                $call->refresh();
            }

            $call->load(['lead', 'booking', 'followup']);
            if (! $this->isLinked($call)) {
                throw new \InvalidArgumentException(translate('Link_this_call_before_finishing'));
            }

            $remarks = trim((string) ($input['remarks'] ?? ''));
            if ($remarks !== '') {
                $this->saveHumanRemarks($call, $remarks);
                $call->refresh()->load(['lead', 'booking', 'followup']);
            }

            $noNewFollowup = ! empty($input['no_new_followup']);
            if ($call->lead && $this->openLeads->isLeadOpen($call->lead) && ! $noNewFollowup) {
                $submittedFollowupAt = trim((string) ($input['next_followup_at'] ?? ''));
                $followupReason = trim((string) ($input['next_followup_reason'] ?? ''));
                $formSentFollowupFields = array_key_exists('next_followup_at', $input) || array_key_exists('next_followup_reason', $input);
                $leadHasValidFollowup = $call->lead->next_followup_at !== null
                    && $call->lead->next_followup_at->gt(now('Asia/Kolkata'))
                    && trim((string) $call->lead->next_followup_reason) !== '';

                if ($formSentFollowupFields || ! $leadHasValidFollowup) {
                    if ($submittedFollowupAt === '') {
                        throw new \InvalidArgumentException(translate('Set_the_next_follow_up'));
                    }
                    $this->saveNextFollowup($call->lead, $submittedFollowupAt, $followupReason);
                    $call->refresh()->load(['lead', 'booking', 'followup']);
                }
            }

            $requirements = $this->requirements($call);
            $blockingMissing = $noNewFollowup
                ? array_values(array_diff($requirements['missing'], ['followup']))
                : $requirements['missing'];
            if ($blockingMissing !== []) {
                throw new \InvalidArgumentException($this->missingMessage($blockingMissing));
            }

            if (! $call->wrapup_required_at) {
                $call->wrapup_required_at = now();
            }
            $call->wrapup_completed_at = now();
            $call->wrapup_completed_by = (string) $user->id;
            if ($remarks !== '') {
                $call->wrapup_remarks = $remarks;
            }
            $call->save();

            return $call->fresh() ?? $call;
        });
    }

    public function requestAllowedDuringWrapup(Request $request, SuperfoneCall $call): bool
    {
        if ($request->routeIs(
            'admin.auth.logout',
            'admin.dashboard.phone-lookup',
            'admin.dashboard.phone-suggest',
            'admin.calls.wrap-up',
            'admin.calls.wrap-up.show',
            'admin.calls.wrap-up.store',
            'admin.calls.wrap-up.pending',
            'admin.calls.wrap-up.modal',
            'admin.calls.wrap-up.pick',
            'admin.calls.wrap-up.dismiss',
            'admin.calls.wrap-up.dismiss-all',
            'admin.calls.link',
            'admin.calls.booking',
            'admin.calls.unmatch',
            'admin.calls.create-lead',
            'admin.calls.reopen-link',
            'admin.calls.link-options',
            'admin.calls.lead-search',
            'admin.calls.booking-search',
            'admin.calls.recording',
            'admin.calls.recording.download',
        )) {
            return true;
        }

        $leadId = (int) ($call->lead_id ?? 0);
        if ($leadId > 0 && $request->routeIs('admin.lead.*')) {
            $routeLead = $request->route('lead') ?? $request->route('id') ?? $request->route('leadId');
            if ($routeLead === null) {
                return false;
            }

            $routeLeadId = is_object($routeLead) ? (int) ($routeLead->id ?? 0) : (int) $routeLead;

            return $routeLeadId === $leadId;
        }

        $bookingId = (string) ($call->booking_id ?? '');
        if ($bookingId !== '' && $request->routeIs('admin.booking.details')) {
            $routeBooking = $request->route('id') ?? $request->route('booking');
            $routeBookingId = is_object($routeBooking) ? (string) ($routeBooking->id ?? '') : (string) $routeBooking;

            return $routeBookingId === $bookingId;
        }

        return false;
    }

    public function remapUnmappedEmployeesCached(int $limit = 150): int
    {
        $key = 'superfone.wrapup.remap';
        if (\Illuminate\Support\Facades\Cache::get($key)) {
            return 0;
        }

        \Illuminate\Support\Facades\Cache::put($key, 1, 60);

        return $this->remapUnmappedEmployees($limit);
    }

    public function remapUnmappedEmployees(int $limit = 200): int
    {
        if (! Schema::hasTable('superfone_calls')) {
            return 0;
        }

        $mapped = 0;
        $calls = SuperfoneCall::query()
            ->whereNull('employee_user_id')
            ->where(function (Builder $q) {
                $q->whereNotNull('staff_phone')->orWhereNotNull('staff_name');
            })
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        foreach ($calls as $call) {
            $before = $call->employee_user_id;
            $this->calls()->assignEmployee($call);
            if (! $before && $call->employee_user_id) {
                $call->save();
                $mapped++;
            }
        }

        return $mapped;
    }

    /**
     * @return array{invalid: Collection, future_customer: Collection, future_provider: Collection}
     */
    public function classificationOptions(): array
    {
        return [
            'invalid' => LeadInvalidReason::query()->where('is_active', 1)->orderBy('name')->get(['id', 'name']),
            'future_customer' => LeadFutureCustomerReason::query()->where('is_active', 1)->orderBy('name')->get(['id', 'name']),
            'future_provider' => LeadFutureProviderReason::query()->where('is_active', 1)->orderBy('name')->get(['id', 'name']),
        ];
    }

    /**
     * @param  list<string>  $missing
     */
    public function missingMessage(array $missing): string
    {
        $labels = [
            'link' => translate('Link_this_call_to_a_lead_or_booking'),
            'remarks' => translate('Write_what_happened_on_the_call'),
            'classification' => translate('Classify_this_unknown_lead'),
            'followup' => translate('Set_the_next_follow_up'),
        ];

        $parts = [];
        foreach ($missing as $key) {
            $parts[] = $labels[$key] ?? $key;
        }

        return implode(' ', $parts);
    }

    private function bookingFollowupHasHumanRemarks(SuperfoneCall $call): bool
    {
        if (! $call->booking_followup_id) {
            return false;
        }

        $remarks = BookingFollowup::query()->where('id', $call->booking_followup_id)->value('remarks');
        $summary = is_string($call->summary_text) ? $call->summary_text : null;

        return self::remarksAreHuman(is_string($remarks) ? $remarks : null, $summary);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function classifyLead(Lead $lead, array $input, User $user): void
    {
        $type = (string) ($input['lead_type'] ?? '');
        if ($type === '' || $type === $lead->lead_type) {
            return;
        }

        if (! in_array($type, [
            Lead::TYPE_CUSTOMER,
            Lead::TYPE_PROVIDER,
            Lead::TYPE_INVALID,
            Lead::TYPE_FUTURE_CUSTOMER,
            Lead::TYPE_FUTURE_PROVIDER,
        ], true)) {
            throw new \InvalidArgumentException(translate('Classify_this_unknown_lead'));
        }

        $history = ['source' => 'call_wrapup'];
        if (in_array($type, [Lead::TYPE_CUSTOMER, Lead::TYPE_PROVIDER], true)) {
            $lead->lead_temperature = $lead->lead_temperature ?: Lead::TEMPERATURE_WARM;
        } elseif ($type === Lead::TYPE_INVALID) {
            $reasonId = (int) ($input['invalid_reason_id'] ?? 0);
            if ($reasonId < 1 || ! LeadInvalidReason::query()->whereKey($reasonId)->exists()) {
                throw new \InvalidArgumentException(translate('Select_an_invalid_reason'));
            }
            $history['invalid_reason_id'] = $reasonId;
        } elseif ($type === Lead::TYPE_FUTURE_CUSTOMER) {
            $reasonId = (int) ($input['future_customer_reason_id'] ?? 0);
            if ($reasonId < 1 || ! LeadFutureCustomerReason::query()->whereKey($reasonId)->exists()) {
                throw new \InvalidArgumentException(translate('Select_a_future_customer_reason'));
            }
            $history['future_customer_reason_id'] = $reasonId;
        } else {
            $reasonId = (int) ($input['future_provider_reason_id'] ?? 0);
            if ($reasonId < 1 || ! LeadFutureProviderReason::query()->whereKey($reasonId)->exists()) {
                throw new \InvalidArgumentException(translate('Select_a_future_provider_reason'));
            }
            $history['future_provider_reason_id'] = $reasonId;
        }

        $oldType = (string) $lead->lead_type;
        $lead->lead_type = $type;
        $lead->save();

        LeadTypeHistory::create([
            'lead_id' => $lead->id,
            'type' => $type,
            'data' => $history,
            'created_by' => $user->id,
        ]);

        app(LeadChangeLogService::class)->record((int) $lead->id, [
            'lead_type' => [
                'label' => 'Lead_Type',
                'old' => $oldType,
                'new' => $type,
            ],
        ], (string) $user->id);
    }

    private function saveHumanRemarks(SuperfoneCall $call, string $remarks): void
    {
        if (! self::remarksAreHuman($remarks)) {
            throw new \InvalidArgumentException(translate('Write_what_happened_on_the_call'));
        }

        $call->wrapup_remarks = $remarks;

        if ($call->lead_followup_id) {
            $followup = LeadFollowup::query()->find($call->lead_followup_id);
            if ($followup) {
                $followup->remarks = $this->mergedRemarks($followup->remarks, $remarks);
                $followup->save();
            }
        }

        if ($call->booking_followup_id) {
            $followup = BookingFollowup::query()->find($call->booking_followup_id);
            if ($followup) {
                $followup->remarks = $this->mergedRemarks($followup->remarks, $remarks);
                $followup->save();
            }
        }

        $call->save();
    }

    private function mergedRemarks(?string $existing, string $human): string
    {
        $existing = trim((string) $existing);
        if ($existing === '' || str_starts_with($existing, 'Superfone ')) {
            return $existing === '' ? $human : $existing."\n\n".$human;
        }

        if (str_contains($existing, $human)) {
            return $existing;
        }

        return $existing."\n\n".$human;
    }

    private function saveNextFollowup(Lead $lead, string $when, string $reason): void
    {
        $at = Carbon::parse($when, 'Asia/Kolkata');
        if ($at->lte(now('Asia/Kolkata'))) {
            throw new \InvalidArgumentException(translate('Reschedule_date_must_be_in_the_future'));
        }
        if ($reason === '') {
            throw new \InvalidArgumentException(translate('Next_follow_up_reason_is_required'));
        }

        app(LeadFollowupService::class)->setPendingFollowup($lead, $at, $reason);
    }
}
