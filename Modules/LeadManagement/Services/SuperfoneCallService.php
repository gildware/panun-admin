<?php

namespace Modules\LeadManagement\Services;

use App\Support\AdminMenuCounts;
use App\Support\StoragePathPrefix;
use Modules\AdminModule\Entities\UserNotification;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Collection;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingFollowup;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadChangeLog;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\PartyAlternatePhone;
use Modules\LeadManagement\Entities\Source;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Entities\SuperfoneCallContact;
use Modules\LeadManagement\Jobs\DownloadSuperfoneRecording;
use Modules\ProviderManagement\Entities\Provider;
use Modules\UserManagement\Entities\User;

class SuperfoneCallService
{
    public function __construct(private readonly SuperfoneApiLogger $apiLogs)
    {
    }

    private ?Lead $createdLead = null;

    private bool $announceMissedCall = false;
    /** Superfone sends call instants as UTC ISO-8601. Admin times are shown in IST. */
    public const DISPLAY_TIMEZONE = 'Asia/Kolkata';

    public const EVENT_ALL_CALLS = 'ALL_CALLS';

    public const EVENT_MISSED_CALL = 'MISSED_CALL';

    public const EVENT_RECORDING = 'CDR_RECORDING_AVAILABLE';

    public const EVENT_SUMMARY = 'CDR_SUMMARY_READY';

    /** @var list<string> */
    public const HANDLED_EVENTS = [
        self::EVENT_ALL_CALLS,
        self::EVENT_MISSED_CALL,
        self::EVENT_RECORDING,
        self::EVENT_SUMMARY,
    ];

    /** @var list<string> */
    private const PROVISIONAL_DISPOSITIONS = [
        'ACTIVE',
        'RINGING',
        'CREATED',
        'BACKUP_RINGING',
        'BACKUP_ACTIVE',
        'UNKNOWN',
        'UNKNOWN_BY_SYSTEM',
    ];

    /** @var list<string> */
    private const ANSWERED_DISPOSITIONS = [
        'ANSWER',
        'IVR_ANSWERED',
        'BACKUP_ANSWER',
        'BACKUP_ENDED',
    ];

    /** @var list<string> */
    private const MISSED_DISPOSITIONS = [
        'NOANSWER',
        'BUSY',
        'CANCEL',
        'MISSED',
        'REJECTED',
        'IVR_DROPPED',
        'BACKUP_NOANSWER',
        'BACKUP_BUSY',
        'BACKUP_MISSED',
        'BACKUP_CANCEL',
        'USER_BUSY',
        'NO_USER_RESPONSE',
        'CALL_REJECTED',
        'ORIGINATOR_CANCEL',
    ];

    /**
     * Store one Superfone webhook. Later events for the same cdr_uuid update the same row.
     */
    public function receive(array $payload): ?SuperfoneCall
    {
        $event = strtoupper(trim((string) ($payload['event'] ?? '')));
        $uuid = trim((string) ($payload['cdr_uuid'] ?? ''));

        if ($uuid === '' || ! in_array($event, self::HANDLED_EVENTS, true)) {
            Log::info('Superfone webhook ignored', ['event' => $event !== '' ? $event : null, 'has_uuid' => $uuid !== '']);

            return null;
        }

        $this->createdLead = null;
        $this->announceMissedCall = false;
        $digits = self::lastTenDigits(self::clean($payload['cdr_phone'] ?? null));
        try {
            $call = $this->withPhoneLock($digits, fn () => $this->persistCall($payload, $event, $uuid));
        } catch (UniqueConstraintViolationException) {
            $call = $this->withPhoneLock($digits, fn () => $this->persistCall($payload, $event, $uuid));
        }
        $this->notifyCreatedLead();
        if ($call && $this->announceMissedCall) {
            $this->notifyMissedCall($call);
        }

        if ($call) {
            AdminMenuCounts::forget();
            if ($call->outcome === 'answered' && $call->employee_user_id) {
                try {
                    app(\Modules\AdminModule\Services\StaffShiftWatchdogService::class)->handleAnsweredCall($call);
                } catch (\Throwable $e) {
                    Log::warning('StaffShiftWatchdog offline-call check failed', ['call_id' => $call->id, 'error' => $e->getMessage()]);
                }
            }
        }

        if ($call && $this->shouldDownloadRecording($call)) {
            DownloadSuperfoneRecording::dispatch($call->id)->afterResponse();
        }

        return $call;
    }

    /**
     * Serialize matching for the same phone so two Superfone events cannot
     * each create an Unknown lead before the first one is visible.
     */
    private function withPhoneLock(string $digits, callable $callback): mixed
    {
        if (strlen($digits) < 8 || DB::connection()->getDriverName() !== 'mysql') {
            return $callback();
        }

        $name = substr('sf-lead-'.$digits, 0, 64);
        DB::select('SELECT GET_LOCK(?, 10) as l', [$name]);
        try {
            return $callback();
        } finally {
            DB::select('SELECT RELEASE_LOCK(?) as l', [$name]);
        }
    }

    /**
     * A finished call and its recording can arrive together. Lock the existing row,
     * and if both requests still insert, the loser retries and updates that row.
     */
    private function persistCall(array $payload, string $event, string $uuid): SuperfoneCall
    {
        return DB::transaction(function () use ($payload, $event, $uuid) {
            $call = SuperfoneCall::withTrashed()->where('cdr_uuid', $uuid)->lockForUpdate()->first();
            if (! $call) {
                $call = new SuperfoneCall(['cdr_uuid' => $uuid]);
            }

            // Soft-deleted calls stay deleted; still absorb late Superfone payloads
            // so the unique cdr_uuid row does not get a conflicting insert.
            if ($call->exists && $call->trashed()) {
                $this->applyPayload($call, $payload, $event);
                $call->save();

                return $call->fresh() ?? $call;
            }

            $previousOutcome = $call->exists ? $call->outcome : null;
            $this->applyPayload($call, $payload, $event);
            $call->save();
            $this->matchLead($call);
            $this->assignEmployee($call);
            $call->save();
            $this->syncFollowup($call);
            $this->syncBookingFollowup($call);
            app(CallWrapupService::class)->markRequiredIfFinished($call);
            if ($call->lead_id) {
                try {
                    $matchedLead = Lead::query()->find($call->lead_id);
                    if ($matchedLead) {
                        app(LeadCreateJobFillService::class)->applyStoryToRemarks($matchedLead);
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            }
            $this->announceMissedCall = self::shouldNotifyMissed($previousOutcome, $call->outcome);

            return $call->fresh() ?? $call;
        });
    }

    public function downloadRecording(SuperfoneCall $call): SuperfoneCall
    {
        if ($call->hasRecording() || empty($call->recording_url)) {
            return $call;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'sfrec');
        if ($tmp === false) {
            $call->recording_error = 'Could not create a temporary file for the recording.';
            $call->save();

            return $call;
        }

        $started = microtime(true);
        $logged = false;
        try {
            $response = Http::timeout(90)
                ->withOptions(['allow_redirects' => true])
                ->sink($tmp)
                ->get($call->recording_url);
            $durationMs = (int) round((microtime(true) - $started) * 1000);

            if (! $response->successful()) {
                $call->recording_error = 'Recording download failed with HTTP '.$response->status().'.';
                $call->save();
                $this->logRecording($call, $response->status(), 'failed', $call->recording_error, $durationMs);
                $logged = true;

                return $call;
            }

            $size = filesize($tmp);
            if ($size === false || $size < 64) {
                $call->recording_error = 'Recording download was empty.';
                $call->save();
                $this->logRecording($call, $response->status(), 'failed', $call->recording_error, $durationMs);
                $logged = true;

                return $call;
            }

            if ($size > 40_000_000) {
                $call->recording_error = 'Recording is larger than 40 MB and was not stored.';
                $call->save();
                $this->logRecording($call, $response->status(), 'failed', $call->recording_error, $durationMs);
                $logged = true;

                return $call;
            }

            $mime = strtolower(trim(strtok((string) $response->header('Content-Type'), ';') ?: ''));
            $extension = $this->extensionFor($mime, $call->recording_url);
            $disk = getDisk();
            $dir = StoragePathPrefix::apply('lead-followups/');
            $filename = now()->toDateString().'-'.uniqid().'.'.$extension;

            if (! Storage::disk($disk)->exists($dir)) {
                Storage::disk($disk)->makeDirectory($dir);
            }

            Storage::disk($disk)->put($dir.$filename, (string) file_get_contents($tmp));

            $call->recording_path = $filename;
            $call->recording_disk = $disk;
            $call->recording_mime = $mime !== '' ? $mime : 'audio/mpeg';
            $call->recording_original_name = $call->cdr_uuid.'.'.$extension;
            $call->recording_error = null;
            $call->save();
            $this->logRecording($call, $response->status(), 'success', null, $durationMs);
            $logged = true;
            $fresh = $call->fresh() ?? $call;
            $this->syncFollowup($fresh);
            $this->syncBookingFollowup($fresh);
        } catch (\Throwable $exception) {
            Log::warning('Superfone recording download failed', [
                'cdr_uuid' => $call->cdr_uuid,
                'message' => $exception->getMessage(),
            ]);
            $call->recording_error = 'Recording download failed.';
            $call->save();
            if (! $logged) {
                $this->logRecording(
                    $call,
                    null,
                    'failed',
                    $exception->getMessage(),
                    (int) round((microtime(true) - $started) * 1000)
                );
            }
        } finally {
            @unlink($tmp);
        }

        return $call->fresh() ?? $call;
    }

    private function logRecording(SuperfoneCall $call, ?int $status, string $result, ?string $message, int $durationMs): void
    {
        $this->apiLogs->write([
            'direction' => 'outbound',
            'kind' => 'recording',
            'event' => 'RECORDING_DOWNLOAD',
            'cdr_uuid' => $call->cdr_uuid,
            'method' => 'GET',
            'url' => $call->recording_url,
            'http_status' => $status,
            'result' => $result,
            'message' => $message,
            'duration_ms' => $durationMs,
        ]);
    }

    public static function lastTenDigits(?string $phone): string
    {
        $digits = User::normalizeContactPhoneDigits((string) $phone);
        if (strlen($digits) <= 10) {
            return $digits;
        }

        return substr($digits, -10);
    }

    public static function shouldNotifyMissed(?string $previousOutcome, ?string $outcome): bool
    {
        return $outcome === 'missed' && $previousOutcome !== 'missed';
    }

    /**
     * Calls stored in the last few minutes, for the admin toast.
     *
     * @return array<int, array{id: string, title: string, phone: string, party: string, meta: string, message: string, tone: string, icon: string, url: string}>
     */
    public function recentAdminToasts(): array
    {
        return SuperfoneCall::query()
            ->with(['lead:id,name', 'customer:id,first_name,last_name'])
            ->where('created_at', '>=', now()->subMinutes(3))
            ->latest('created_at')
            ->limit(8)
            ->get()
            ->map(function (SuperfoneCall $call) {
                $copy = self::adminToastCopy(
                    $call->direction,
                    $call->outcome,
                    $call->customer_phone ?: $call->customer_phone_digits,
                    $call->staff_name,
                    $this->toastPartyName($call),
                    ((int) $call->duration_seconds) > 0 ? $call->durationLabel() : null,
                );

                return $copy + [
                    'id' => (string) $call->id,
                    'url' => route('admin.calls.show', $call),
                ];
            })
            ->all();
    }

    /**
     * @return array{title: string, phone: string, party: string, meta: string, message: string, tone: string, icon: string}
     */
    public static function adminToastCopy(
        ?string $direction,
        ?string $outcome,
        ?string $phone,
        ?string $staffName,
        ?string $partyName = null,
        ?string $durationLabel = null,
    ): array {
        $direction = strtoupper((string) $direction);
        $outcome = (string) $outcome;
        $phone = trim((string) $phone) !== '' ? trim((string) $phone) : translate('Unknown');
        $party = trim((string) $partyName);
        $staff = trim((string) $staffName);
        $duration = trim((string) $durationLabel);

        $outboundAnswered = $direction === 'OUTBOUND' && $outcome === 'answered';
        $outboundUnanswered = $direction === 'OUTBOUND' && in_array($outcome, ['unanswered', 'missed'], true);
        $employee = $staff !== '' ? $staff : translate('Employee');
        $who = $party !== '' ? $party : $phone;
        $resultWord = $outboundAnswered
            ? translate('answered')
            : ($outboundUnanswered ? translate('did_not_answer') : '');
        $sentence = '';
        if ($direction === 'OUTBOUND') {
            $sentence = trim(str_replace(
                [':employee', ':phone', ':who', ':result'],
                [$employee, $phone, $who, $resultWord],
                $resultWord !== ''
                    ? translate('Employee_made_outbound_call_to_and_result')
                    : translate('Employee_made_outbound_call_to'),
            ));
        }

        $title = match (true) {
            $direction === 'OUTBOUND' => $sentence,
            $outcome === 'missed' => translate('Missed_call'),
            $outcome === 'answered' => translate('Incoming_call_answered'),
            default => translate('New_call_received'),
        };

        $tone = match (true) {
            $outcome === 'missed' && $direction !== 'OUTBOUND' => 'missed',
            $direction === 'OUTBOUND' && $outcome === 'answered' => 'outbound',
            $direction === 'OUTBOUND' => 'outbound-quiet',
            default => 'inbound',
        };

        $icon = match (true) {
            $tone === 'missed' => 'phone_missed',
            $direction === 'OUTBOUND' => 'call_made',
            default => 'call_received',
        };

        $meta = $direction === 'OUTBOUND'
            ? ''
            : implode(' · ', array_values(array_filter([$staff, $duration])));
        $message = $sentence !== ''
            ? $sentence
            : implode(' · ', array_values(array_filter([
                $party !== '' ? $party : null,
                $phone,
                $meta !== '' ? $meta : null,
            ])));

        return [
            'title' => $title,
            'phone' => $phone,
            'party' => $party,
            'meta' => $meta,
            'message' => $message,
            'tone' => $tone,
            'icon' => $icon,
        ];
    }

    private function toastPartyName(SuperfoneCall $call): ?string
    {
        $leadName = trim((string) ($call->lead?->name ?? ''));
        if ($leadName !== '' && strcasecmp($leadName, 'Unknown') !== 0) {
            return $leadName;
        }

        $customerName = trim(implode(' ', array_filter([
            $call->customer?->first_name,
            $call->customer?->last_name,
        ])));

        return $customerName !== '' ? $customerName : null;
    }

    public static function outcomeForDirection(?string $outcome, ?string $direction): ?string
    {
        if ($outcome === 'missed' && strtoupper((string) $direction) === 'OUTBOUND') {
            return 'unanswered';
        }

        return $outcome;
    }

    public const LINK_PROVIDER = 'provider';

    public const LINK_LEAD = 'lead';

    public const LINK_CUSTOMER = 'customer';

    public const LINK_UNKNOWN = 'unknown';

    public const LINK_UNMATCHED = 'unmatched';

    /**
     * @return array{party: string, booking: 'one'|'choose'|null, needs_lead_link: bool}
     */
    public static function decideLink(bool $hasProvider, bool $hasLead, bool $hasCustomer, ?string $direction, int $openBookings): array
    {
        if ($hasProvider) {
            return ['party' => self::LINK_PROVIDER, 'booking' => null, 'needs_lead_link' => true];
        }

        $booking = $openBookings === 1 ? 'one' : ($openBookings > 1 ? 'choose' : null);

        if ($hasLead) {
            return ['party' => self::LINK_LEAD, 'booking' => $booking, 'needs_lead_link' => false];
        }

        if ($hasCustomer) {
            return ['party' => self::LINK_CUSTOMER, 'booking' => $booking, 'needs_lead_link' => false];
        }

        if (strtoupper((string) $direction) === 'INBOUND') {
            return ['party' => self::LINK_UNKNOWN, 'booking' => null, 'needs_lead_link' => false];
        }

        return ['party' => self::LINK_UNMATCHED, 'booking' => null, 'needs_lead_link' => true];
    }

    public static function isProvisionalDisposition(?string $disposition): bool
    {
        return $disposition !== null && in_array(strtoupper($disposition), self::PROVISIONAL_DISPOSITIONS, true);
    }

    public static function shouldReplaceDisposition(?string $current, ?string $incoming): bool
    {
        $incoming = self::clean($incoming);
        if ($incoming === null) {
            return false;
        }

        if ($current && ! self::isProvisionalDisposition($current) && self::isProvisionalDisposition($incoming)) {
            return false;
        }

        return true;
    }

    public static function shouldReplaceDuration(?int $current, ?int $incoming): bool
    {
        if ($incoming === null) {
            return false;
        }

        if ($current !== null && $current > 0 && $incoming === 0) {
            return false;
        }

        return true;
    }

    private function applyPayload(SuperfoneCall $call, array $payload, string $event): void
    {
        $call->last_event = $event;

        $payloads = is_array($call->payloads) ? $call->payloads : [];
        $payloads[$event] = $payload;
        $call->payloads = $payloads;

        $this->fillIfPresent($call, 'cdr_id', $this->nullableInt($payload['cdr_id'] ?? null));
        $this->fillIfPresent($call, 'cdr_request_uuid', self::clean($payload['cdr_request_uuid'] ?? null));
        $this->fillIfPresent($call, 'superfone_number', self::clean($payload['superfone_number'] ?? null));
        $this->fillIfPresent($call, 'organization_name', self::clean($payload['organization_name'] ?? null));

        $phone = self::clean($payload['cdr_phone'] ?? null);
        if ($phone !== null) {
            $call->customer_phone = $phone;
            $digits = self::lastTenDigits($phone);
            $call->customer_phone_digits = $digits !== '' ? $digits : null;
        }

        $direction = strtoupper((string) self::clean($payload['cdr_call_type'] ?? null));
        if (in_array($direction, ['INBOUND', 'OUTBOUND'], true)) {
            $call->direction = $direction;
        }

        $incomingDisposition = self::clean($payload['cdr_disposition'] ?? null);
        $keepAnswered = $event === self::EVENT_MISSED_CALL && $call->outcome === 'answered';
        if (! $keepAnswered && $event !== self::EVENT_SUMMARY && self::shouldReplaceDisposition($call->disposition, $incomingDisposition)) {
            $call->disposition = strtoupper($incomingDisposition);
        }

        $incomingDuration = $this->nullableInt($payload['cdr_duration'] ?? null);
        if (self::shouldReplaceDuration($call->duration_seconds, $incomingDuration)) {
            $call->duration_seconds = $incomingDuration;
        }

        $ringing = $this->nullableInt($payload['cdr_ringing_duration'] ?? null);
        if ($ringing !== null) {
            $call->ringing_seconds = $ringing;
        }

        $this->fillDate($call, 'started_at', $payload['cdr_start'] ?? null);
        $this->fillDate($call, 'answered_at', $payload['cdr_answer'] ?? null);
        $this->fillDate($call, 'ended_at', $payload['cdr_end'] ?? null);

        $this->fillIfPresent($call, 'staff_first_name', self::clean($payload['staff_first_name'] ?? null));
        $this->fillIfPresent($call, 'staff_last_name', self::clean($payload['staff_last_name'] ?? null));
        $this->fillIfPresent($call, 'staff_phone', self::clean($payload['staff_phone'] ?? null));
        $staffName = trim(implode(' ', array_filter([
            $call->staff_first_name,
            $call->staff_last_name,
        ])));
        if ($staffName !== '') {
            $call->staff_name = $staffName;
        }

        if ($event === self::EVENT_RECORDING) {
            $this->fillIfPresent($call, 'recording_url', self::clean($payload['cdr_recording_url'] ?? null));
            $this->fillDate($call, 'recording_url_expires_at', $payload['cdr_recording_url_expires_at'] ?? null);
            $this->fillDate($call, 'recording_file_expires_at', $payload['cdr_recording_expire_at'] ?? null);
        }

        if ($event === self::EVENT_SUMMARY) {
            $summary = is_array($payload['summary'] ?? null) ? $payload['summary'] : [];
            $text = self::clean($payload['summary_text'] ?? ($summary['summary_text'] ?? null));
            if ($text !== null) {
                $call->summary_text = $text;
            }
            if (isset($summary['insights']) && is_array($summary['insights'])) {
                $call->summary_insights = $summary['insights'];
            }
        }

        $call->outcome = self::outcomeForDirection($this->resolveOutcome($call, $event), $call->direction);
    }

    private function resolveOutcome(SuperfoneCall $call, string $event): ?string
    {
        return self::resolveOutcomeValue(
            $call->outcome,
            $call->disposition,
            $event,
            $call->answered_at !== null,
            filled($call->recording_url) || filled($call->recording_path),
        );
    }

    /**
     * Map Superfone disposition / call evidence to our outcome.
     * Recording-available or an answer timestamp means answered even when
     * Superfone still reports a provisional disposition like ACTIVE.
     */
    public static function resolveOutcomeValue(
        ?string $currentOutcome,
        ?string $disposition,
        string $event,
        bool $hasAnsweredAt = false,
        bool $hasRecording = false,
    ): ?string {
        if ($event === self::EVENT_MISSED_CALL && $currentOutcome !== 'answered') {
            return 'missed';
        }

        $disposition = strtoupper(trim((string) $disposition));

        if (in_array($disposition, self::ANSWERED_DISPOSITIONS, true)) {
            return 'answered';
        }

        if (in_array($disposition, self::MISSED_DISPOSITIONS, true)) {
            return 'missed';
        }

        if ($disposition === '' || self::isProvisionalDisposition($disposition)) {
            if (self::evidenceShowsAnswered($event, $hasAnsweredAt, $hasRecording)) {
                return 'answered';
            }

            return $currentOutcome;
        }

        return 'other';
    }

    public static function evidenceShowsAnswered(
        string $event,
        bool $hasAnsweredAt = false,
        bool $hasRecording = false,
    ): bool {
        return $hasAnsweredAt
            || $hasRecording
            || $event === self::EVENT_RECORDING;
    }

    public function unmatch(SuperfoneCall $call): SuperfoneCall
    {
        return DB::transaction(function () use ($call) {
            app(WrapupFollowupCloseService::class)->releaseFromCurrentLink($call);
            $call->refresh();

            $call->lead_id = null;
            $call->lead_followup_id = null;
            $call->booking_id = null;
            $call->booking_followup_id = null;
            $call->manual_unmatched = true;
            $call->save();

            return $call->fresh();
        });
    }

    /**
     * A deleted lead can no longer keep its calls matched or wrapped.
     * Pre-rollout calls stay wrap-up not required.
     */
    public function releaseCallsAfterLeadDeleted(int $leadId): void
    {
        if ($leadId <= 0 || ! Schema::hasTable('superfone_calls')) {
            return;
        }

        SuperfoneCall::query()
            ->where('lead_id', $leadId)
            ->orderBy('id')
            ->get()
            ->each(fn (SuperfoneCall $call) => $this->releaseCallFromMissingLead($call));
    }

    /**
     * Repair calls whose lead row is gone or soft-deleted.
     */
    public function releaseCallsWithMissingLeads(): int
    {
        if (! Schema::hasTable('superfone_calls') || ! Schema::hasTable('leads')) {
            return 0;
        }

        $released = 0;
        SuperfoneCall::query()
            ->whereNotNull('lead_id')
            ->whereDoesntHave('lead')
            ->orderBy('id')
            ->get()
            ->each(function (SuperfoneCall $call) use (&$released) {
                $this->releaseCallFromMissingLead($call);
                $released++;
            });

        return $released;
    }

    private function releaseCallFromMissingLead(SuperfoneCall $call): void
    {
        $call->loadMissing('booking');
        $previousLeadId = $call->lead_id ? (int) $call->lead_id : null;
        $hasLiveBooking = (bool) $call->booking;

        $call->lead_id = null;
        $call->lead_followup_id = null;

        if (! $hasLiveBooking) {
            $call->booking_id = null;
            $call->booking_followup_id = null;
            $call->manual_unmatched = false;

            // Only reopen wrap-up when this call was already in the wrap-up set.
            if ($call->wrapup_required_at) {
                $call->wrapup_completed_at = null;
                $call->wrapup_completed_by = null;
                $call->wrapup_skip_reason = null;
                $call->wrapup_remarks = null;
                if (Schema::hasColumn('superfone_calls', 'wrapup_call_status')) {
                    $call->wrapup_call_status = null;
                }
            }
        }

        $call->save();

        if (! $hasLiveBooking && $call->wrapup_required_at && ! $call->employee_user_id) {
            app(CallWrapupService::class)->assignFallbackOwner($call);
            if ($call->isDirty('employee_user_id')) {
                $call->save();
            }
        }

        app(SuperfoneCallChangeLogService::class)->record(
            (int) $call->id,
            \Modules\LeadManagement\Entities\SuperfoneCallChangeLog::ACTION_UNMATCHED,
            translate('Call_unlinked'),
            [
                'from' => $previousLeadId ? 'Lead #'.$previousLeadId : null,
                'reason' => 'lead_deleted',
                'wrapup_reset' => ! $hasLiveBooking && $call->wrapup_required_at ? true : null,
            ]
        );
    }

    public function delete(SuperfoneCall $call, ?string $deletedBy = null): void
    {
        if ($call->trashed()) {
            return;
        }

        $call->deleted_by = $deletedBy;
        $call->save();
        $call->delete();

        app(SuperfoneCallChangeLogService::class)->record(
            (int) $call->id,
            \Modules\LeadManagement\Entities\SuperfoneCallChangeLog::ACTION_DELETED,
            translate('Call_moved_to_deleted_calls'),
            [],
            $deletedBy
        );

        AdminMenuCounts::forget();
    }

    /**
     * Soft-delete many calls. Returns how many were moved to deleted.
     *
     * @param  list<int|string>  $ids
     */
    public function deleteMany(array $ids, ?string $deletedBy = null): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id) => $id > 0)));
        if ($ids === []) {
            return 0;
        }

        $deleted = 0;
        $calls = SuperfoneCall::query()->whereIn('id', $ids)->orderBy('id')->get();
        foreach ($calls as $call) {
            if ($call->trashed()) {
                continue;
            }
            $this->delete($call, $deletedBy);
            $deleted++;
        }

        return $deleted;
    }

    public function restore(SuperfoneCall $call, ?string $restoredBy = null): SuperfoneCall
    {
        if (! $call->trashed()) {
            return $call;
        }

        $call->deleted_by = null;
        $call->restore();

        app(SuperfoneCallChangeLogService::class)->record(
            (int) $call->id,
            \Modules\LeadManagement\Entities\SuperfoneCallChangeLog::ACTION_RESTORED,
            translate('Call_restored_successfully'),
            [],
            $restoredBy
        );

        AdminMenuCounts::forget();

        return $call->fresh() ?? $call;
    }

    public function forceDelete(SuperfoneCall $call): void
    {
        DB::transaction(function () use ($call) {
            $this->deleteManagedLeadFollowup($call->lead_followup_id ? (int) $call->lead_followup_id : null);

            if ($call->booking_followup_id) {
                $followup = BookingFollowup::query()->find($call->booking_followup_id);
                if ($followup && ($followup->reason === 'Superfone call' || $this->remarksAreManaged($followup->remarks))) {
                    $followup->delete();
                }
            }

            $contacts = SuperfoneCallContact::query()
                ->where('superfone_call_id', $call->id)
                ->get(['id', 'attachment_disk', 'attachment_path']);

            $filesToDelete = [];
            foreach ($contacts as $contact) {
                $attachmentPath = trim((string) ($contact->attachment_path ?? ''));
                if ($attachmentPath === '') {
                    continue;
                }
                $filesToDelete[] = [
                    'disk' => (string) ($contact->attachment_disk ?: getDisk()),
                    'path' => StoragePathPrefix::apply('superfone-call-contacts/'.$attachmentPath),
                ];
            }

            $recordingPath = $call->recordingStoragePath();
            if ($recordingPath) {
                $filesToDelete[] = [
                    'disk' => $call->recordingDisk(),
                    'path' => $recordingPath,
                ];
            }

            SuperfoneCallContact::query()->where('superfone_call_id', $call->id)->delete();
            if (Schema::hasTable('superfone_call_change_logs')) {
                \Modules\LeadManagement\Entities\SuperfoneCallChangeLog::query()
                    ->where('superfone_call_id', $call->id)
                    ->delete();
            }
            $call->forceDelete();

            foreach ($filesToDelete as $file) {
                try {
                    Storage::disk($file['disk'])->delete($file['path']);
                } catch (\Throwable $e) {
                    Log::warning('Failed to delete Superfone call file', [
                        'disk' => $file['disk'],
                        'path' => $file['path'],
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        });

        AdminMenuCounts::forget();
    }

    private function matchLead(SuperfoneCall $call): void
    {
        if ($call->manual_unmatched) {
            return;
        }

        $call->load(['lead', 'booking']);
        if ($call->lead || $call->booking) {
            return;
        }

        // A later webhook may rematch only while the call still has no live lead or booking.
        if ($call->lead_id && ! $call->lead) {
            $call->lead_id = null;
            $call->lead_followup_id = null;
        }
        if ($call->booking_id && ! $call->booking) {
            $call->booking_id = null;
            $call->booking_followup_id = null;
        }

        if ($call->wrapup_completed_at && filled($call->wrapup_skip_reason)) {
            return;
        }

        $digits = (string) $call->customer_phone_digits;
        if (strlen($digits) < 8) {
            return;
        }

        $provider = $this->findProviderByDigits($digits);
        if ($provider) {
            // Registered provider calls stay unmatched until wrap-up. Staff choose
            // a booking, a customer lead, or not relevant / general enquiry.
            $call->provider_id = $provider->id;
            $call->called_party_type = LeadFollowup::CALLED_PARTY_PROVIDER;
            $call->lead_id = null;
            $call->booking_id = null;

            return;
        }

        $openStatus = app(LeadOpenStatusService::class);
        $leadMatches = $this->allLeadsByDigits($digits);
        $openLeads = $leadMatches
            ->filter(fn (Lead $lead) => $openStatus->isLeadOpen($lead))
            ->values();
        $openBookings = $openStatus->openBookingsForPhoneDigits($digits);
        $customer = $this->findUserByPhoneDigits($digits, CUSTOMER_USER_TYPES);
        $openCount = $openLeads->count() + $openBookings->count();

        // Auto-attach only when exactly one lead or booking is open.
        // Closed records, and any mix of two or more open records, wait for wrap-up.
        if ($openCount === 1 && $openLeads->count() === 1) {
            $lead = $openLeads->first();
            $call->lead_id = $lead->id;
            $call->called_party_type = in_array($lead->lead_type, [Lead::TYPE_PROVIDER, Lead::TYPE_FUTURE_PROVIDER], true)
                ? LeadFollowup::CALLED_PARTY_PROVIDER
                : LeadFollowup::CALLED_PARTY_CUSTOMER;
            if ($customer) {
                $call->customer_user_id = $customer->id;
            }

            return;
        }

        if ($openCount === 1 && $openBookings->count() === 1) {
            $booking = $openBookings->first();
            $call->booking_id = $booking->id;
            $call->called_party_type = LeadFollowup::CALLED_PARTY_CUSTOMER;
            if (! $call->customer_user_id && $booking->customer_id) {
                $call->customer_user_id = $booking->customer_id;
            } elseif ($customer) {
                $call->customer_user_id = $customer->id;
            }

            return;
        }

        if ($customer) {
            $call->customer_user_id = $customer->id;
            $call->called_party_type = LeadFollowup::CALLED_PARTY_CUSTOMER;
        }

        if ($openCount >= 2) {
            return;
        }

        $resolved = $openStatus->resolveInboundLead($leadMatches, $digits);
        $mintUnknown = ($resolved['action'] ?? null) === 'mint'
            && self::shouldMintUnknownLead(
                (bool) ($resolved['has_any_lead'] ?? false),
                ($resolved['has_any_booking'] ?? false) ? 1 : 0
            );

        // Auto-mint only for a true no-match number (staff may still create manually otherwise).
        if ($mintUnknown) {
            $created = $this->createUnknownLead($call);
            $call->lead_id = $created->id;
            $call->called_party_type = LeadFollowup::CALLED_PARTY_CUSTOMER;
            if ($customer) {
                $call->customer_user_id = $customer->id;
            }
        }
    }

    public static function shouldAutoAttachSingleOpenRecord(int $openLeadCount, int $openBookingCount): bool
    {
        return ($openLeadCount + $openBookingCount) === 1;
    }

    /**
     * Auto-mint an Unknown only when the phone has no lead history and no booking history.
     * Staff may still create via {@see createLeadFromCall()}.
     */
    public static function shouldMintUnknownLead(bool $hasAnyLead, int $bookingCount): bool
    {
        return LeadOpenStatusService::shouldCreateNewLead($hasAnyLead, $bookingCount > 0);
    }

    /**
     * @param  array{confirmed?: bool, link_reason?: ?string, save_alternate_phone?: bool, actor_user_id?: ?string}  $linkOptions
     */
    public function linkToLead(SuperfoneCall $call, Lead $lead, array $linkOptions = []): SuperfoneCall
    {
        $guard = app(CallLinkGuardService::class)->assertCanLinkLead($call, $lead, $linkOptions);
        $linkReason = trim((string) ($linkOptions['link_reason'] ?? ($guard['default_reason'] ?? '')));

        return DB::transaction(function () use ($call, $lead, $guard, $linkReason, $linkOptions) {
            // Staff override: linking to a non-responsive lead always reopens it.
            if ($lead->isNonResponsive()) {
                $lead = app(LeadOpenStatusService::class)->reopenNonResponsiveForInbound($lead, 'staff');
            }

            if ($call->lead_id && (int) $call->lead_id !== (int) $lead->id) {
                app(WrapupFollowupCloseService::class)->releaseFromCurrentLink($call);
                $call->refresh();
            } elseif ($call->booking_followup_id && ! $call->lead_id) {
                $this->deleteManagedBookingFollowup((int) $call->booking_followup_id);
                $call->booking_followup_id = null;
            }

            $call->manual_unmatched = false;
            $call->lead_id = $lead->id;
            $isProviderCall = (bool) $call->provider_id
                || $linkReason === CallLinkGuardService::REASON_PROVIDER_FOR_CUSTOMER
                || ($guard['suggested_called_party_type'] ?? null) === LeadFollowup::CALLED_PARTY_PROVIDER;

            if ($isProviderCall) {
                $call->called_party_type = LeadFollowup::CALLED_PARTY_PROVIDER;
            } else {
                $call->called_party_type = in_array($lead->lead_type, [Lead::TYPE_PROVIDER, Lead::TYPE_FUTURE_PROVIDER], true)
                    ? LeadFollowup::CALLED_PARTY_PROVIDER
                    : LeadFollowup::CALLED_PARTY_CUSTOMER;
            }

            if (! $isProviderCall) {
                $digits = self::lastTenDigits($lead->phone_number);
                if (! $call->customer_user_id && strlen($digits) >= 8) {
                    $customer = $this->findUserByPhoneDigits($digits, CUSTOMER_USER_TYPES);
                    if ($customer) {
                        $call->customer_user_id = $customer->id;
                    }
                }
            }

            if ($linkReason === CallLinkGuardService::REASON_ALTERNATE_PHONE && ! empty($linkOptions['save_alternate_phone'])) {
                app(CallLinkGuardService::class)->maybeSaveAlternatePhoneForLead(
                    $call,
                    $lead,
                    isset($linkOptions['actor_user_id']) ? (string) $linkOptions['actor_user_id'] : null
                );
            }

            $call->booking_id = null;
            $call->save();
            $this->attachBookingIfSingle($call);
            $call->save();
            app(LeadFollowupService::class)->clearPendingFollowupIfClosed($lead->fresh() ?? $lead);
            $this->syncFollowup($call);
            $this->syncBookingFollowup($call);
            app(LeadProgressService::class)->recordTriedProviderFromCall($call->fresh() ?? $call);

            return $call->fresh();
        });
    }

    /**
     * Staff override: mint a fresh Unknown for this call and attach it
     * (even when an open / reopened lead already exists).
     */
    public function createLeadFromCall(SuperfoneCall $call): SuperfoneCall
    {
        $digits = (string) ($call->customer_phone_digits ?: '');
        if ($call->provider_id || (strlen($digits) >= 8 && $this->findProviderByDigits($digits))) {
            throw new \InvalidArgumentException('This number belongs to a registered provider. Link a booking or customer lead, or mark the call not relevant.');
        }

        return DB::transaction(function () use ($call) {
            $created = $this->createUnknownLead($call, 'Created by staff from a Superfone call (new enquiry).');

            return $this->linkToLead($call->fresh() ?? $call, $created);
        });
    }

    public function matchParty(SuperfoneCall $call): void
    {
        $this->matchLead($call);
    }

    /**
     * @param  array{confirmed?: bool, link_reason?: ?string, save_alternate_phone?: bool, actor_user_id?: ?string}  $linkOptions
     */
    public function linkToBooking(SuperfoneCall $call, string $bookingId, array $linkOptions = []): SuperfoneCall
    {
        $booking = Booking::query()->find($bookingId);
        if (! $booking) {
            throw new \InvalidArgumentException('Booking was not found.');
        }

        $guard = app(CallLinkGuardService::class)->assertCanLinkBooking($call, $booking, $linkOptions);
        $linkReason = trim((string) ($linkOptions['link_reason'] ?? ($guard['default_reason'] ?? '')));

        return DB::transaction(function () use ($call, $booking, $guard, $linkReason, $linkOptions) {
            $bookingChanged = $call->booking_id && (string) $call->booking_id !== (string) $booking->id;
            $leadWillDrop = $call->lead_id && ! $this->leadMatchesBooking((int) $call->lead_id, $booking);
            if ($bookingChanged || $leadWillDrop) {
                app(WrapupFollowupCloseService::class)->releaseFromCurrentLink($call);
                $call->refresh();
            }

            if ($leadWillDrop) {
                $call->lead_id = null;
                $call->lead_followup_id = null;
            }

            $call->manual_unmatched = false;
            $call->booking_id = $booking->id;

            $isProviderCall = (bool) $call->provider_id
                || $linkReason === CallLinkGuardService::REASON_PROVIDER_FOR_CUSTOMER
                || ($guard['suggested_called_party_type'] ?? null) === BookingFollowup::CALLED_PARTY_PROVIDER;
            if ($isProviderCall) {
                $call->called_party_type = BookingFollowup::CALLED_PARTY_PROVIDER;
            } elseif (! $call->customer_user_id) {
                $call->customer_user_id = $booking->customer_id;
            }

            if ($linkReason === CallLinkGuardService::REASON_ALTERNATE_PHONE && ! empty($linkOptions['save_alternate_phone'])) {
                app(CallLinkGuardService::class)->maybeSaveAlternatePhoneForBooking(
                    $call,
                    $booking,
                    isset($linkOptions['actor_user_id']) ? (string) $linkOptions['actor_user_id'] : null
                );
            }

            $call->save();
            $this->syncBookingFollowup($call);

            return $call->fresh();
        });
    }

    public function openBookings(SuperfoneCall $call): Collection
    {
        $customerId = $call->customer_user_id;
        if (! $customerId && $call->lead) {
            $digits = self::lastTenDigits($call->lead->phone_number);
            if (strlen($digits) >= 8) {
                $customerId = $this->findUserByPhoneDigits($digits, CUSTOMER_USER_TYPES)?->id;
            }
        }

        if (! $customerId) {
            return collect();
        }

        return $this->openBookingsForCustomer((string) $customerId);
    }

    /**
     * Leads and bookings matching this call's phone (plus relevant customer leads for provider calls).
     * Open records are always included. Closed records are included only when staff are choosing a link.
     *
     * @return array{leads: Collection, bookings: Collection}
     */
    public function existingLinks(SuperfoneCall $call, bool $includeClosed = false): array
    {
        $digits = (string) $call->customer_phone_digits;
        $openStatus = app(LeadOpenStatusService::class);
        $leads = collect();
        if (strlen($digits) >= 8) {
            $leads = $this->leadsByDigits($digits, openOnly: true);
            if ($includeClosed) {
                $closedLeads = $this->leadsByDigits($digits, openOnly: false, limit: 24)
                    ->filter(fn (Lead $lead) => ! $openStatus->isLeadOpen($lead))
                    ->values();
                $leads = $leads->concat($closedLeads)->unique('id')->take(12)->values();
            }
        }

        $providerId = $call->provider_id;
        if (! $providerId && strlen($digits) >= 8) {
            $providerId = $this->findProviderByDigits($digits)?->id;
        }

        if ($providerId) {
            $leads = $leads
                ->reject(fn (Lead $lead) => in_array($lead->lead_type, [Lead::TYPE_PROVIDER, Lead::TYPE_FUTURE_PROVIDER], true))
                ->values();
        }

        $customerId = strlen($digits) >= 8
            ? $this->findUserByPhoneDigits($digits, CUSTOMER_USER_TYPES)?->id
            : ($providerId ? null : $call->customer_user_id);

        if ($providerId) {
            $providerLeads = app(CallLinkGuardService::class)->relevantCustomerLeadsForProvider($call);
            if ($providerLeads->isNotEmpty()) {
                $leads = $leads->merge($providerLeads)->unique('id')->take(12)->values();
            }
        }

        $bookings = collect();
        if ($customerId) {
            $bookings = $bookings->merge($this->bookingsDetailed('customer_id', (string) $customerId, openOnly: true));
            if ($includeClosed) {
                $bookings = $bookings->merge($this->bookingsDetailed('customer_id', (string) $customerId, openOnly: false, closedOnly: true));
            }
        }
        if ($providerId) {
            $bookings = $bookings->merge($this->bookingsDetailed('provider_id', (string) $providerId, openOnly: true));
            if ($includeClosed) {
                $bookings = $bookings->merge($this->bookingsDetailed('provider_id', (string) $providerId, openOnly: false, closedOnly: true));
            }
        }
        if (strlen($digits) >= 8) {
            $bookings = $bookings->merge($this->bookingsByAddressDigits($digits, openOnly: true));
            if ($includeClosed) {
                $bookings = $bookings->merge($this->bookingsByAddressDigits($digits, openOnly: false, closedOnly: true));
            }
        }

        $closedStatuses = Booking::CLOSED_STATUSES_FOR_INBOUND_LEAD_MATCH;

        return [
            'leads' => $leads,
            'bookings' => $bookings->unique('id')
                ->sort(function (Booking $a, Booking $b) use ($closedStatuses) {
                    $aClosed = in_array((string) $a->booking_status, $closedStatuses, true) ? 1 : 0;
                    $bClosed = in_array((string) $b->booking_status, $closedStatuses, true) ? 1 : 0;
                    if ($aClosed !== $bClosed) {
                        return $aClosed <=> $bClosed;
                    }

                    return ($b->created_at?->timestamp ?? 0) <=> ($a->created_at?->timestamp ?? 0);
                })
                ->take(12)
                ->values(),
        ];
    }

    private function openLeadsByDigits(string $digits): Collection
    {
        return $this->leadsByDigits($digits, openOnly: true);
    }

    private function leadsByDigits(string $digits, bool $openOnly = true, int $limit = 12): Collection
    {
        $keys = $this->phoneKeysIncludingAlternates($digits);
        $query = Lead::query()
            ->with('source:id,name')
            ->where('lead_type', '!=', Lead::TYPE_INVALID)
            ->where(function ($outer) use ($keys) {
                foreach ($keys as $key) {
                    $outer->orWhere(function ($inner) use ($key) {
                        $this->wherePhoneEndsWith($inner, 'phone_number', $key);
                    });
                }
            })
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit($limit);
        if ($openOnly) {
            app(LeadOpenStatusService::class)->restrictQueryToOpenLeads($query);
        }

        return $query->get([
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
    }

    private function leadMatchesBooking(int $leadId, Booking $booking): bool
    {
        if ($booking->lead_id && (int) $booking->lead_id === $leadId) {
            return true;
        }

        $lead = Lead::query()->find($leadId, ['id', 'phone_number']);
        $leadDigits = $lead ? PartyPhoneDirectory::normalizeDigits($lead->phone_number) : null;
        if ($leadDigits === null || ! $booking->customer_id) {
            return false;
        }

        $customerPhones = app(PartyPhoneDirectory::class)->phonesForOwner(
            PartyAlternatePhone::OWNER_CUSTOMER,
            (string) $booking->customer_id
        );

        return in_array($leadDigits, $customerPhones, true);
    }

    private function deleteManagedBookingFollowup(?int $followupId): void
    {
        if (! $followupId) {
            return;
        }

        $followup = BookingFollowup::query()->find($followupId);
        if ($followup && ($followup->reason === 'Superfone call' || $this->remarksAreManaged($followup->remarks))) {
            $followup->delete();
        }
    }

    private function openBookingsDetailed(string $column, string $id): Collection
    {
        return $this->bookingsDetailed($column, $id, openOnly: true);
    }

    private function bookingsDetailed(string $column, string $id, bool $openOnly = true, bool $closedOnly = false): Collection
    {
        $query = Booking::query()
            ->with([
                'customer:id,first_name,last_name,phone',
                'provider:id,company_name,contact_person_name',
                'service_address:id,contact_person_number',
                'lead:id,phone_number',
                'category:id,name',
                'subCategory:id,name',
            ])
            ->where($column, $id)
            ->orderByDesc('created_at')
            ->limit(12);
        if ($openOnly) {
            $query->whereNotIn('booking_status', Booking::CLOSED_STATUSES_FOR_INBOUND_LEAD_MATCH);
        } elseif ($closedOnly) {
            $query->whereIn('booking_status', Booking::CLOSED_STATUSES_FOR_INBOUND_LEAD_MATCH);
        }

        return $query->get([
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
    }

    private function openBookingsByAddressDigits(string $digits): Collection
    {
        return $this->bookingsByAddressDigits($digits, openOnly: true);
    }

    private function bookingsByAddressDigits(string $digits, bool $openOnly = true, bool $closedOnly = false): Collection
    {
        $query = Booking::query()
            ->with([
                'customer:id,first_name,last_name,phone',
                'provider:id,company_name,contact_person_name',
                'service_address:id,contact_person_number',
                'lead:id,phone_number',
                'category:id,name',
                'subCategory:id,name',
            ])
            ->whereHas('service_address', function (\Illuminate\Database\Eloquent\Builder $address) use ($digits) {
                $this->wherePhoneEndsWith($address, 'contact_person_number', $digits);
            })
            ->orderByDesc('created_at')
            ->limit(12);
        if ($openOnly) {
            $query->whereNotIn('booking_status', Booking::CLOSED_STATUSES_FOR_INBOUND_LEAD_MATCH);
        } elseif ($closedOnly) {
            $query->whereIn('booking_status', Booking::CLOSED_STATUSES_FOR_INBOUND_LEAD_MATCH);
        }

        return $query->get([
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
    }

    private function createUnknownLead(SuperfoneCall $call, ?string $remarks = null): Lead
    {
        $note = $remarks ?: 'Created from an unmatched Superfone call.';
        $createdBy = $call->employee_user_id
            ? (string) $call->employee_user_id
            : (Auth::id() ? (string) Auth::id() : null);
        $lead = Lead::query()->create([
            'name' => 'Unknown',
            'phone_number' => $call->customer_phone ?: $call->customer_phone_digits,
            'source_id' => Source::ensureSuperfoneSource()->id,
            'lead_type' => Lead::TYPE_UNKNOWN,
            'date_time_of_lead_received' => $call->started_at ?? now(),
            'remarks' => $note,
            'next_followup_at' => app(LeadFollowupService::class)->defaultNextFollowupAt(),
            'created_by' => $createdBy,
        ]);

        LeadChangeLog::query()->create([
            'lead_id' => $lead->id,
            'changed_by' => $createdBy,
            'changes' => [
                'lead_added' => [
                    'label' => 'Lead_Added',
                    'old' => '—',
                    'new' => $note,
                ],
            ],
        ]);

        $this->createdLead = $lead;

        return $lead;
    }

    private function notifyMissedCall(SuperfoneCall $call): void
    {
        if (! function_exists('admin_inbox_notify_all')) {
            return;
        }

        $who = $call->customer_phone ?: $call->customer_phone_digits ?: translate('Unknown');
        $body = implode(' · ', array_filter([
            $call->directionLabel(),
            $who,
            $call->staff_name,
        ]));

        try {
            admin_inbox_notify_all(
                UserNotification::TYPE_MISSED_CALL,
                translate('Missed_call'),
                $body,
                route('admin.calls.show', $call),
                'superfone_call_missed',
                (string) $call->id,
            );
        } catch (\Throwable $e) {
            Log::warning('Superfone missed call notification failed', [
                'call_id' => $call->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function notifyCreatedLead(): void
    {
        $lead = $this->createdLead;
        $this->createdLead = null;
        if (! $lead || ! function_exists('admin_inbox_notify_lead_created')) {
            return;
        }

        try {
            admin_inbox_notify_lead_created($lead);
        } catch (\Throwable $e) {
            Log::warning('Superfone unknown lead notification failed', [
                'lead_id' => $lead->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Link a stored call that arrived before unknown-lead creation existed.
     */
    public function linkUnmatchedCall(SuperfoneCall $call): SuperfoneCall
    {
        $call->loadMissing(['lead', 'booking']);
        if ($call->lead || $call->booking) {
            return $call;
        }

        $this->createdLead = null;
        $fresh = DB::transaction(function () use ($call) {
            $this->matchLead($call);
            $call->save();
            $this->syncFollowup($call);
            $this->syncBookingFollowup($call);

            return $call->fresh();
        });
        $this->notifyCreatedLead();

        return $fresh;
    }

    private function findProviderByDigits(string $digits): ?Provider
    {
        $user = $this->findUserByPhoneDigits($digits, PROVIDER_USER_TYPES);
        if ($user) {
            $provider = $user->provider;
            if (! $provider && ! empty($user->provider_id)) {
                $provider = Provider::query()->find($user->provider_id);
            }
            if (! $provider && $user->serviceman?->provider_id) {
                $provider = Provider::query()->find($user->serviceman->provider_id);
            }
            if ($provider) {
                return $provider;
            }
        }

        $provider = Provider::query()
            ->where(function ($query) use ($digits) {
                $this->wherePhoneEndsWith($query, 'company_phone', $digits);
                $query->orWhere(function ($inner) use ($digits) {
                    $this->wherePhoneEndsWith($inner, 'contact_person_phone', $digits);
                });
            })
            ->first();
        if ($provider) {
            return $provider;
        }

        $owner = app(PartyPhoneDirectory::class)->findOwner($digits);
        if ($owner && $owner['owner_type'] === PartyAlternatePhone::OWNER_PROVIDER) {
            return Provider::query()->find($owner['owner_id']);
        }

        return null;
    }

    private function allLeadsByDigits(string $digits): Collection
    {
        $keys = $this->phoneKeysIncludingAlternates($digits);
        $leadQuery = Lead::query()
            ->where(function ($outer) use ($keys) {
                foreach ($keys as $key) {
                    $outer->orWhere(function ($inner) use ($key) {
                        $this->wherePhoneEndsWith($inner, 'phone_number', $key);
                    });
                }
            })
            ->orderByDesc('updated_at')
            ->orderByDesc('id');

        return $leadQuery->get();
    }

    private function findUserByPhoneDigits(string $digits, array $userTypes): ?User
    {
        $query = User::query()->whereIn('user_type', $userTypes);
        $this->wherePhoneEndsWith($query, 'phone', $digits);
        $user = $query->first();
        if ($user) {
            return $user;
        }

        $owner = app(PartyPhoneDirectory::class)->findOwner($digits);
        if (! $owner) {
            return null;
        }

        if (in_array(CUSTOMER_USER_TYPES[0], $userTypes, true)
            && $owner['owner_type'] === PartyAlternatePhone::OWNER_CUSTOMER
        ) {
            return User::query()->find($owner['owner_id']);
        }

        if ($owner['owner_type'] === PartyAlternatePhone::OWNER_PROVIDER
            && count(array_intersect($userTypes, PROVIDER_USER_TYPES)) > 0
        ) {
            $provider = Provider::query()->with('owner')->find($owner['owner_id']);

            return $provider?->owner ?: $provider?->user;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function phoneKeysIncludingAlternates(string $digits): array
    {
        $keys = [$digits];
        $directory = app(PartyPhoneDirectory::class);
        $owner = $directory->findOwner($digits);
        if ($owner) {
            $keys = array_merge($keys, $directory->phonesForOwner($owner['owner_type'], $owner['owner_id']));
        }

        return array_values(array_unique($keys));
    }

    private function wherePhoneEndsWith($query, string $column, string $digits): void
    {
        $query->where(function ($inner) use ($column, $digits) {
            if (DB::connection()->getDriverName() === 'mysql') {
                $inner->whereRaw(
                    "RIGHT(REGEXP_REPLACE(COALESCE({$column}, ''), '[^0-9]', ''), ?) = ?",
                    [strlen($digits), $digits]
                );

                return;
            }

            $inner->where($column, $digits)->orWhere($column, 'like', '%'.$digits);
        });
    }

    private function openBookingsForCustomer(string $customerId): Collection
    {
        return Booking::query()
            ->where('customer_id', $customerId)
            ->whereNotIn('booking_status', Booking::CLOSED_STATUSES_FOR_INBOUND_LEAD_MATCH)
            ->orderByDesc('created_at')
            ->get(['id', 'readable_id', 'booking_status', 'customer_id']);
    }

    private function attachBookingIfSingle(SuperfoneCall $call): void
    {
        if ($call->booking_id || ($call->provider_id && ! $call->lead_id && ! $call->customer_user_id)) {
            return;
        }

        $open = $this->openBookings($call);
        if ($open->count() === 1) {
            $call->booking_id = $open->first()->id;
            if (! $call->customer_user_id) {
                $call->customer_user_id = $open->first()->customer_id;
            }
        }
    }

    private function syncBookingFollowup(SuperfoneCall $call): void
    {
        if (! $call->booking_id) {
            return;
        }

        $call->loadMissing('provider');
        $remarks = $this->buildRemarks($call);
        $providerName = trim((string) ($call->provider?->company_name ?: $call->provider?->contact_person_name));
        $isProviderCall = (bool) $call->provider_id || $call->called_party_type === BookingFollowup::CALLED_PARTY_PROVIDER;
        $party = $isProviderCall ? BookingFollowup::CALLED_PARTY_PROVIDER : BookingFollowup::CALLED_PARTY_CUSTOMER;
        $when = $call->ended_at ?? $call->started_at ?? now();
        $attributes = [
            'booking_id' => $call->booking_id,
            'date' => $when,
            'followup_at' => $when,
            'reason' => 'Superfone call',
            'remarks' => $remarks,
            'for' => $isProviderCall ? 'provider' : 'customer',
            'status' => 'completed',
            'contact_channel' => BookingFollowup::CHANNEL_CALL,
            'called_party_type' => $party,
            'called_name' => $providerName !== '' ? $providerName : null,
            'called_number' => $call->customer_phone,
            'called_provider_id' => $call->provider_id,
            'recording_summary' => $call->summary_text,
        ];

        if ($call->hasRecording()) {
            $attributes['recording_path'] = $call->recording_path;
            $attributes['recording_disk'] = $call->recordingDisk();
            $attributes['recording_mime'] = $call->recording_mime;
            $attributes['recording_original_name'] = $call->recording_original_name;
        }

        try {
            $followup = $call->booking_followup_id
                ? BookingFollowup::query()->find($call->booking_followup_id)
                : null;
            if ($followup) {
                $followup->update($attributes);
            } else {
                $followup = BookingFollowup::query()->create($attributes);
                $call->booking_followup_id = $followup->id;
                $call->save();
            }
        } catch (\Throwable $e) {
            Log::warning('Superfone booking follow-up was not saved', [
                'call_id' => $call->id,
                'booking_id' => $call->booking_id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function assignEmployee(SuperfoneCall $call): void
    {
        $this->matchEmployee($call);
        if (! $call->employee_user_id) {
            app(CallWrapupService::class)->assignFallbackOwner($call);
        }
    }

    private function matchEmployee(SuperfoneCall $call): void
    {
        if ($call->employee_user_id) {
            return;
        }

        $user = null;
        if (! empty($call->staff_phone)) {
            $user = User::findByContactPhoneScoped($call->staff_phone, ADMIN_USER_TYPES);
            $staffDigits = self::lastTenDigits($call->staff_phone);
            if (! $user && strlen($staffDigits) >= 10 && DB::connection()->getDriverName() === 'mysql') {
                $user = User::query()
                    ->whereIn('user_type', ADMIN_USER_TYPES)
                    ->whereRaw(
                        "RIGHT(REGEXP_REPLACE(COALESCE(phone, ''), '[^0-9]', ''), 10) = ?",
                        [$staffDigits]
                    )
                    ->first();
            }
        }

        if (! $user) {
            $user = $this->findEmployeeByStaffName($call);
        }

        if (! $user) {
            return;
        }

        $call->employee_user_id = (string) $user->id;
        if (empty($call->staff_name)) {
            $call->staff_name = trim($user->first_name.' '.$user->last_name) ?: null;
        }
    }

    private function findEmployeeByStaffName(SuperfoneCall $call): ?User
    {
        $wanted = CallWrapupService::normalizeStaffName(
            $call->staff_name ?: trim(($call->staff_first_name ?? '').' '.($call->staff_last_name ?? ''))
        );
        if ($wanted === '') {
            return null;
        }

        $employees = User::query()
            ->whereIn('user_type', ADMIN_USER_TYPES)
            ->get(['id', 'first_name', 'last_name']);

        $fullMatches = $employees->filter(function (User $user) use ($wanted) {
            return CallWrapupService::normalizeStaffName(trim($user->first_name.' '.$user->last_name)) === $wanted;
        })->values();
        if ($fullMatches->count() === 1) {
            return $fullMatches->first();
        }

        $firstMatches = $employees->filter(function (User $user) use ($wanted) {
            return CallWrapupService::normalizeStaffName((string) $user->first_name) === $wanted;
        })->values();

        return $firstMatches->count() === 1 ? $firstMatches->first() : null;
    }

    private function syncFollowup(SuperfoneCall $call): void
    {
        if (! $call->lead_id) {
            return;
        }

        $lead = Lead::query()->find($call->lead_id);
        if (! $lead) {
            return;
        }

        $followup = $call->lead_followup_id
            ? LeadFollowup::query()->find($call->lead_followup_id)
            : null;

        $call->loadMissing('provider');
        $providerName = trim((string) ($call->provider?->company_name ?: $call->provider?->contact_person_name));
        $remarks = $this->buildRemarks($call);
        $attributes = [
            'lead_id' => $lead->id,
            'followup_at' => $call->ended_at ?? $call->started_at ?? now(),
            'contact_channel' => LeadFollowup::CHANNEL_CALL,
            'followup_status' => LeadFollowup::STATUS_TAKEN,
            'called_party_type' => $call->provider_id
                ? LeadFollowup::CALLED_PARTY_PROVIDER
                : ($call->called_party_type ?: LeadFollowup::CALLED_PARTY_CUSTOMER),
            'called_name' => $providerName !== '' ? $providerName : $lead->name,
            'called_number' => $call->customer_phone ?: $lead->phone_number,
            'called_provider_id' => $call->provider_id,
            'recording_summary' => $call->summary_text,
        ];

        if ($call->hasRecording()) {
            $attributes['recording_path'] = $call->recording_path;
            $attributes['recording_disk'] = $call->recordingDisk();
            $attributes['recording_mime'] = $call->recording_mime;
            $attributes['recording_original_name'] = $call->recording_original_name;
        }

        $takenAt = $attributes['followup_at'] instanceof Carbon
            ? $attributes['followup_at']
            : Carbon::parse($attributes['followup_at']);
        $leadIsOpen = app(LeadOpenStatusService::class)->isLeadOpen($lead);
        $followupService = app(LeadFollowupService::class);
        if (! $leadIsOpen) {
            $followupService->clearPendingFollowupIfClosed($lead, false);
        }

        if (! $followup) {
            $followup = LeadFollowup::query()->create(array_merge($attributes, [
                'due_followup_at' => $followupService->dueFollowupAtForCallSync($lead, $takenAt, $leadIsOpen),
                'remarks' => $remarks,
                'created_by' => $call->employee_user_id,
            ]));
            $call->lead_followup_id = $followup->id;
            $call->save();

            $changeLogs = app(LeadChangeLogService::class);
            $dueAt = $followup->due_followup_at;
            $actor = $call->employee_user_id ? (string) $call->employee_user_id : null;
            $changeLogs->recordFollowupMissedIfPast((int) $lead->id, $dueAt, $takenAt, $actor);
            $changeLogs->recordFollowupTaken((int) $lead->id, $dueAt, $takenAt, null, $actor);
        } else {
            if ($this->remarksAreManaged($followup->remarks)) {
                $attributes['remarks'] = $remarks;
            }
            if (! $followup->due_followup_at) {
                $attributes['due_followup_at'] = $followupService->dueFollowupAtForCallSync($lead, $takenAt, $leadIsOpen);
            } elseif (! $leadIsOpen && $followup->due_followup_at->lt($takenAt)) {
                // Closed-lead syncs must not keep a stale overdue due from before the lead closed.
                $attributes['due_followup_at'] = $takenAt;
            }
            $followup->update($attributes);
        }

        $leadUpdates = [];
        if ($leadIsOpen && in_array($call->outcome, ['missed', 'unanswered'], true) && $lead->next_followup_at === null) {
            $leadUpdates['next_followup_at'] = now();
        }
        if (($lead->handled_by === null || $lead->handled_by === '') && $call->employee_user_id) {
            $leadUpdates['handled_by'] = $call->employee_user_id;
        }
        if ($leadUpdates !== []) {
            $lead->update($leadUpdates);
        }
    }

    private function buildRemarks(SuperfoneCall $call): string
    {
        $direction = match ($call->direction) {
            'INBOUND' => 'inbound',
            'OUTBOUND' => 'outbound',
            default => '',
        };
        $lines = [trim('Superfone '.$direction.' call')];

        if ($call->outcome === 'answered') {
            $lines[] = 'Answered'.($call->duration_seconds !== null ? ' · '.$call->durationLabel() : '');
        } elseif ($call->outcome === 'unanswered') {
            $lines[] = 'Unanswered'.($call->disposition ? ' · '.$call->disposition : '');
        } elseif ($call->outcome === 'missed') {
            $lines[] = 'Missed'.($call->disposition ? ' · '.$call->disposition : '');
        } elseif ($call->disposition && ! self::isProvisionalDisposition($call->disposition)) {
            $lines[] = $call->disposition;
        }

        if ($call->staff_name) {
            $lines[] = 'Agent: '.$call->staff_name;
        }

        $call->loadMissing('provider');
        $providerName = trim((string) ($call->provider?->company_name ?: $call->provider?->contact_person_name));
        if ($providerName !== '') {
            $lines[] = 'Provider: '.$providerName;
        }

        if (trim((string) $call->summary_text) !== '') {
            $lines[] = '';
            $lines[] = trim((string) $call->summary_text);
        }

        return implode("\n", $lines);
    }

    private function deleteManagedLeadFollowup(?int $followupId): void
    {
        if (! $followupId) {
            return;
        }

        $followup = LeadFollowup::query()->find($followupId);
        if (! $followup || ! $this->remarksAreManaged($followup->remarks)) {
            return;
        }

        $leadId = (int) $followup->lead_id;
        $dueAt = $followup->due_followup_at;
        $takenAt = $followup->followup_at;
        $followup->delete();

        app(LeadChangeLogService::class)->removeFollowupTakenEvents($leadId, $dueAt, $takenAt);
    }

    private function remarksAreManaged(?string $remarks): bool
    {
        $remarks = trim((string) $remarks);

        return CallWrapupService::remarksAreAutoOnly($remarks);
    }

    private function shouldDownloadRecording(SuperfoneCall $call): bool
    {
        return ! $call->hasRecording() && ! empty($call->recording_url);
    }

    private function fillIfPresent(SuperfoneCall $call, string $attribute, mixed $value): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $call->{$attribute} = $value;
    }

    /**
     * Superfone CDR times are absolute instants (usually `...Z`). Store the IST wall clock
     * so the calls list matches India Standard Time, the same way other admin timestamps are kept.
     */
    public static function parseSuperfoneInstant(mixed $value): ?Carbon
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->timezone(self::DISPLAY_TIMEZONE);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $payloads
     */
    public static function instantFromPayloads(array $payloads, string $key): ?Carbon
    {
        foreach (array_reverse($payloads) as $payload) {
            if (! is_array($payload) || ! array_key_exists($key, $payload)) {
                continue;
            }

            $parsed = self::parseSuperfoneInstant($payload[$key]);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        return null;
    }

    private function fillDate(SuperfoneCall $call, string $attribute, mixed $value): void
    {
        $parsed = self::parseSuperfoneInstant($value);
        if ($parsed === null) {
            return;
        }

        $call->{$attribute} = $parsed;
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        return max(0, (int) $value);
    }

    private function extensionFor(string $mime, string $url): string
    {
        $fromMime = match ($mime) {
            'audio/mpeg', 'audio/mp3' => 'mp3',
            'audio/wav', 'audio/x-wav', 'audio/wave' => 'wav',
            'audio/mp4', 'audio/m4a', 'audio/x-m4a' => 'm4a',
            'audio/ogg' => 'ogg',
            'video/mp4' => 'mp4',
            default => null,
        };

        if ($fromMime) {
            return $fromMime;
        }

        $path = parse_url($url, PHP_URL_PATH);
        $ext = strtolower(pathinfo(is_string($path) ? $path : '', PATHINFO_EXTENSION));

        return in_array($ext, ['mp3', 'wav', 'm4a', 'ogg', 'mp4'], true) ? $ext : 'mp3';
    }

    private static function clean(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
