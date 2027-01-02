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
use Modules\AdminModule\Entities\PeopleLeaveRequest;
use Modules\AdminModule\Entities\StaffPresencePeriod;
use Modules\AdminModule\Services\EmployeeShiftService;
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

    public const LOCK_SNOOZE_MINUTES = 5;

    public const LOCK_SNOOZE_LIMIT = 1;

    public const LOCK_SNOOZE_MAX_MINUTES = 10;

    public const LOCK_SNOOZE_CONCURRENT_DEFAULT = 2;

    public const LOCK_SNOOZE_SETTINGS_TYPE = 'call_wrapup_setup';

    public const LOCK_SNOOZE_MINUTES_KEY = 'call_wrapup_snooze_minutes';

    public const LOCK_SNOOZE_CONCURRENT_KEY = 'call_wrapup_max_concurrent_snooze';

    public const LOCK_SNOOZE_MINUTES_MIN = 1;

    public const LOCK_SNOOZE_MINUTES_MAX = 30;

    public const LOCK_SNOOZE_CONCURRENT_MIN = 1;

    public const LOCK_SNOOZE_CONCURRENT_MAX = 10;

    public const SKIP_DETAILS_MIN = 8;

    public const SKIP_DETAILS_MIN_CONFIRM = 20;

    public const SKIP_BLOCK_ANSWERED_SECONDS = 30;

    public const SKIP_CONFIRM_ANSWERED_SECONDS = 45;

    public const SKIP_AUDIT_HIGH_24H_COUNT = 3;

    public const SKIP_AUDIT_HIGH_7D_RATE_PCT = 25;

    public const SKIP_AUDIT_HIGH_7D_MIN_SKIPS = 3;

    public const SKIP_AUDIT_HIGH_7D_MIN_WRAPPED = 8;

    /** @var list<string> */
    public const SKIP_DISALLOWED_KNOWN_PARTY_REASONS = [
        'Wrong number',
        'Spam / telemarketing',
    ];

    public const CALL_STATUS_CONNECTED = 'connected';

    public const CALL_STATUS_NO_ANSWER = 'no_answer';

    public const CALL_STATUS_NOT_CONNECTED = 'not_connected';

    public const CALL_STATUS_SWITCHED_OFF = 'switched_off';

    public const CALL_STATUS_BUSY = 'busy';

    public const CALL_STATUS_DISCONNECTED_EARLY = 'disconnected_early';

    public const CALL_STATUS_CONNECTED_LOCK_SECONDS = 25;

    /** @var list<string> */
    public const NOT_RELEVANT_REASONS = [
        'Wrong number',
        'Spam / telemarketing',
        'Personal / internal call',
        'Duplicate / test call',
        'General enquiry (not a lead or booking)',
        'Provider app help',
        'Provider general enquiry',
        'Other',
    ];

    /**
     * Structured call outcome statuses employees can choose inside Current call wrap-up.
     *
     * @return array<string, array{
     *     key: string,
     *     label: string,
     *     short_label: string,
     *     icon: string,
     *     tone: string,
     *     requires_remarks: bool,
     *     default_remark: string,
     *     default_followup_reason: string
     * }>
     */
    public static function callStatusCatalog(): array
    {
        return [
            self::CALL_STATUS_CONNECTED => [
                'key' => self::CALL_STATUS_CONNECTED,
                'label' => 'Spoke / Connected',
                'short_label' => 'Spoke',
                'icon' => 'phone_in_talk',
                'tone' => 'ok',
                'requires_remarks' => true,
                'default_remark' => '',
                'default_followup_reason' => '',
            ],
            self::CALL_STATUS_NO_ANSWER => [
                'key' => self::CALL_STATUS_NO_ANSWER,
                'label' => 'No answer (Ringing)',
                'short_label' => 'No answer',
                'icon' => 'phone_missed',
                'tone' => 'warn',
                'requires_remarks' => false,
                'default_remark' => 'Call rang — customer did not answer.',
                'default_followup_reason' => 'Retry call — customer did not answer',
            ],
            self::CALL_STATUS_NOT_CONNECTED => [
                'key' => self::CALL_STATUS_NOT_CONNECTED,
                'label' => 'Call not connected',
                'short_label' => 'Not connected',
                'icon' => 'phone_disabled',
                'tone' => 'warn',
                'requires_remarks' => false,
                'default_remark' => 'Call did not connect (network or line issue).',
                'default_followup_reason' => 'Retry call — previous call did not connect',
            ],
            self::CALL_STATUS_SWITCHED_OFF => [
                'key' => self::CALL_STATUS_SWITCHED_OFF,
                'label' => 'Switched off / Out of reach',
                'short_label' => 'Switched off',
                'icon' => 'phonelink_erase',
                'tone' => 'warn',
                'requires_remarks' => false,
                'default_remark' => 'Phone was switched off or out of reach.',
                'default_followup_reason' => 'Retry call — phone was switched off / out of reach',
            ],
            self::CALL_STATUS_BUSY => [
                'key' => self::CALL_STATUS_BUSY,
                'label' => 'Busy / Rejected',
                'short_label' => 'Busy / Rejected',
                'icon' => 'phone_paused',
                'tone' => 'warn',
                'requires_remarks' => false,
                'default_remark' => 'Line was busy or caller rejected the call.',
                'default_followup_reason' => 'Retry call — line was busy / caller rejected',
            ],
            self::CALL_STATUS_DISCONNECTED_EARLY => [
                'key' => self::CALL_STATUS_DISCONNECTED_EARLY,
                'label' => 'Disconnected early',
                'short_label' => 'Disconnected',
                'icon' => 'call_end',
                'tone' => 'warn',
                'requires_remarks' => false,
                'default_remark' => 'Call connected briefly and disconnected before speaking.',
                'default_followup_reason' => 'Call back — previous call disconnected early',
            ],
        ];
    }

    /**
     * @return ?array{
     *     key: string,
     *     label: string,
     *     short_label: string,
     *     icon: string,
     *     tone: string,
     *     requires_remarks: bool,
     *     default_remark: string,
     *     default_followup_reason: string
     * }
     */
    public static function callStatusMeta(?string $status): ?array
    {
        $key = strtolower(trim((string) $status));
        if ($key === '') {
            return null;
        }

        return self::callStatusCatalog()[$key] ?? null;
    }

    public static function isNonConnectedCallStatus(?string $status): bool
    {
        $meta = self::callStatusMeta($status);

        return $meta !== null && $meta['key'] !== self::CALL_STATUS_CONNECTED;
    }

    public static function callStatusRequiresConnectedOnly(?string $outcome, ?int $durationSeconds): bool
    {
        return strtolower(trim((string) $outcome)) === 'answered'
            && max(0, (int) $durationSeconds) >= self::CALL_STATUS_CONNECTED_LOCK_SECONDS;
    }

    /**
     * Pure call-status option & default matrix driven strictly by Superfone's reported status
     * (direction, outcome, disposition, duration_seconds, ringing_seconds).
     *
     * @param  array{
     *     direction?: ?string,
     *     outcome?: ?string,
     *     disposition?: ?string,
     *     duration_seconds?: ?int,
     *     ringing_seconds?: ?int,
     *     has_answered_at?: bool,
     *     current_status?: ?string,
     * }  $facts
     * @return array{
     *     options: list<array<string, mixed>>,
     *     allowed_keys: list<string>,
     *     default: string,
     *     locked_to_connected: bool,
     *     lock_reason: ?string,
     *     superfone_badge: string,
     * }
     */
    public static function callStatusOptionsForFacts(array $facts): array
    {
        $direction = strtoupper(trim((string) ($facts['direction'] ?? '')));
        $outcome = strtolower(trim((string) ($facts['outcome'] ?? '')));
        $disposition = strtoupper(trim((string) ($facts['disposition'] ?? '')));
        $dispCompact = str_replace(['_', ' ', '-'], '', $disposition);
        $duration = max(0, (int) ($facts['duration_seconds'] ?? 0));
        $ringing = array_key_exists('ringing_seconds', $facts) && $facts['ringing_seconds'] !== null
            ? max(0, (int) $facts['ringing_seconds'])
            : null;
        $hasAnsweredAt = ! empty($facts['has_answered_at']);
        $current = strtolower(trim((string) ($facts['current_status'] ?? '')));

        $isAnswered = $outcome === 'answered'
            || in_array($disposition, ['ANSWER', 'IVR_ANSWERED', 'BACKUP_ANSWER', 'BACKUP_ENDED'], true)
            || ($outcome === '' && ($hasAnsweredAt || $duration > 0));
        $isInbound = $direction === 'INBOUND';

        $locked = $isAnswered && $duration >= self::CALL_STATUS_CONNECTED_LOCK_SECONDS;
        $durationLabel = sprintf('%d:%02d', intdiv($duration, 60), $duration % 60);
        $lockReason = $locked
            ? 'Superfone reported an answered call ('.$durationLabel.') — write what was discussed.'
            : null;

        $busyDispositions = ['BUSY', 'USER_BUSY', 'BACKUP_BUSY', 'REJECTED', 'CALL_REJECTED'];
        $channelDispositions = [
            'CHANUNAVAIL',
            'CHANNELNOTAVAILABLE',
            'CHANNELUNAVAILABLE',
            'CHANNELUNAVAIL',
            'UNALLOCATED',
            'FAILED',
            'CONGESTION',
            'NETWORKOUTOFORDER',
            'NORMALTEMPORARYFAILURE',
            'UNALLOCATEDNUMBER',
            'INVALIDNUMBERFORMAT',
        ];
        $cancelDispositions = ['CANCEL', 'BACKUP_CANCEL', 'ORIGINATOR_CANCEL', 'IVR_DROPPED'];

        if ($isAnswered) {
            if ($locked) {
                $allowedKeys = [self::CALL_STATUS_CONNECTED];
            } elseif ($duration === 0) {
                $allowedKeys = [
                    self::CALL_STATUS_CONNECTED,
                    self::CALL_STATUS_DISCONNECTED_EARLY,
                    self::CALL_STATUS_NOT_CONNECTED,
                ];
            } else {
                $allowedKeys = [
                    self::CALL_STATUS_CONNECTED,
                    self::CALL_STATUS_DISCONNECTED_EARLY,
                ];
            }
            $default = self::CALL_STATUS_CONNECTED;
        } elseif ($isInbound) {
            $allowedKeys = [
                self::CALL_STATUS_NO_ANSWER,
                self::CALL_STATUS_NOT_CONNECTED,
            ];
            if (in_array($dispCompact, $channelDispositions, true)
                || $disposition === 'IVR_DROPPED'
                || $outcome === 'other') {
                $default = self::CALL_STATUS_NOT_CONNECTED;
            } else {
                $default = self::CALL_STATUS_NO_ANSWER;
            }
        } else {
            // Outbound (or unknown direction) call that Superfone confirmed was NOT answered.
            $allowedKeys = [
                self::CALL_STATUS_NO_ANSWER,
                self::CALL_STATUS_NOT_CONNECTED,
                self::CALL_STATUS_SWITCHED_OFF,
                self::CALL_STATUS_BUSY,
            ];

            if (in_array($disposition, $busyDispositions, true)) {
                $default = self::CALL_STATUS_BUSY;
            } elseif (str_contains($dispCompact, 'SWITCHEDOFF')
                || str_contains($dispCompact, 'OUTOFREACH')
                || str_contains($dispCompact, 'NOTREACHABLE')) {
                $default = self::CALL_STATUS_SWITCHED_OFF;
            } elseif (in_array($dispCompact, $channelDispositions, true) || $outcome === 'other') {
                $default = self::CALL_STATUS_NOT_CONNECTED;
            } elseif (in_array($disposition, $cancelDispositions, true) && $ringing !== null && $ringing <= 3) {
                $default = self::CALL_STATUS_NOT_CONNECTED;
            } else {
                $default = self::CALL_STATUS_NO_ANSWER;
            }
        }

        if ($current !== '' && in_array($current, $allowedKeys, true)) {
            $default = $current;
        }

        $catalog = self::callStatusCatalog();
        $options = [];
        foreach ($allowedKeys as $key) {
            if (! isset($catalog[$key])) {
                continue;
            }
            $options[] = array_merge($catalog[$key], [
                'disabled' => false,
                'disabled_reason' => null,
            ]);
        }

        $badgeParts = [];
        if ($disposition !== '') {
            $badgeParts[] = $disposition;
        } elseif ($outcome !== '') {
            $badgeParts[] = ucfirst($outcome);
        }
        if ($isAnswered && $duration > 0) {
            $badgeParts[] = $durationLabel;
        } elseif (! $isAnswered && $ringing !== null && $ringing > 0) {
            $badgeParts[] = 'rang '.$ringing.'s';
        }
        $superfoneBadge = $badgeParts !== [] ? 'Superfone: '.implode(' · ', $badgeParts) : '';

        return [
            'options' => $options,
            'allowed_keys' => $allowedKeys,
            'default' => $default,
            'locked_to_connected' => $locked,
            'lock_reason' => $lockReason,
            'superfone_badge' => $superfoneBadge,
        ];
    }

    /**
     * @return array{
     *     options: list<array<string, mixed>>,
     *     allowed_keys: list<string>,
     *     default: string,
     *     locked_to_connected: bool,
     *     lock_reason: ?string,
     *     superfone_badge: string,
     * }
     */
    public function callStatusOptionsFor(SuperfoneCall $call): array
    {
        return self::callStatusOptionsForFacts([
            'direction' => $call->direction,
            'outcome' => $call->outcome,
            'disposition' => $call->disposition,
            'duration_seconds' => $call->duration_seconds,
            'ringing_seconds' => $call->ringing_seconds,
            'has_answered_at' => $call->answered_at !== null,
            'current_status' => $call->wrapup_call_status ?? null,
        ]);
    }

    public static function buildRemarksForCallStatus(?string $status, ?string $remarks): string
    {
        return trim((string) $remarks);
    }

    /**
     * @param  list<string>  $disallowedCategories
     */
    public static function buildSkipReason(
        ?string $category,
        ?string $details,
        ?string $fallbackReason = null,
        int $minDetails = self::SKIP_DETAILS_MIN,
        array $disallowedCategories = [],
    ): string {
        $category = trim((string) $category);
        $details = trim((string) $details);
        $fallback = trim((string) $fallbackReason);
        $minDetails = max(self::SKIP_DETAILS_MIN, $minDetails);

        if ($category !== '') {
            if ($disallowedCategories !== [] && in_array($category, $disallowedCategories, true)) {
                throw new \InvalidArgumentException(
                    '"'.$category.'" cannot be used when this phone already matches a known customer, provider, or open record.'
                );
            }

            if (mb_strlen($details) < $minDetails) {
                throw new \InvalidArgumentException(
                    $minDetails > self::SKIP_DETAILS_MIN
                        ? 'Explain why this call is not relevant in at least '.$minDetails.' characters.'
                        : translate('Say_why_this_call_is_not_relevant')
                );
            }

            if ($category === 'Other') {
                return $details;
            }

            return $category.' — '.$details;
        }

        if (mb_strlen($fallback) < $minDetails) {
            throw new \InvalidArgumentException(
                $minDetails > self::SKIP_DETAILS_MIN
                    ? 'Explain why this call is not relevant in at least '.$minDetails.' characters.'
                    : translate('Say_why_this_call_is_not_relevant')
            );
        }

        return $fallback;
    }

    /**
     * Pure decision matrix for guarding "Not relevant" wrap-up skips (safe for unit tests without DB).
     *
     * @param  array{
     *     caller_kind?: 'provider'|'customer'|'unknown',
     *     caller_label?: string,
     *     has_open_lead?: bool,
     *     open_lead_label?: ?string,
     *     has_open_booking?: bool,
     *     open_booking_label?: ?string,
     *     is_linked?: bool,
     *     outcome?: ?string,
     *     duration_seconds?: ?int,
     *     is_super_admin?: bool,
     * }  $facts
     * @return array{
     *     status: 'direct'|'confirm'|'blocked',
     *     block_reason: ?string,
     *     warnings: list<string>,
     *     min_details: int,
     *     disallowed_categories: list<string>,
     *     requires_confirm: bool,
     *     audit_flag: bool,
     *     audit_reasons: list<string>,
     * }
     */
    public static function evaluateNotRelevantDecision(array $facts): array
    {
        $callerKind = (string) ($facts['caller_kind'] ?? CallLinkGuardService::CALLER_UNKNOWN);
        $callerLabel = trim((string) ($facts['caller_label'] ?? ''));
        $hasOpenLead = ! empty($facts['has_open_lead']);
        $openLeadLabel = trim((string) ($facts['open_lead_label'] ?? ''));
        $hasOpenBooking = ! empty($facts['has_open_booking']);
        $openBookingLabel = trim((string) ($facts['open_booking_label'] ?? ''));
        $hasOpenRecord = $hasOpenLead || $hasOpenBooking;
        $isLinked = ! empty($facts['is_linked']);
        $isAnswered = strtolower(trim((string) ($facts['outcome'] ?? ''))) === 'answered';
        $duration = max(0, (int) ($facts['duration_seconds'] ?? 0));
        $isSuperAdmin = ! empty($facts['is_super_admin']);

        $isKnownParty = in_array(
            $callerKind,
            [CallLinkGuardService::CALLER_CUSTOMER, CallLinkGuardService::CALLER_PROVIDER],
            true
        );

        $disallowedCategories = ($isKnownParty || $hasOpenRecord || $isLinked)
            ? self::SKIP_DISALLOWED_KNOWN_PARTY_REASONS
            : [];

        $openLabels = array_values(array_filter([
            $hasOpenLead ? ($openLeadLabel !== '' ? $openLeadLabel : 'an open lead') : null,
            $hasOpenBooking ? ($openBookingLabel !== '' ? $openBookingLabel : 'an open booking') : null,
        ]));
        $openSummary = implode(' and ', $openLabels);
        $durationLabel = sprintf('%d:%02d', intdiv($duration, 60), $duration % 60);

        $warnings = [];
        $auditReasons = [];

        if ($hasOpenRecord) {
            $warnings[] = 'This number already has '.$openSummary.'.';
            $auditReasons[] = 'open record ('.$openSummary.')';
        } elseif ($isKnownParty) {
            $kindWord = $callerKind === CallLinkGuardService::CALLER_PROVIDER ? 'provider' : 'customer';
            $who = $callerLabel !== '' ? $kindWord.' '.$callerLabel : 'an existing '.$kindWord;
            $warnings[] = 'This number belongs to '.$who.'.';
            $auditReasons[] = 'known '.$who;
        }

        if ($isLinked) {
            $warnings[] = 'This call is already linked to a lead or booking. Marking it not relevant will unlink it.';
            $auditReasons[] = 'was already linked';
        }

        if ($isAnswered && $duration >= self::SKIP_CONFIRM_ANSWERED_SECONDS) {
            $warnings[] = 'This was an answered call lasting '.$durationLabel.'.';
            $auditReasons[] = 'answered '.$durationLabel;
        } elseif ($hasOpenRecord && $isAnswered && $duration >= self::SKIP_BLOCK_ANSWERED_SECONDS) {
            $warnings[] = 'This was an answered call lasting '.$durationLabel.' on an open record.';
            $auditReasons[] = 'answered '.$durationLabel.' on open record';
        }

        if ($hasOpenRecord && $isAnswered && $duration >= self::SKIP_BLOCK_ANSWERED_SECONDS && ! $isSuperAdmin) {
            $reason = 'Cannot mark an answered call ('.$durationLabel.') as Not relevant when this number already has '
                .$openSummary.'. Link the call to that record and write what happened.';

            return [
                'status' => CallLinkGuardService::STATUS_BLOCKED,
                'block_reason' => $reason,
                'warnings' => $warnings,
                'min_details' => self::SKIP_DETAILS_MIN_CONFIRM,
                'disallowed_categories' => $disallowedCategories,
                'requires_confirm' => true,
                'audit_flag' => true,
                'audit_reasons' => $auditReasons,
            ];
        }

        if ($warnings !== []) {
            return [
                'status' => CallLinkGuardService::STATUS_CONFIRM,
                'block_reason' => null,
                'warnings' => $warnings,
                'min_details' => self::SKIP_DETAILS_MIN_CONFIRM,
                'disallowed_categories' => $disallowedCategories,
                'requires_confirm' => true,
                'audit_flag' => true,
                'audit_reasons' => $auditReasons,
            ];
        }

        return [
            'status' => CallLinkGuardService::STATUS_DIRECT,
            'block_reason' => null,
            'warnings' => [],
            'min_details' => self::SKIP_DETAILS_MIN,
            'disallowed_categories' => [],
            'requires_confirm' => false,
            'audit_flag' => false,
            'audit_reasons' => [],
        ];
    }

    /**
     * Pure aggregation for leader-digest skip auditing (safe for unit tests without DB).
     *
     * @param  list<array{
     *     employee_id: string,
     *     employee_name: string,
     *     wrapped_7d: int,
     *     skips_7d: int,
     *     skips_24h: int,
     *     flagged_24h: int,
     *     calls_url?: string,
     * }>  $employeeStats
     * @param  list<array<string, mixed>>  $flaggedCalls
     * @return array{
     *     total_24h: int,
     *     flagged_24h: int,
     *     flagged_calls: list<array<string, mixed>>,
     *     high_skip_employees: list<array<string, mixed>>,
     *     has_alert: bool,
     * }
     */
    public static function summarizeSkipAudit(array $employeeStats, array $flaggedCalls, int $total24h): array
    {
        $highEmployees = [];

        foreach ($employeeStats as $row) {
            $wrapped7d = max(0, (int) ($row['wrapped_7d'] ?? 0));
            $skips7d = max(0, (int) ($row['skips_7d'] ?? 0));
            $skips24h = max(0, (int) ($row['skips_24h'] ?? 0));
            $flagged24h = max(0, (int) ($row['flagged_24h'] ?? 0));
            $rate7d = $wrapped7d > 0 ? (int) round(($skips7d / $wrapped7d) * 100) : 0;

            $highVolume24h = $skips24h >= self::SKIP_AUDIT_HIGH_24H_COUNT;
            $highRate7d = $wrapped7d >= self::SKIP_AUDIT_HIGH_7D_MIN_WRAPPED
                && $skips7d >= self::SKIP_AUDIT_HIGH_7D_MIN_SKIPS
                && $rate7d >= self::SKIP_AUDIT_HIGH_7D_RATE_PCT;

            if (! $highVolume24h && ! $highRate7d && $flagged24h === 0) {
                continue;
            }

            $highEmployees[] = [
                'employee_id' => (string) ($row['employee_id'] ?? ''),
                'name' => (string) ($row['employee_name'] ?? 'Employee'),
                'skips_24h' => $skips24h,
                'skips_7d' => $skips7d,
                'wrapped_7d' => $wrapped7d,
                'skip_rate_7d' => $rate7d,
                'flagged_24h' => $flagged24h,
                'calls_url' => (string) ($row['calls_url'] ?? ''),
            ];
        }

        usort($highEmployees, static function (array $a, array $b): int {
            return ($b['flagged_24h'] <=> $a['flagged_24h'])
                ?: ($b['skips_24h'] <=> $a['skips_24h'])
                ?: ($b['skip_rate_7d'] <=> $a['skip_rate_7d'])
                ?: strcmp($a['name'], $b['name']);
        });

        $flaggedCount = count($flaggedCalls);

        return [
            'total_24h' => max(0, $total24h),
            'flagged_24h' => $flaggedCount,
            'flagged_calls' => array_slice($flaggedCalls, 0, 8),
            'high_skip_employees' => $highEmployees,
            'has_alert' => $flaggedCount > 0 || $highEmployees !== [],
        ];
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

        if (! $call->employee_user_id) {
            $this->assignFallbackOwner($call);
        }

        if (! $call->wrapup_required_at) {
            $call->wrapup_required_at = now();
            $call->save();
        } elseif ($call->isDirty('employee_user_id')) {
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
        if (! $user) {
            return null;
        }

        $pending = $this->pendingCallsFor($user);
        foreach ($pending as $call) {
            if ($this->lockSnoozeIsOpenFor($user, (int) $call->id)) {
                return $call;
            }
        }

        foreach ($pending as $call) {
            if (! $this->lockSnoozeIsHiddenFor($user, (int) $call->id)) {
                return $call;
            }
        }

        return null;
    }

    public function lockSnoozeKey(User $user, int $callId): string
    {
        return 'superfone.wrapup.lock-snooze.'.(string) $user->id.'.'.$callId;
    }

    /**
     * Pause the blocking wrap-up modal for one call so the employee can check details.
     * Each call may be snoozed once. Duration and concurrent cap come from admin settings.
     * Other unfinished calls stay visible and can open their own wrap-up.
     */
    public function lockSnoozeMinutes(): int
    {
        return $this->lockSnoozeSettingInt(
            self::LOCK_SNOOZE_MINUTES_KEY,
            self::LOCK_SNOOZE_MINUTES,
            self::LOCK_SNOOZE_MINUTES_MIN,
            self::LOCK_SNOOZE_MINUTES_MAX
        );
    }

    public function lockSnoozeMaxConcurrent(): int
    {
        return $this->lockSnoozeSettingInt(
            self::LOCK_SNOOZE_CONCURRENT_KEY,
            self::LOCK_SNOOZE_CONCURRENT_DEFAULT,
            self::LOCK_SNOOZE_CONCURRENT_MIN,
            self::LOCK_SNOOZE_CONCURRENT_MAX
        );
    }

    public function saveLockSnoozeSettings(int $minutes, int $maxConcurrent): void
    {
        $minutes = max(self::LOCK_SNOOZE_MINUTES_MIN, min(self::LOCK_SNOOZE_MINUTES_MAX, $minutes));
        $maxConcurrent = max(self::LOCK_SNOOZE_CONCURRENT_MIN, min(self::LOCK_SNOOZE_CONCURRENT_MAX, $maxConcurrent));

        $this->putLockSnoozeSetting(self::LOCK_SNOOZE_MINUTES_KEY, $minutes);
        $this->putLockSnoozeSetting(self::LOCK_SNOOZE_CONCURRENT_KEY, $maxConcurrent);

        if (class_exists(\Modules\BusinessSettingsModule\Services\BusinessConfigCache::class)) {
            \Modules\BusinessSettingsModule\Services\BusinessConfigCache::forgetAll();
        }
    }

    public function snoozeLockFor(User $user, SuperfoneCall $call, ?int $minutes = null): int
    {
        $callId = (int) $call->id;
        if (! $this->canSnoozeLockFor($user, $callId)) {
            return $this->lockSnoozeRemainingFor($user, $callId);
        }

        $configured = $this->lockSnoozeMinutes();
        $minutes = $minutes === null ? $configured : min($configured, max(1, $minutes));
        $record = $this->lockSnoozeRecord($user, $callId);

        $this->putLockSnoozeRecord($user, $callId, [
            'until' => now()->addMinutes($minutes)->getTimestamp(),
            'count' => $record['count'] + 1,
            'open' => false,
        ]);

        return $this->lockSnoozeRemainingFor($user, $callId);
    }

    public function lockSnoozeRemainingFor(User $user, int $callId): int
    {
        $until = $this->lockSnoozeRecord($user, $callId)['until'];

        return max(0, $until - now()->getTimestamp());
    }

    public function lockSnoozeCountFor(User $user, int $callId): int
    {
        return $this->lockSnoozeRecord($user, $callId)['count'];
    }

    public function canSnoozeLockFor(User $user, int $callId): bool
    {
        if ($this->lockSnoozeCountFor($user, $callId) >= self::LOCK_SNOOZE_LIMIT) {
            return false;
        }

        if ($this->lockSnoozeIsHiddenFor($user, $callId)) {
            return true;
        }

        return $this->hiddenLockSnoozeCountFor($user) < $this->lockSnoozeMaxConcurrent();
    }

    public function hiddenLockSnoozeCountFor(User $user): int
    {
        $count = 0;
        foreach ($this->pendingCallsFor($user) as $call) {
            if ($this->lockSnoozeIsHiddenFor($user, (int) $call->id)) {
                $count++;
            }
        }

        return $count;
    }

    public function lockSnoozeDeniedMessageFor(User $user, int $callId): string
    {
        if ($this->lockSnoozeCountFor($user, $callId) >= self::LOCK_SNOOZE_LIMIT) {
            return 'This call can only be snoozed once.';
        }

        $maxConcurrent = $this->lockSnoozeMaxConcurrent();

        return 'You can snooze at most '.$maxConcurrent.' '.($maxConcurrent === 1 ? 'call' : 'calls').' at a time.';
    }

    public function lockSnoozeIsOpenFor(User $user, int $callId): bool
    {
        $record = $this->lockSnoozeRecord($user, $callId);

        return $record['open'] && $record['until'] > now()->getTimestamp();
    }

    public function lockSnoozeIsHiddenFor(User $user, int $callId): bool
    {
        return $this->lockSnoozeRemainingFor($user, $callId) > 0
            && ! $this->lockSnoozeIsOpenFor($user, $callId);
    }

    public function resumeLockFor(User $user, ?int $callId = null): void
    {
        if ($callId === null) {
            foreach ($this->pendingCallsFor($user) as $call) {
                Cache::forget($this->lockSnoozeKey($user, (int) $call->id));
            }
            Cache::forget('superfone.wrapup.lock-snooze.'.(string) $user->id);

            return;
        }

        Cache::forget($this->lockSnoozeKey($user, $callId));
    }

    public function openLockSnoozeFor(User $user, int $callId): void
    {
        $record = $this->lockSnoozeRecord($user, $callId);
        if ($record['until'] <= now()->getTimestamp()) {
            if ($record['count'] > 0) {
                $record['until'] = 0;
                $record['open'] = false;
                $this->putLockSnoozeRecord($user, $callId, $record);
            }

            return;
        }

        $record['open'] = true;
        $this->putLockSnoozeRecord($user, $callId, $record);
    }

    public function clearLockSnoozeFor(User $user, int $callId): void
    {
        Cache::forget($this->lockSnoozeKey($user, $callId));
    }

    /**
     * @return list<array{call_id: int, phone: string, remaining_seconds: int, resume_url: string, modal_url: string}>
     */
    public function lockSnoozeStatesFor(User $user): array
    {
        Cache::forget('superfone.wrapup.lock-snooze.'.(string) $user->id);

        $states = [];
        foreach ($this->pendingCallsFor($user) as $call) {
            $callId = (int) $call->id;
            if (! $this->lockSnoozeIsHiddenFor($user, $callId)) {
                continue;
            }

            $states[] = [
                'call_id' => $callId,
                'phone' => (string) ($call->customer_phone ?: '—'),
                'remaining_seconds' => $this->lockSnoozeRemainingFor($user, $callId),
                'resume_url' => route('admin.calls.wrap-up.resume', $call),
                'modal_url' => route('admin.calls.wrap-up.modal', $call),
            ];
        }

        return $states;
    }

    /**
     * @return ?array{call_id: int, phone: string, remaining_seconds: int, resume_url: string, modal_url: string}
     */
    public function lockSnoozeStateFor(User $user): ?array
    {
        return $this->lockSnoozeStatesFor($user)[0] ?? null;
    }

    /**
     * @return Collection<int, SuperfoneCall>
     */
    private function pendingCallsFor(User $user): Collection
    {
        if (! $this->tablesReady()) {
            return collect();
        }

        $calls = SuperfoneCall::query()
            ->where('employee_user_id', (string) $user->id)
            ->whereNotNull('wrapup_required_at')
            ->whereNull('wrapup_completed_at')
            ->orderBy('wrapup_required_at')
            ->orderBy('id')
            ->limit(20)
            ->get();

        return $calls
            ->map(fn (SuperfoneCall $call) => $this->refreshCompletion($call))
            ->filter(fn (SuperfoneCall $call) => ! $call->wrapup_completed_at)
            ->values();
    }

    /**
     * @return array{until: int, count: int, open: bool}
     */
    private function lockSnoozeRecord(User $user, int $callId): array
    {
        $raw = Cache::get($this->lockSnoozeKey($user, $callId));
        if (! is_array($raw)) {
            return ['until' => 0, 'count' => 0, 'open' => false];
        }

        $record = [
            'until' => (int) ($raw['until'] ?? 0),
            'count' => max(0, (int) ($raw['count'] ?? 0)),
            'open' => (bool) ($raw['open'] ?? false),
        ];

        $maxUntil = now()->addMinutes($this->lockSnoozeMinutes())->getTimestamp();
        if ($record['until'] > $maxUntil) {
            $record['until'] = $maxUntil;
            $this->putLockSnoozeRecord($user, $callId, $record);
        }

        return $record;
    }

    private function lockSnoozeSettingInt(string $key, int $default, int $min, int $max): int
    {
        $raw = function_exists('business_config_scalar')
            ? business_config_scalar($key, self::LOCK_SNOOZE_SETTINGS_TYPE, (string) $default)
            : (string) $default;
        if ($raw === '' || ! is_numeric($raw)) {
            return $default;
        }

        return max($min, min($max, (int) $raw));
    }

    private function putLockSnoozeSetting(string $key, int $value): void
    {
        if (! Schema::hasTable('business_settings') || ! class_exists(\Modules\BusinessSettingsModule\Entities\BusinessSettings::class)) {
            return;
        }

        \Modules\BusinessSettingsModule\Entities\BusinessSettings::query()->updateOrCreate(
            [
                'key_name' => $key,
                'settings_type' => self::LOCK_SNOOZE_SETTINGS_TYPE,
            ],
            [
                'live_values' => $value,
                'test_values' => $value,
                'mode' => 'live',
                'is_active' => 1,
            ]
        );
    }

    /**
     * @param  array{until: int, count: int, open: bool}  $record
     */
    private function putLockSnoozeRecord(User $user, int $callId, array $record): void
    {
        Cache::put(
            $this->lockSnoozeKey($user, $callId),
            $record,
            now()->addDays(2)
        );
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
     * Assign a finished call that Superfone left without staff.
     * Incoming calls move to an active employee when the guessed owner cannot handle them now.
     */
    public function assignFallbackOwner(SuperfoneCall $call): void
    {
        if ($call->employee_user_id || $call->trashed() || ! self::callIsFinished($call)) {
            return;
        }

        if (! Schema::hasTable('users')) {
            return;
        }

        $resolved = $this->resolveSuggestedOwner($call);
        $ownerId = $resolved['employee_id'] ?? null;
        $owner = $ownerId ? User::query()->find($ownerId) : null;

        $assignee = $owner instanceof User ? $owner : null;
        if ($owner instanceof User && $this->callIsIncoming($call) && $this->ownerIsUnavailableForWrapup($owner)) {
            $assignee = $this->pickNextActiveWrapupEmployee($call, (string) $owner->id);
        } elseif (! $owner instanceof User) {
            $assignee = $this->pickNextActiveWrapupEmployee($call);
        }

        if (! $assignee instanceof User) {
            return;
        }

        $call->employee_user_id = (string) $assignee->id;
        $this->rememberTriedWrapupOwner((int) $call->id, (string) $assignee->id);
    }

    public function ownerIsUnavailableForWrapup(User $user): bool
    {
        if ((int) ($user->is_active ?? 1) === 0) {
            return true;
        }

        if ($this->ownerIsOnApprovedLeave($user)) {
            return true;
        }

        $presence = (string) ($user->staff_presence_status ?? '');
        if ($presence === StaffPresenceService::STATUS_OFFLINE) {
            return true;
        }

        if ($presence === StaffPresenceService::STATUS_ON_BREAK) {
            return $this->ownerBreakExceedsAllowance($user);
        }

        return false;
    }

    public function pickActiveWrapupEmployee(string|array|null $excludeUserIds = null): ?User
    {
        if (! Schema::hasTable('users')) {
            return null;
        }

        $exclude = collect(is_array($excludeUserIds) ? $excludeUserIds : [$excludeUserIds])
            ->filter(fn ($id) => filled($id))
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values()
            ->all();

        $query = User::query()->where('user_type', 'admin-employee');
        if (Schema::hasColumn('users', 'is_active')) {
            $query->where('is_active', 1);
        }

        if (Schema::hasColumn('users', 'staff_presence_status')) {
            $query->where(function (Builder $inner) {
                $inner->whereNull('staff_presence_status')
                    ->orWhereIn('staff_presence_status', [
                        StaffPresenceService::STATUS_ONLINE,
                        StaffPresenceService::STATUS_IDLE,
                        StaffPresenceService::STATUS_BACKGROUND,
                    ]);
            });
        }

        if ($exclude !== []) {
            $query->whereNotIn('id', $exclude);
        }

        $columns = ['id', 'first_name', 'last_name', 'user_type'];
        if (Schema::hasColumn('users', 'is_active')) {
            $columns[] = 'is_active';
        }
        if (Schema::hasColumn('users', 'staff_presence_status')) {
            $columns[] = 'staff_presence_status';
        }

        $candidates = $query->get($columns);
        $onShift = $candidates->filter(fn (User $user) => $this->employeeIsOnShiftNow($user))->values();
        $pool = $onShift->isNotEmpty() ? $onShift : $candidates;
        if ($pool->isEmpty()) {
            return null;
        }

        $pendingCounts = [];
        if (Schema::hasTable('superfone_calls') && Schema::hasColumn('superfone_calls', 'wrapup_required_at')) {
            $pendingCounts = SuperfoneCall::query()
                ->selectRaw('employee_user_id, COUNT(*) as pending_count')
                ->whereIn('employee_user_id', $pool->pluck('id')->all())
                ->whereNotNull('wrapup_required_at')
                ->whereNull('wrapup_completed_at')
                ->groupBy('employee_user_id')
                ->pluck('pending_count', 'employee_user_id')
                ->all();
        }

        return $pool
            ->sortBy(function (User $user) use ($pendingCounts) {
                $pending = (int) ($pendingCounts[(string) $user->id] ?? 0);

                return sprintf('%08d-%s', $pending, (string) $user->id);
            })
            ->first();
    }

    private function callIsIncoming(SuperfoneCall $call): bool
    {
        return strtoupper((string) $call->direction) !== 'OUTBOUND';
    }

    private function ownerIsOnApprovedLeave(User $user): bool
    {
        if (! Schema::hasTable('people_leave_requests')) {
            return false;
        }

        $today = now(EmployeeShiftService::TIMEZONE)->toDateString();

        return PeopleLeaveRequest::query()
            ->where('user_id', (string) $user->id)
            ->where('status', 'approved')
            ->whereDate('starts_on', '<=', $today)
            ->whereDate('ends_on', '>=', $today)
            ->exists();
    }

    private function ownerBreakExceedsAllowance(User $user): bool
    {
        $allowed = 45;
        if (class_exists(EmployeeShiftService::class)) {
            try {
                $shift = app(EmployeeShiftService::class)->resolveShiftForUser($user);
                $allowed = max(0, (int) ($shift['max_break_minutes'] ?? 45));
            } catch (\Throwable) {
                $allowed = 45;
            }
        }

        if ($allowed <= 0 || ! Schema::hasTable('staff_presence_periods')) {
            return false;
        }

        $period = StaffPresencePeriod::query()
            ->where('user_id', (string) $user->id)
            ->where('status', StaffPresenceService::STATUS_ON_BREAK)
            ->whereNull('ended_at')
            ->orderByDesc('started_at')
            ->first();

        if (! $period?->started_at) {
            return false;
        }

        return $period->started_at->diffInMinutes(now()) > $allowed;
    }

    private function employeeIsOnShiftNow(User $user): bool
    {
        if (! class_exists(EmployeeShiftService::class)) {
            return true;
        }

        try {
            $shift = app(EmployeeShiftService::class)->resolveShiftForUser($user);
        } catch (\Throwable) {
            return true;
        }

        if (empty($shift['is_scheduled'])) {
            return false;
        }

        $now = now(EmployeeShiftService::TIMEZONE);
        foreach (EmployeeShiftService::shiftWindows($shift) as $window) {
            $start = $window['start'] ?? null;
            $end = $window['end'] ?? null;
            if ($start && $end && $now->betweenIncluded($start, $end)) {
                return true;
            }
        }

        return false;
    }

    public function pickNextActiveWrapupEmployee(SuperfoneCall $call, ?string $excludeUserId = null): ?User
    {
        $exclude = $this->triedWrapupOwners((int) $call->id);
        if ($excludeUserId) {
            $exclude[] = $excludeUserId;
        }

        $next = $this->pickActiveWrapupEmployee($exclude);
        if ($next instanceof User) {
            return $next;
        }

        $this->clearTriedWrapupOwners((int) $call->id);

        return $this->pickActiveWrapupEmployee($excludeUserId);
    }

    public function ensurePendingCallOwnersCached(int $limit = 150): int
    {
        $key = 'superfone.wrapup.remap';
        if (Cache::get($key)) {
            return 0;
        }

        Cache::put($key, 1, 60);

        return $this->ensurePendingCallOwners($limit);
    }

    public function ensurePendingCallOwners(int $limit = 200): int
    {
        $changed = $this->remapUnmappedEmployees($limit);
        if (! $this->tablesReady()) {
            return $changed;
        }

        $pending = SuperfoneCall::query()
            ->whereNotNull('wrapup_required_at')
            ->whereNull('wrapup_completed_at')
            ->orderBy('wrapup_required_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($pending as $call) {
            if (! self::callIsFinished($call) || $call->wrapup_completed_at) {
                continue;
            }

            $before = (string) ($call->employee_user_id ?? '');
            if ($before === '') {
                $this->assignFallbackOwner($call);
            } else {
                $this->reassignPendingCallIfNeeded($call);
            }

            if ((string) ($call->employee_user_id ?? '') !== $before) {
                $call->save();
                $changed++;
            }
        }

        return $changed;
    }

    public function passDismissedWrapupCall(SuperfoneCall $call, User $user): void
    {
        if ($call->wrapup_completed_at || ! $call->wrapup_required_at) {
            return;
        }

        $this->rememberTriedWrapupOwner((int) $call->id, (string) $user->id);
        $this->snoozeFor($user, $call, self::SNOOZE_MINUTES);

        if ((string) $call->employee_user_id === (string) $user->id || ! $call->employee_user_id) {
            $next = $this->pickNextActiveWrapupEmployee($call, (string) $user->id);
            if ($next instanceof User) {
                $call->employee_user_id = (string) $next->id;
                $call->save();
                $this->rememberTriedWrapupOwner((int) $call->id, (string) $next->id);
                $this->clearLockSnoozeFor($user, (int) $call->id);
            }
        }
    }

    private function reassignPendingCallIfNeeded(SuperfoneCall $call): void
    {
        $assigneeId = (string) ($call->employee_user_id ?? '');
        if ($assigneeId === '') {
            return;
        }

        $assignee = User::query()->find($assigneeId);
        $unavailable = $this->callIsIncoming($call)
            && (! $assignee instanceof User || $this->ownerIsUnavailableForWrapup($assignee));
        $exhausted = $assignee instanceof User
            && $this->lockSnoozeCountFor($assignee, (int) $call->id) >= self::LOCK_SNOOZE_LIMIT
            && $this->lockSnoozeRemainingFor($assignee, (int) $call->id) === 0;

        if (! $unavailable && ! $exhausted) {
            return;
        }

        $this->rememberTriedWrapupOwner((int) $call->id, $assigneeId);
        $next = $this->pickNextActiveWrapupEmployee($call, $assigneeId);
        if (! $next instanceof User) {
            return;
        }

        $call->employee_user_id = (string) $next->id;
        $this->rememberTriedWrapupOwner((int) $call->id, (string) $next->id);
        if ($assignee instanceof User) {
            $this->clearLockSnoozeFor($assignee, (int) $call->id);
        }
    }

    /**
     * @return list<string>
     */
    private function triedWrapupOwners(int $callId): array
    {
        $raw = Cache::get($this->triedWrapupOwnersKey($callId), []);

        return is_array($raw)
            ? array_values(array_unique(array_map('strval', $raw)))
            : [];
    }

    private function rememberTriedWrapupOwner(int $callId, string $userId): void
    {
        if ($callId <= 0 || $userId === '') {
            return;
        }

        $tried = $this->triedWrapupOwners($callId);
        $tried[] = $userId;
        Cache::put($this->triedWrapupOwnersKey($callId), array_values(array_unique($tried)), now()->addDays(7));
    }

    private function clearTriedWrapupOwners(int $callId): void
    {
        Cache::forget($this->triedWrapupOwnersKey($callId));
    }

    private function triedWrapupOwnersKey(int $callId): string
    {
        return 'superfone.wrapup.tried-owners.'.$callId;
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

        $userIsActive = (string) ($user->staff_presence_status ?? StaffPresenceService::STATUS_ONLINE) !== StaffPresenceService::STATUS_ON_BREAK;

        $candidates = SuperfoneCall::query()
            ->with(['lead', 'booking'])
            ->whereNull('employee_user_id')
            ->whereNotNull('wrapup_required_at')
            ->whereNull('wrapup_completed_at')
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
     * After staff link a pending call, claim it for the linker if it has no owner.
     * Wrap-up stays required until remarks and follow-up are saved.
     */
    public function claimLinkerForPendingWrapup(SuperfoneCall $call, User $user): SuperfoneCall
    {
        if (! $this->tablesReady() || $call->trashed() || ! self::callIsFinished($call)) {
            return $call;
        }

        $call = $this->refreshCompletion($call);
        if ($call->wrapup_completed_at || ! $call->wrapup_required_at) {
            return $call;
        }

        if (! $call->employee_user_id) {
            $claimed = $this->claimUnassigned($call, $user);
            if (! empty($claimed['ok']) && ($claimed['call'] ?? null) instanceof SuperfoneCall) {
                $call = $claimed['call'];
            } else {
                $call = $call->fresh() ?? $call;
            }
        }

        if ((string) $call->employee_user_id === (string) $user->id) {
            Cache::forget($this->snoozeKey($user, (int) $call->id));
            if ($this->lockSnoozeIsHiddenFor($user, (int) $call->id)) {
                $this->openLockSnoozeFor($user, (int) $call->id);
            }
            $this->rememberTriedWrapupOwner((int) $call->id, (string) $user->id);
        }

        return $call;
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

            app(SuperfoneCallChangeLogService::class)->record(
                (int) $locked->id,
                \Modules\LeadManagement\Entities\SuperfoneCallChangeLog::ACTION_CLAIMED,
                translate('Picked_unassigned_call_for_wrapup'),
                [],
                (string) $user->id
            );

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

        $query = SuperfoneCall::query()
            ->with(['lead', 'booking', 'employee'])
            ->whereNotNull('wrapup_required_at')
            ->whereNull('wrapup_completed_at')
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
        $close = app(WrapupFollowupCloseService::class);
        if ($linked && $lead && $close->leadWrapupNeedsNextFollowup($call)) {
            $needsFollowup = true;
        }
        if ($linked && $call->booking && $close->bookingWrapupNeedsNextFollowup($call)) {
            $needsFollowup = true;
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

        // A registered provider match alone is not a finished link.
        return (bool) ($call->lead || $call->booking);
    }

    /**
     * Evaluate whether marking $call as "Not relevant" should be direct, require confirmation, or be blocked.
     *
     * @return array{
     *     status: 'direct'|'confirm'|'blocked',
     *     block_reason: ?string,
     *     warnings: list<string>,
     *     min_details: int,
     *     disallowed_categories: list<string>,
     *     requires_confirm: bool,
     *     audit_flag: bool,
     *     audit_reasons: list<string>,
     * }
     */
    public function evaluateNotRelevant(SuperfoneCall $call, ?User $user = null): array
    {
        $call->loadMissing(['lead', 'booking', 'provider', 'customer']);

        $linkGuard = app(CallLinkGuardService::class);
        $callerCtx = $linkGuard->resolveCallerContext($call);
        $callerKind = (string) ($callerCtx['caller_kind'] ?? CallLinkGuardService::CALLER_UNKNOWN);
        $callerLabel = (string) ($callerCtx['caller_label'] ?? '');

        $openLead = null;
        $registeredProviderUnlinked = $callerKind === CallLinkGuardService::CALLER_PROVIDER && ! $this->isLinked($call);
        if ($call->lead && $this->openLeads->isLeadOpen($call->lead)) {
            $openLead = $call->lead;
        } elseif (! $registeredProviderUnlinked) {
            $phoneCandidates = array_values(array_unique(array_filter(array_merge(
                [$callerCtx['digits'] ?? null],
                is_array($callerCtx['owned_phones'] ?? null) ? $callerCtx['owned_phones'] : []
            ))));

            foreach ($phoneCandidates as $digits) {
                if (strlen((string) $digits) < 8) {
                    continue;
                }
                foreach ($this->openLeads->leadsForPhoneDigits((string) $digits) as $candidate) {
                    if ($this->openLeads->isLeadOpen($candidate)) {
                        $openLead = $candidate;
                        break 2;
                    }
                }
            }
        }

        $openBooking = null;
        if ($call->booking && ! in_array((string) $call->booking->booking_status, Booking::CLOSED_STATUSES_FOR_INBOUND_LEAD_MATCH, true)) {
            $openBooking = $call->booking;
        } elseif (! $registeredProviderUnlinked) {
            $customerId = ! empty($callerCtx['customer_id']) ? (string) $callerCtx['customer_id'] : null;
            $providerId = ! empty($callerCtx['provider_id']) ? (string) $callerCtx['provider_id'] : null;
            if ($customerId || $providerId) {
                $openBooking = Booking::query()
                    ->whereNotIn('booking_status', Booking::CLOSED_STATUSES_FOR_INBOUND_LEAD_MATCH)
                    ->where(function (Builder $q) use ($customerId, $providerId) {
                        if ($customerId) {
                            $q->orWhere('customer_id', $customerId);
                        }
                        if ($providerId) {
                            $q->orWhere('provider_id', $providerId);
                        }
                    })
                    ->orderByDesc('created_at')
                    ->first(['id', 'readable_id', 'booking_status']);
            }
        }

        $openLeadLabel = $openLead
            ? 'Lead #'.$openLead->id.(trim((string) $openLead->name) !== '' ? ' · '.trim((string) $openLead->name) : '')
            : null;
        $openBookingLabel = $openBooking
            ? 'Booking #'.($openBooking->readable_id ?: $openBooking->id)
            : null;

        $isSuperAdmin = $user instanceof User
            ? $user->user_type === 'super-admin'
            : (function_exists('is_super_admin') && is_super_admin());

        return self::evaluateNotRelevantDecision([
            'caller_kind' => $callerKind,
            'caller_label' => $callerLabel,
            'has_open_lead' => $openLead !== null,
            'open_lead_label' => $openLeadLabel,
            'has_open_booking' => $openBooking !== null,
            'open_booking_label' => $openBookingLabel,
            'is_linked' => $this->isLinked($call),
            'outcome' => $call->outcome,
            'duration_seconds' => $call->duration_seconds,
            'is_super_admin' => $isSuperAdmin,
        ]);
    }

    /**
     * Audit recent "Not relevant" call wrap-ups for leader digests.
     *
     * @return array{
     *     total_24h: int,
     *     flagged_24h: int,
     *     flagged_calls: list<array<string, mixed>>,
     *     high_skip_employees: list<array<string, mixed>>,
     *     has_alert: bool,
     * }
     */
    public function auditNotRelevantSkips(int $recentHours = 24, int $windowDays = 7): array
    {
        if (! $this->tablesReady() || ! Schema::hasColumn('superfone_calls', 'wrapup_skip_reason')) {
            return self::summarizeSkipAudit([], [], 0);
        }

        $now = now();
        $sinceWindow = $now->copy()->subDays(max(1, $windowDays));
        $sinceRecent = $now->copy()->subHours(max(1, $recentHours));

        $wrapped = SuperfoneCall::query()
            ->with([
                'employee:id,first_name,last_name',
                'wrapupCompletedByUser:id,first_name,last_name',
                'provider:id,company_name,contact_person_name',
                'customer:id,first_name,last_name',
            ])
            ->whereNotNull('wrapup_completed_at')
            ->where('wrapup_completed_at', '>=', $sinceWindow)
            ->orderByDesc('wrapup_completed_at')
            ->limit(1500)
            ->get();

        $byEmployee = [];
        $flaggedCalls = [];
        $total24h = 0;

        foreach ($wrapped as $call) {
            $actorUser = $call->wrapupCompletedByUser ?? $call->employee;
            $actorId = (string) ($call->wrapup_completed_by ?: $call->employee_user_id ?: 'unassigned');
            $actorName = $actorUser
                ? trim(($actorUser->first_name ?? '').' '.($actorUser->last_name ?? ''))
                : trim((string) ($call->staff_name ?: ''));
            if ($actorName === '') {
                $actorName = 'Unassigned';
            }

            if (! isset($byEmployee[$actorId])) {
                $callsUrl = '';
                try {
                    $params = ['wrapup' => 'not_relevant'];
                    if ($actorId !== 'unassigned') {
                        $params['employee'] = $actorId;
                    }
                    $callsUrl = route('admin.calls.index', $params);
                } catch (\Throwable) {
                    $callsUrl = '';
                }

                $byEmployee[$actorId] = [
                    'employee_id' => $actorId,
                    'employee_name' => $actorName,
                    'wrapped_7d' => 0,
                    'skips_7d' => 0,
                    'skips_24h' => 0,
                    'flagged_24h' => 0,
                    'calls_url' => $callsUrl,
                ];
            }

            $byEmployee[$actorId]['wrapped_7d']++;

            $skipReason = trim((string) ($call->wrapup_skip_reason ?? ''));
            if ($skipReason === '') {
                continue;
            }

            $byEmployee[$actorId]['skips_7d']++;

            $isRecent = $call->wrapup_completed_at && $call->wrapup_completed_at->gte($sinceRecent);
            if (! $isRecent) {
                continue;
            }

            $total24h++;
            $byEmployee[$actorId]['skips_24h']++;

            $guard = $this->evaluateNotRelevant($call, null);
            if (! empty($guard['audit_flag'])) {
                $byEmployee[$actorId]['flagged_24h']++;

                $shortReason = mb_strlen($skipReason) > 120
                    ? mb_substr($skipReason, 0, 117).'…'
                    : $skipReason;

                $callUrl = '';
                try {
                    $callUrl = route('admin.calls.show', $call->id);
                } catch (\Throwable) {
                    $callUrl = '';
                }

                $flaggedCalls[] = [
                    'call_id' => (int) $call->id,
                    'employee' => $actorName,
                    'phone' => (string) ($call->customer_phone ?: '—'),
                    'duration' => $call->durationLabel(),
                    'outcome' => $call->outcomeLabel(),
                    'reason' => $shortReason,
                    'why_flagged' => implode(' · ', $guard['audit_reasons'] ?? []),
                    'url' => $callUrl,
                ];
            }
        }

        return self::summarizeSkipAudit(array_values($byEmployee), $flaggedCalls, $total24h);
    }

    public ?string $lastWhatsAppWarning = null;

    public ?string $lastWhatsAppStatus = null;

    /**
     * @param  array<string, mixed>  $input
     */
    public function complete(SuperfoneCall $call, User $user, array $input): SuperfoneCall
    {
        $this->lastWhatsAppWarning = null;
        $this->lastWhatsAppStatus = null;
        $whatsappPlan = null;
        $whatsapp = app(CallWrapupWhatsAppService::class);
        $editingWrapup = false;

        $completed = DB::transaction(function () use ($call, $user, $input, $whatsapp, &$whatsappPlan, &$editingWrapup) {
            $call = SuperfoneCall::query()->lockForUpdate()->findOrFail($call->id);
            $editingWrapup = $call->wrapup_completed_at !== null && blank($call->wrapup_skip_reason);
            $previousLeadId = $call->lead_id ? (int) $call->lead_id : null;
            $previousBookingId = $call->booking_id ? (string) $call->booking_id : null;

            if (! empty($input['not_relevant'])) {
                $guard = $this->evaluateNotRelevant($call, $user);
                if (($guard['status'] ?? '') === CallLinkGuardService::STATUS_BLOCKED) {
                    throw new \InvalidArgumentException((string) ($guard['block_reason'] ?: 'This call cannot be marked as not relevant.'));
                }
                if (! empty($guard['requires_confirm']) && empty($input['confirm_not_relevant'])) {
                    throw new \InvalidArgumentException('Please review the warning and confirm this call is genuinely not relevant.');
                }

                $reason = self::buildSkipReason(
                    isset($input['skip_category']) ? (string) $input['skip_category'] : null,
                    isset($input['skip_details']) ? (string) $input['skip_details'] : null,
                    isset($input['skip_reason']) ? (string) $input['skip_reason'] : null,
                    (int) ($guard['min_details'] ?? self::SKIP_DETAILS_MIN),
                    is_array($guard['disallowed_categories'] ?? null) ? $guard['disallowed_categories'] : [],
                );

                $changeLog = app(SuperfoneCallChangeLogService::class);
                $call->loadMissing(['lead', 'booking']);
                $unlinkedFrom = $changeLog->linkLabel($call->lead, $call->booking);

                $this->calls()->unmatch($call);
                $call->refresh();
                $call->wrapup_skip_reason = $reason;
                $call->wrapup_remarks = $reason;
                if (Schema::hasColumn('superfone_calls', 'wrapup_call_status')) {
                    $call->wrapup_call_status = null;
                }
                if ($whatsapp->columnsReady()) {
                    $call->wrapup_whatsapp_status = CallWrapupWhatsAppService::STATUS_NOT_APPLICABLE;
                }
                if (! $call->wrapup_required_at) {
                    $call->wrapup_required_at = now();
                }
                $call->wrapup_completed_at = now();
                $call->wrapup_completed_by = (string) $user->id;
                $call->save();

                $changeLog->record(
                    (int) $call->id,
                    \Modules\LeadManagement\Entities\SuperfoneCallChangeLog::ACTION_MARKED_NOT_RELEVANT,
                    translate('Marked_call_not_relevant'),
                    [
                        'reason' => $reason,
                        'from' => $unlinkedFrom,
                    ],
                    (string) $user->id
                );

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
            $linkChanged = ($previousLeadId !== ($call->lead_id ? (int) $call->lead_id : null))
                || ($previousBookingId !== ($call->booking_id ? (string) $call->booking_id : null));
            if ($linkChanged) {
                $editingWrapup = $call->wrapup_completed_at !== null && blank($call->wrapup_skip_reason);
            }
            if (! $this->isLinked($call)) {
                throw new \InvalidArgumentException(translate('Link_this_call_before_finishing'));
            }

            $statusUi = $this->callStatusOptionsFor($call);
            $allowedStatuses = $statusUi['allowed_keys'];
            $rawCallStatus = strtolower(trim((string) ($input['wrapup_call_status'] ?? '')));
            if ($rawCallStatus !== '') {
                if (self::callStatusMeta($rawCallStatus) === null) {
                    throw new \InvalidArgumentException('Select a valid call status.');
                }
                if (! in_array($rawCallStatus, $allowedStatuses, true)) {
                    if ($statusUi['locked_to_connected']) {
                        throw new \InvalidArgumentException(
                            'This was an answered call ('.$call->durationLabel().') — select Spoke / Connected and write what was discussed.'
                        );
                    }
                    throw new \InvalidArgumentException(
                        'Selected call status does not match Superfone\'s call status ('.$call->outcomeLabel().').'
                    );
                }
                $callStatus = $rawCallStatus;
            } else {
                $callStatus = (string) ($statusUi['default'] ?? self::CALL_STATUS_CONNECTED);
            }

            $remarks = self::buildRemarksForCallStatus($callStatus, (string) ($input['remarks'] ?? ''));
            if ($remarks !== '') {
                $this->saveHumanRemarks($call, $remarks, $editingWrapup);
                $call->refresh()->load(['lead', 'booking', 'followup']);
            }

            $call->refresh()->load(['lead', 'booking', 'followup']);
            $noNewFollowup = ! empty($input['no_new_followup']);
            $bookingNoNewFollowup = ! empty($input['booking_no_new_followup']) || ($noNewFollowup && ! $call->lead);
            if (! $editingWrapup) {
                app(WrapupFollowupCloseService::class)->applyOnWrapup(
                    $call,
                    $input,
                    $noNewFollowup,
                    $bookingNoNewFollowup,
                    $callStatus
                );
                $call->refresh()->load(['lead', 'booking', 'followup']);
            }

            $requirements = $this->requirements($call);
            $blockingMissing = $requirements['missing'];
            if ($blockingMissing !== []) {
                throw new \InvalidArgumentException($this->missingMessage($blockingMissing));
            }

            $whatsappPlan = $whatsapp->preparePlan($call, $input);
            if (is_array($whatsappPlan)) {
                $whatsapp->saveRecipientOtherPhoneFromPlan($whatsappPlan, (string) $user->id);
            }

            if (! $call->wrapup_required_at) {
                $call->wrapup_required_at = now();
            }
            $call->wrapup_completed_at = now();
            $call->wrapup_completed_by = (string) $user->id;
            $call->wrapup_skip_reason = null;
            if (Schema::hasColumn('superfone_calls', 'wrapup_call_status')) {
                $call->wrapup_call_status = $callStatus;
            }
            if ($remarks !== '') {
                $call->wrapup_remarks = $remarks;
            }
            $call->save();

            if ($call->lead_followup_id && Schema::hasColumn('lead_followups', 'call_status')) {
                LeadFollowup::query()->whereKey($call->lead_followup_id)->update(['call_status' => $callStatus]);
            }

            $freshCall = $call->fresh() ?? $call;
            if ($callStatus === self::CALL_STATUS_CONNECTED) {
                $this->saveCustomerConference($freshCall, $input);
            } elseif ($this->isCustomerLeadCall($freshCall)) {
                $this->clearCustomerConference($freshCall);
            }

            return $call->fresh() ?? $call;
        });

        $this->clearLockSnoozeFor($user, (int) $completed->id);
        $this->clearTriedWrapupOwners((int) $completed->id);

        if (is_array($whatsappPlan)) {
            $result = $whatsapp->executePlan($completed, $user, $whatsappPlan);
            $this->lastWhatsAppStatus = $result['status'];
            $this->lastWhatsAppWarning = $result['warning'];
            $completed = $completed->fresh() ?? $completed;
        }

        if (! $completed->employee_user_id) {
            $this->assignFallbackOwner($completed);
            if ($completed->isDirty('employee_user_id')) {
                $completed->save();
            }
        }

        if (empty($input['not_relevant'])) {
            try {
                app(LeadProgressService::class)->recordTriedProviderFromCall($completed);
            } catch (\Throwable $e) {
                report($e);
            }

            try {
                $completed->loadMissing('lead');
                if ($completed->lead) {
                    app(LeadCreateJobFillService::class)->applyStoryToRemarks($completed->lead);
                }
            } catch (\Throwable $e) {
                report($e);
            }

            $changeLog = app(SuperfoneCallChangeLogService::class);
            $completed->loadMissing(['lead', 'booking']);
            $linkedTo = $changeLog->linkLabel($completed->lead, $completed->booking);
            $waStatus = $this->lastWhatsAppStatus ?: $completed->wrapup_whatsapp_status;
            $callStatusLabel = $completed->wrapupCallStatusLabel();
            $summaryParts = array_filter([
                $editingWrapup ? translate('Wrap_up_updated') : translate('Call_wrapped'),
                $callStatusLabel && self::isNonConnectedCallStatus($completed->wrapup_call_status) ? $callStatusLabel : null,
                $linkedTo,
            ]);
            $changeLog->record(
                (int) $completed->id,
                $editingWrapup
                    ? \Modules\LeadManagement\Entities\SuperfoneCallChangeLog::ACTION_WRAPUP_EDITED
                    : \Modules\LeadManagement\Entities\SuperfoneCallChangeLog::ACTION_WRAPPED,
                implode(' · ', $summaryParts),
                [
                    'to' => $linkedTo,
                    'call_status' => $callStatusLabel,
                    'remarks' => $completed->wrapup_remarks,
                    'whatsapp_status' => $waStatus && $waStatus !== CallWrapupWhatsAppService::STATUS_NOT_APPLICABLE ? $waStatus : null,
                ],
                (string) $user->id
            );
        }

        return $completed;
    }

    public function isCustomerPartyCall(SuperfoneCall $call): bool
    {
        return blank($call->provider_id)
            && $call->called_party_type !== LeadFollowup::CALLED_PARTY_PROVIDER;
    }

    public function isCustomerLeadCall(SuperfoneCall $call): bool
    {
        $call->loadMissing('lead');

        return $this->isCustomerPartyCall($call)
            && $call->lead
            && $call->lead->lead_type === Lead::TYPE_CUSTOMER;
    }

    /**
     * Save or clear a conference on a Superfone customer call.
     * Superfone only reports the first party, so staff attach the provider here.
     *
     * @param  array<string, mixed>  $input
     */
    public function saveCustomerConference(SuperfoneCall $call, array $input): void
    {
        if (! $this->isCustomerLeadCall($call)) {
            return;
        }

        $format = ManualCallLogWrapupService::normalizeCallFormat($input['call_format'] ?? null);
        $call->loadMissing(['lead', 'followup']);

        if ($format !== ManualCallLogWrapupService::FORMAT_CONFERENCE) {
            $this->clearCustomerConference($call);

            return;
        }

        if (! $call->lead_followup_id && ! $call->booking_followup_id) {
            throw new \InvalidArgumentException('This call is not linked to a call log yet.');
        }

        $raw = $input['conference_participants_json'] ?? $input['conference_participants'] ?? [];
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        if (! is_array($decoded)) {
            throw new \InvalidArgumentException('Add the provider who joined this conference call.');
        }

        $customerInfo = [
            'id' => $call->lead ? (string) $call->lead->id : null,
            'name' => $call->lead?->name ?: 'Customer',
            'phone' => $call->lead?->phone_number ?: $call->customer_phone,
        ];
        $hasCustomer = collect($decoded)->contains(
            fn ($part) => is_array($part) && strtolower((string) ($part['type'] ?? '')) === ManualCallLogWrapupService::PARTICIPANT_CUSTOMER
        );
        if (! $hasCustomer) {
            array_unshift($decoded, [
                'type' => ManualCallLogWrapupService::PARTICIPANT_CUSTOMER,
                'id' => $customerInfo['id'],
                'name' => $customerInfo['name'],
                'phone' => $customerInfo['phone'],
            ]);
        }

        $conference = ManualCallLogWrapupService::resolveConferenceParticipants($decoded, $customerInfo);
        $hasProvider = collect($conference['participants'])->contains(
            fn (array $part) => ($part['type'] ?? '') === ManualCallLogWrapupService::PARTICIPANT_PROVIDER && filled($part['id'] ?? null)
        );
        if (! $hasProvider) {
            throw new \InvalidArgumentException('Select the provider who joined this conference call.');
        }

        $this->writeConferenceToFollowups($call, ManualCallLogWrapupService::FORMAT_CONFERENCE, $conference['participants']);

        $followup = $call->lead_followup_id ? LeadFollowup::query()->find($call->lead_followup_id) : null;
        if ($followup) {
            try {
                app(LeadProgressService::class)->onFollowup($followup);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    private function clearCustomerConference(SuperfoneCall $call): void
    {
        $this->writeConferenceToFollowups($call, ManualCallLogWrapupService::FORMAT_SINGLE, null);
    }

    /**
     * @param  list<array{type: string, id: ?string, name: string, phone: ?string}>|null  $participants
     */
    private function writeConferenceToFollowups(SuperfoneCall $call, string $format, ?array $participants): void
    {
        if ($call->lead_followup_id && Schema::hasTable('lead_followups') && Schema::hasColumn('lead_followups', 'call_format')) {
            $attrs = ['call_format' => $format];
            if (Schema::hasColumn('lead_followups', 'conference_participants')) {
                $attrs['conference_participants'] = $participants;
            }
            LeadFollowup::query()->whereKey($call->lead_followup_id)->update($attrs);
        }

        if ($call->booking_followup_id && Schema::hasTable('booking_followups') && Schema::hasColumn('booking_followups', 'call_format')) {
            $attrs = ['call_format' => $format];
            if (Schema::hasColumn('booking_followups', 'conference_participants')) {
                $attrs['conference_participants'] = $participants;
            }
            BookingFollowup::query()->whereKey($call->booking_followup_id)->update($attrs);
        }
    }

    /**
     * Linked record pages to open after a call is wrapped, best match first.
     *
     * @return list<string>
     */
    public function linkedRecordUrls(SuperfoneCall $call, User $user): array
    {
        if (filled($call->wrapup_skip_reason)) {
            return [];
        }

        $call->loadMissing(['lead', 'booking']);

        $leadUrl = $call->lead && $user->can('lead_view')
            ? route('admin.lead.show', $call->lead->id)
            : null;
        $bookingUrl = $call->booking && $user->can('booking_view')
            ? admin_booking_details_url($call->booking)
            : null;

        $leadIsOpen = $leadUrl !== null && $bookingUrl !== null && $this->openLeads->isLeadOpen($call->lead);

        return self::orderLinkedRecordUrls($leadUrl, $bookingUrl, $leadIsOpen);
    }

    /**
     * An open lead comes first; once the lead is booked or closed, the booking does.
     *
     * @return list<string>
     */
    public static function orderLinkedRecordUrls(?string $leadUrl, ?string $bookingUrl, bool $leadIsOpen): array
    {
        $urls = $leadIsOpen ? [$leadUrl, $bookingUrl] : [$bookingUrl, $leadUrl];

        return array_values(array_filter($urls));
    }

    public function revertNotRelevant(SuperfoneCall $call, ?User $actor = null, string $reason = ''): SuperfoneCall
    {
        $cleanReason = trim(preg_replace('/\s+/', ' ', $reason) ?? '');
        if (mb_strlen($cleanReason) < 5) {
            throw new \InvalidArgumentException(translate('Call_revert_reason_min_length'));
        }

        $whatsapp = app(CallWrapupWhatsAppService::class);

        return DB::transaction(function () use ($call, $actor, $cleanReason, $whatsapp) {
            $locked = SuperfoneCall::query()->lockForUpdate()->findOrFail($call->id);

            if ($locked->wrapupStatus() !== 'not_relevant') {
                throw new \InvalidArgumentException(translate('This_call_is_not_marked_as_not_relevant'));
            }

            $previousSkipReason = trim((string) ($locked->wrapup_skip_reason ?? ''));

            if (! $locked->wrapup_required_at) {
                $locked->wrapup_required_at = now();
            }
            $locked->wrapup_completed_at = null;
            $locked->wrapup_completed_by = null;
            $locked->wrapup_skip_reason = null;
            $locked->wrapup_remarks = null;
            if (Schema::hasColumn('superfone_calls', 'wrapup_call_status')) {
                $locked->wrapup_call_status = null;
            }
            $locked->manual_unmatched = false;
            if (Schema::hasColumn('superfone_calls', 'wrapup_revert_reason')) {
                $locked->wrapup_reverted_at = now();
                $locked->wrapup_reverted_by = $actor ? (string) $actor->id : null;
                $locked->wrapup_revert_reason = mb_substr($cleanReason, 0, 500);
                $locked->wrapup_reverted_skip_reason = $previousSkipReason !== '' ? mb_substr($previousSkipReason, 0, 500) : null;
            }
            if ($whatsapp->columnsReady() && $locked->wrapup_whatsapp_status === CallWrapupWhatsAppService::STATUS_NOT_APPLICABLE) {
                $locked->wrapup_whatsapp_status = null;
                $locked->wrapup_whatsapp_skip_reason = null;
                $locked->wrapup_whatsapp_error = null;
            }
            $locked->save();

            if ($actor) {
                Cache::forget($this->snoozeKey($actor, (int) $locked->id));
            }

            app(SuperfoneCallChangeLogService::class)->record(
                (int) $locked->id,
                \Modules\LeadManagement\Entities\SuperfoneCallChangeLog::ACTION_REVERTED_NOT_RELEVANT,
                translate('Call_reverted_to_pending'),
                [
                    'reason' => mb_substr($cleanReason, 0, 500),
                    'previous_reason' => $previousSkipReason !== '' ? mb_substr($previousSkipReason, 0, 500) : null,
                ],
                $actor ? (string) $actor->id : null
            );

            return $locked->fresh() ?? $locked;
        });
    }

    public function requestAllowedDuringWrapup(Request $request, SuperfoneCall $call): bool
    {
        if ($request->routeIs(
            'admin.auth.logout',
            'admin.ai.improvise-text',
            'admin.dashboard.phone-lookup',
            'admin.dashboard.phone-suggest',
            'admin.calls.wrap-up',
            'admin.calls.wrap-up.show',
            'admin.calls.wrap-up.store',
            'admin.calls.wrap-up.pending',
            'admin.calls.wrap-up.modal',
            'admin.calls.wrap-up.followup-state',
            'admin.calls.wrap-up.pick',
            'admin.calls.wrap-up.dismiss',
            'admin.calls.wrap-up.dismiss-all',
            'admin.calls.wrap-up.snooze',
            'admin.calls.wrap-up.resume',
            'admin.calls.wrap-up.whatsapp-templates',
            'admin.calls.wrap-up.whatsapp-draft',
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
            'admin.staff-presence.heartbeat',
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
        if ($bookingId !== '' && $this->bookingCloseRequestMatches($request, $bookingId)) {
            return true;
        }

        return false;
    }

    public function bookingCloseAllowed(Request $request, string $bookingId): bool
    {
        return $this->bookingCloseRequestMatches($request, $bookingId);
    }

    /**
     * Booking close / status actions for the linked booking stay available while wrap-up is locked.
     */
    private function bookingCloseRequestMatches(Request $request, string $bookingId): bool
    {
        $closeRoutes = [
            'admin.booking.details',
            'admin.booking.status_update',
            'admin.booking.customer_non_responsive.mark',
            'admin.booking.customer_non_responsive.reopen',
            'admin.booking.complete_await_payment',
            'admin.booking.resume_from_await_payment',
            'admin.booking.financial_settlement.preview',
            'admin.booking.financial_settlement.save',
            'admin.booking.financial_settlement.save_and_cancel',
            'admin.booking.financial_settlement.save_and_complete',
            'admin.booking.financial_settlement.revert_modal_partials',
            'admin.booking.up_coming_booking_cancel',
            'admin.booking.comments.store',
        ];

        if (! $request->routeIs($closeRoutes)) {
            return false;
        }

        $routeBooking = $request->route('id') ?? $request->route('booking');
        $routeBookingId = is_object($routeBooking) ? (string) ($routeBooking->id ?? '') : (string) $routeBooking;

        return $routeBookingId === $bookingId;
    }

    /**
     * @return array{
     *     lead_open: bool,
     *     booking_open: bool,
     *     lead_has_future_followup: bool,
     *     booking_has_future_followup: bool,
     *     needs_followup: bool,
     *     close_required: bool
     * }
     */
    public function followupState(SuperfoneCall $call): array
    {
        $call->loadMissing(['lead', 'booking']);
        $lead = $call->lead;
        $booking = $call->booking;
        $leadOpen = $lead ? $this->openLeads->isLeadOpen($lead) : false;
        $bookingOpen = $booking ? $booking->requiresMandatoryNextFollowup() : false;
        $leadHasFuture = $lead ? $this->leadHasValidFutureFollowup($lead) : false;
        $party = $this->bookingFollowupParty($call);
        $bookingHasFuture = $booking ? $this->bookingHasValidFutureFollowup($booking, $party) : false;
        $close = app(WrapupFollowupCloseService::class);
        $needsFollowup = $close->leadWrapupNeedsNextFollowup($call) || $close->bookingWrapupNeedsNextFollowup($call);

        return [
            'lead_open' => $leadOpen,
            'booking_open' => $bookingOpen,
            'lead_has_future_followup' => $leadHasFuture,
            'booking_has_future_followup' => $bookingHasFuture,
            'needs_followup' => $needsFollowup,
            'close_required' => $needsFollowup,
        ];
    }

    public function remapUnmappedEmployeesCached(int $limit = 150): int
    {
        return $this->ensurePendingCallOwnersCached($limit);
    }

    public function remapUnmappedEmployees(int $limit = 200): int
    {
        if (! Schema::hasTable('superfone_calls')) {
            return 0;
        }

        $mapped = 0;
        $calls = SuperfoneCall::query()
            ->whereNull('employee_user_id')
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

    private function saveHumanRemarks(SuperfoneCall $call, string $remarks, bool $replace = false): void
    {
        if (! self::remarksAreHuman($remarks)) {
            throw new \InvalidArgumentException(translate('Write_what_happened_on_the_call'));
        }

        $call->wrapup_remarks = $remarks;

        if ($call->lead_followup_id) {
            $followup = LeadFollowup::query()->find($call->lead_followup_id);
            if ($followup) {
                $followup->remarks = $replace
                    ? $this->replacedRemarks($followup->remarks, $remarks)
                    : $this->mergedRemarks($followup->remarks, $remarks);
                $followup->save();
            }
        }

        if ($call->booking_followup_id) {
            $followup = BookingFollowup::query()->find($call->booking_followup_id);
            if ($followup) {
                $followup->remarks = $replace
                    ? $this->replacedRemarks($followup->remarks, $remarks)
                    : $this->mergedRemarks($followup->remarks, $remarks);
                $followup->save();
            }
        }

        $call->save();
    }

    private function replacedRemarks(?string $existing, string $human): string
    {
        $kept = [];
        foreach (preg_split("/\r\n|\n|\r/", trim((string) $existing)) ?: [] as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }
            if (preg_match('/^(Superfone\s|Answered\b|Unanswered\b|Missed\b|Ended\s|Agent:\s|Provider:\s)/i', $trimmed)) {
                $kept[] = $trimmed;
            }
        }

        return $kept === [] ? $human : implode("\n", $kept)."\n\n".$human;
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

    public function leadHasValidFutureFollowup(Lead $lead): bool
    {
        if ($lead->next_followup_at === null || trim((string) $lead->next_followup_reason) === '') {
            return false;
        }

        $wallClock = $lead->next_followup_at->format('Y-m-d H:i:s');
        $asIst = Carbon::createFromFormat('Y-m-d H:i:s', $wallClock, 'Asia/Kolkata');

        return ($asIst !== false && $asIst->gt(now('Asia/Kolkata')))
            || $lead->next_followup_at->gt(now());
    }

    public function bookingFollowupParty(SuperfoneCall $call): string
    {
        if ($call->provider_id || $call->called_party_type === BookingFollowup::CALLED_PARTY_PROVIDER) {
            return 'provider';
        }

        return 'customer';
    }

    public function bookingHasValidFutureFollowup(Booking $booking, string $party): bool
    {
        if (! $booking->requiresMandatoryNextFollowup()) {
            return true;
        }

        return BookingFollowup::query()
            ->where('booking_id', $booking->id)
            ->where('for', $party)
            ->where('status', 'scheduled')
            ->where('date', '>', now())
            ->exists();
    }

    private function bookingNeedsWrapupFollowup(SuperfoneCall $call): bool
    {
        $booking = $call->booking;
        if (! $booking || ! $booking->requiresMandatoryNextFollowup()) {
            return false;
        }

        return ! $this->bookingHasValidFutureFollowup($booking, $this->bookingFollowupParty($call));
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function applyLeadFollowupOnWrapup(SuperfoneCall $call, array $input, bool $noNewFollowup): void
    {
        $lead = $call->lead;
        if (! $lead || ! $this->openLeads->isLeadOpen($lead)) {
            return;
        }

        $leadHasValidFollowup = $this->leadHasValidFutureFollowup($lead);
        if ($noNewFollowup) {
            if (! $leadHasValidFollowup) {
                throw new \InvalidArgumentException(translate('Open_lead_close_before_skipping_followup'));
            }

            return;
        }

        $submittedFollowupAt = trim((string) ($input['next_followup_at'] ?? ''));
        $followupReason = trim((string) ($input['next_followup_reason'] ?? ''));
        $formSentFollowupFields = array_key_exists('next_followup_at', $input) || array_key_exists('next_followup_reason', $input);

        if ($formSentFollowupFields || ! $leadHasValidFollowup) {
            if ($submittedFollowupAt === '') {
                throw new \InvalidArgumentException(translate('Set_the_next_follow_up'));
            }
            $this->saveNextFollowup($lead, $submittedFollowupAt, $followupReason);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function applyBookingFollowupOnWrapup(SuperfoneCall $call, array $input, bool $noNewFollowup): void
    {
        $booking = $call->booking;
        if (! $booking) {
            return;
        }

        $party = $this->bookingFollowupParty($call);
        $this->completeOverdueBookingFollowup($booking, $party, $call);

        $booking->refresh();
        if (! $booking->requiresMandatoryNextFollowup()) {
            return;
        }

        $hasFuture = $this->bookingHasValidFutureFollowup($booking, $party);
        if ($noNewFollowup) {
            if (! $hasFuture) {
                throw new \InvalidArgumentException(translate('Open_booking_close_before_skipping_followup'));
            }

            return;
        }

        $submittedFollowupAt = trim((string) ($input['booking_next_followup_at'] ?? $input['next_followup_at'] ?? ''));
        $followupReason = trim((string) ($input['booking_next_followup_reason'] ?? $input['next_followup_reason'] ?? ''));
        if ($call->lead && $this->openLeads->isLeadOpen($call->lead)) {
            $submittedFollowupAt = trim((string) ($input['booking_next_followup_at'] ?? ''));
            $followupReason = trim((string) ($input['booking_next_followup_reason'] ?? ''));
        }

        if ($submittedFollowupAt === '' && $hasFuture) {
            return;
        }

        if ($submittedFollowupAt === '') {
            throw new \InvalidArgumentException(translate('Set_the_next_follow_up'));
        }
        if ($followupReason === '') {
            throw new \InvalidArgumentException(translate('Next_follow_up_reason_is_required'));
        }

        $at = Carbon::parse($submittedFollowupAt, 'Asia/Kolkata');
        if ($at->lte(now('Asia/Kolkata'))) {
            throw new \InvalidArgumentException(translate('Reschedule_date_must_be_in_the_future'));
        }

        app(\Modules\BookingModule\Services\BookingFollowupService::class)->schedule(
            $booking,
            $at,
            $party,
            $followupReason,
            auth()->id() ? (string) auth()->id() : null,
            BookingFollowup::URGENCY_MEDIUM
        );
    }

    private function completeOverdueBookingFollowup(Booking $booking, string $party, SuperfoneCall $call): void
    {
        $pending = BookingFollowup::query()
            ->where('booking_id', $booking->id)
            ->where('for', $party)
            ->where('status', 'scheduled')
            ->orderBy('date')
            ->first();

        if (! $pending || ! $pending->date || $pending->date->gt(now())) {
            return;
        }

        $pending->status = 'completed';
        $pending->followup_at = now();
        $pending->due_followup_at = $pending->date;
        if (trim((string) $pending->remarks) === '' && filled($call->wrapup_remarks)) {
            $pending->remarks = $call->wrapup_remarks;
        }
        $pending->save();
    }

    public function saveNextFollowupFromWrapup(Lead $lead, string $when, string $reason): void
    {
        $this->saveNextFollowup($lead, $when, $reason);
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
