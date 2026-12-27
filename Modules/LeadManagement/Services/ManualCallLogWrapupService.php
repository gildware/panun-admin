<?php

namespace Modules\LeadManagement\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ProviderManagement\Entities\Provider;
use Modules\UserManagement\Entities\User;

class ManualCallLogWrapupService
{
    public const SOURCE_WHATSAPP = 'whatsapp';

    public const SOURCE_DIRECT = 'direct';

    // Backwards-compatible aliases (existing tests / older saved rows)
    public const MEDIUM_WHATSAPP = self::SOURCE_WHATSAPP;

    public const MEDIUM_DIRECT = self::SOURCE_DIRECT;

    public const MEDIUM_CONFERENCE = 'conference_call';

    public const MEDIUM_OTHER = 'other';

    public const FORMAT_SINGLE = 'single';

    public const FORMAT_CONFERENCE = 'conference';

    public const DIRECTION_OUTBOUND = 'outbound';

    public const DIRECTION_INBOUND = 'inbound';

    public const PARTICIPANT_CUSTOMER = 'customer';

    public const PARTICIPANT_PROVIDER = 'provider';

    public const PARTICIPANT_STAFF = 'staff';

    public const PARTICIPANT_OTHER = 'other';

    /** @var list<string> */
    public const WRAPUP_COLUMNS = [
        'call_medium',
        'called_from_number',
        'call_direction',
        'call_format',
        'call_duration_seconds',
        'call_status',
        'conference_participants',
        'whatsapp_status',
        'whatsapp_sent_at',
        'whatsapp_message_id',
        'whatsapp_body',
        'whatsapp_skip_reason',
        'whatsapp_error',
    ];

    /**
     * Active selectable call sources for manual call logs.
     *
     * @return array<string, array{key: string, label: string, short_label: string, icon: string}>
     */
    public static function callSourceCatalog(): array
    {
        return [
            self::SOURCE_WHATSAPP => [
                'key' => self::SOURCE_WHATSAPP,
                'label' => 'WhatsApp Call',
                'short_label' => 'WhatsApp',
                'icon' => 'chat',
            ],
            self::SOURCE_DIRECT => [
                'key' => self::SOURCE_DIRECT,
                'label' => 'Direct / SIM Call',
                'short_label' => 'Direct',
                'icon' => 'phone_in_talk',
            ],
        ];
    }

    /**
     * Alias kept for callers still referencing callMediumCatalog().
     *
     * @return array<string, array{key: string, label: string, short_label: string, icon: string}>
     */
    public static function callMediumCatalog(): array
    {
        return self::callSourceCatalog();
    }

    /**
     * Valid call source values accepted on form submission (includes legacy keys normalized cleanly).
     *
     * @return list<string>
     */
    public static function callMediumKeys(): array
    {
        return [
            self::SOURCE_WHATSAPP,
            self::SOURCE_DIRECT,
            'whatsapp_call',
            'direct_call',
        ];
    }

    public static function normalizeCallSource(?string $raw): string
    {
        $key = strtolower(trim((string) $raw));

        return match ($key) {
            self::SOURCE_WHATSAPP, 'whatsapp_call' => self::SOURCE_WHATSAPP,
            self::SOURCE_DIRECT, 'direct_call', self::MEDIUM_CONFERENCE, self::MEDIUM_OTHER => self::SOURCE_DIRECT,
            default => self::SOURCE_WHATSAPP,
        };
    }

    /**
     * Resolve display metadata for both new call sources and legacy stored values.
     *
     * @return ?array{key: string, label: string, short_label: string, icon: string}
     */
    public static function callMediumMeta(?string $medium): ?array
    {
        $key = strtolower(trim((string) $medium));
        if ($key === '') {
            return null;
        }

        $sources = self::callSourceCatalog();
        if (isset($sources[$key])) {
            return $sources[$key];
        }

        return match ($key) {
            'whatsapp_call' => $sources[self::SOURCE_WHATSAPP],
            'direct_call' => $sources[self::SOURCE_DIRECT],
            self::MEDIUM_CONFERENCE => [
                'key' => self::MEDIUM_CONFERENCE,
                'label' => 'Conference Call',
                'short_label' => 'Conference',
                'icon' => 'groups',
            ],
            self::MEDIUM_OTHER => [
                'key' => self::MEDIUM_OTHER,
                'label' => 'Other Call',
                'short_label' => 'Other',
                'icon' => 'call',
            ],
            default => null,
        };
    }

    /**
     * @return array<string, array{key: string, label: string, short_label: string, icon: string}>
     */
    public static function callFormatCatalog(): array
    {
        return [
            self::FORMAT_SINGLE => [
                'key' => self::FORMAT_SINGLE,
                'label' => 'Single person',
                'short_label' => 'Single',
                'icon' => 'person',
            ],
            self::FORMAT_CONFERENCE => [
                'key' => self::FORMAT_CONFERENCE,
                'label' => 'Conference',
                'short_label' => 'Conference',
                'icon' => 'groups',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function callFormatKeys(): array
    {
        return array_keys(self::callFormatCatalog());
    }

    public static function normalizeCallFormat(?string $raw, ?string $legacyMedium = null): string
    {
        $key = strtolower(trim((string) $raw));
        if ($key === self::FORMAT_CONFERENCE) {
            return self::FORMAT_CONFERENCE;
        }
        if ($key === self::FORMAT_SINGLE) {
            return self::FORMAT_SINGLE;
        }
        if (strtolower(trim((string) $legacyMedium)) === self::MEDIUM_CONFERENCE) {
            return self::FORMAT_CONFERENCE;
        }

        return self::FORMAT_SINGLE;
    }

    public static function callFormatLabel(?string $format): ?string
    {
        $key = strtolower(trim((string) $format));
        $catalog = self::callFormatCatalog();

        return isset($catalog[$key]) ? $catalog[$key]['label'] : null;
    }

    /**
     * @return array<string, array{key: string, label: string, icon: string}>
     */
    public static function callDirectionCatalog(): array
    {
        return [
            self::DIRECTION_OUTBOUND => [
                'key' => self::DIRECTION_OUTBOUND,
                'label' => 'Outbound',
                'icon' => 'call_made',
            ],
            self::DIRECTION_INBOUND => [
                'key' => self::DIRECTION_INBOUND,
                'label' => 'Inbound',
                'icon' => 'call_received',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function callDirectionKeys(): array
    {
        return array_keys(self::callDirectionCatalog());
    }

    public static function callDirectionLabel(?string $direction): ?string
    {
        $key = strtolower(trim((string) $direction));

        return match ($key) {
            self::DIRECTION_OUTBOUND => translate('Outbound'),
            self::DIRECTION_INBOUND => translate('Inbound'),
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    public static function callStatusKeys(): array
    {
        return array_keys(CallWrapupService::callStatusCatalog());
    }

    public static function outcomeForCallStatus(?string $status): string
    {
        $key = strtolower(trim((string) $status));
        if ($key === '' || $key === CallWrapupService::CALL_STATUS_CONNECTED) {
            return 'answered';
        }

        return 'unanswered';
    }

    /**
     * Recording requirement rule:
     * - WhatsApp call: never required (optional).
     * - Direct call: required when Call Status is Spoke / Connected (unless editing a log that already has a recording).
     * - Direct call that did not connect (No answer / Switched off / Busy / Disconnected): optional.
     */
    public static function requiresRecording(
        ?string $callSource,
        ?string $callStatus,
        bool $hasExistingRecording = false,
    ): bool {
        if ($hasExistingRecording) {
            return false;
        }

        $source = self::normalizeCallSource($callSource);
        $status = strtolower(trim((string) $callStatus)) ?: CallWrapupService::CALL_STATUS_CONNECTED;

        return $source === self::SOURCE_DIRECT
            && $status === CallWrapupService::CALL_STATUS_CONNECTED;
    }

    /**
     * Quick-pick presets for "Number called from" (Company number, logged-in staff phone, WhatsApp support phone).
     *
     * @return list<array{label: string, number: string}>
     */
    public static function calledFromNumberPresets(?User $actor = null): array
    {
        $presets = [];
        $seenDigits = [];

        $addPreset = function (string $label, ?string $rawNumber) use (&$presets, &$seenDigits): void {
            $num = trim((string) $rawNumber);
            $num = trim($num, "\"' ");
            $digits = preg_replace('/\D+/', '', $num) ?? '';
            if (strlen($digits) < 7) {
                return;
            }
            $last10 = strlen($digits) > 10 ? substr($digits, -10) : $digits;
            if (isset($seenDigits[$last10])) {
                return;
            }
            $seenDigits[$last10] = true;
            $presets[] = [
                'label' => $label,
                'number' => $num,
            ];
        };

        try {
            if (Schema::hasTable('business_settings')) {
                $row = DB::table('business_settings')
                    ->where('key_name', 'business_phone')
                    ->value('live_values');
                if (is_string($row) && $row !== '') {
                    $decoded = json_decode($row, true);
                    $phone = is_string($decoded) ? $decoded : $row;
                    $addPreset('Company', $phone);
                }
            }
        } catch (\Throwable) {
            // Non-fatal in minimal test environments
        }

        if ($actor && ! empty($actor->phone)) {
            $addPreset('My phone', (string) $actor->phone);
        }

        $waSupport = trim((string) config('whatsappmodule.support_phone_display', ''));
        if ($waSupport !== '') {
            $addPreset('WhatsApp desk', $waSupport);
        }

        return $presets;
    }

    /**
     * Active internal staff members for the Conference "Staff" participant picker.
     *
     * @return list<array{id: string, name: string, phone: string}>
     */
    public static function activeStaffOptions(): array
    {
        try {
            if (! Schema::hasTable('users')) {
                return [];
            }

            return User::query()
                ->whereIn('user_type', ['super-admin', 'admin-employee'])
                ->where('is_active', 1)
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->get(['id', 'first_name', 'last_name', 'phone'])
                ->map(function (User $u): array {
                    $name = trim(((string) ($u->first_name ?? '')).' '.((string) ($u->last_name ?? '')));

                    return [
                        'id' => (string) $u->id,
                        'name' => $name !== '' ? $name : 'Staff',
                        'phone' => trim((string) ($u->phone ?? '')),
                    ];
                })
                ->values()
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Validate and normalize "Number called from".
     *
     * @throws \InvalidArgumentException
     */
    public static function validateCalledFromNumber(?string $raw): string
    {
        $val = trim((string) $raw);
        if ($val === '') {
            throw new \InvalidArgumentException('Enter the phone number you called from.');
        }

        $digits = preg_replace('/\D+/', '', $val) ?? '';
        if (strlen($digits) < 7 || strlen($digits) > 15) {
            throw new \InvalidArgumentException('Enter a valid phone number called from (7–15 digits).');
        }

        return mb_substr($val, 0, 32);
    }

    /**
     * Resolve, enrich, and validate structured conference participants.
     *
     * @param  array<int, mixed>  $rawParticipants
     * @param  array{name?: ?string, phone?: ?string, id?: mixed}  $customerInfo
     * @return array{
     *     participants: list<array{type: string, id: ?string, name: string, phone: ?string}>,
     *     includes_customer: bool,
     *     primary_party_type: string,
     *     primary_provider_id: ?string,
     *     summary_name: string,
     *     summary_number: ?string,
     * }
     *
     * @throws \InvalidArgumentException
     */
    public static function resolveConferenceParticipants(array $rawParticipants, array $customerInfo = []): array
    {
        $resolved = [];
        $seen = [];

        $push = function (string $type, ?string $id, string $name, ?string $phone) use (&$resolved, &$seen): void {
            $cleanName = trim($name);
            $cleanPhone = trim((string) $phone);
            $cleanId = $id !== null && trim($id) !== '' ? trim($id) : null;
            $dedupeKey = $type.':'.($cleanId ?? strtolower($cleanName).'|'.(preg_replace('/\D+/', '', $cleanPhone) ?? ''));
            if (isset($seen[$dedupeKey])) {
                return;
            }
            $seen[$dedupeKey] = true;
            $resolved[] = [
                'type' => $type,
                'id' => $cleanId,
                'name' => mb_substr($cleanName, 0, 120),
                'phone' => $cleanPhone !== '' ? mb_substr($cleanPhone, 0, 32) : null,
            ];
        };

        foreach ($rawParticipants as $item) {
            if (! is_array($item)) {
                continue;
            }
            $type = strtolower(trim((string) ($item['type'] ?? '')));

            if ($type === self::PARTICIPANT_CUSTOMER) {
                $cName = trim((string) ($customerInfo['name'] ?? ($item['name'] ?? '')));
                $cPhone = trim((string) ($customerInfo['phone'] ?? ($item['phone'] ?? '')));
                $cId = isset($customerInfo['id']) && trim((string) $customerInfo['id']) !== ''
                    ? trim((string) $customerInfo['id'])
                    : null;
                $push(
                    self::PARTICIPANT_CUSTOMER,
                    $cId,
                    $cName !== '' ? $cName : 'Customer',
                    $cPhone !== '' ? $cPhone : null
                );

                continue;
            }

            if ($type === self::PARTICIPANT_PROVIDER) {
                $pid = trim((string) ($item['id'] ?? ''));
                if ($pid === '') {
                    throw new \InvalidArgumentException('Select a provider for each Provider conference participant.');
                }
                $provider = Provider::query()->find($pid);
                if (! $provider) {
                    throw new \InvalidArgumentException('Selected conference provider was not found.');
                }
                $pName = trim((string) ($provider->company_name ?: $provider->contact_person_name ?: 'Provider'));
                $pPhone = trim((string) ($provider->company_phone ?: $provider->contact_person_phone ?: ''));
                $push(self::PARTICIPANT_PROVIDER, (string) $provider->id, $pName, $pPhone !== '' ? $pPhone : null);

                continue;
            }

            if ($type === self::PARTICIPANT_STAFF) {
                $uid = trim((string) ($item['id'] ?? ''));
                if ($uid === '') {
                    throw new \InvalidArgumentException('Select a staff member for each Staff conference participant.');
                }
                $staff = User::query()->find($uid);
                if (! $staff) {
                    throw new \InvalidArgumentException('Selected conference staff member was not found.');
                }
                $sName = trim(((string) ($staff->first_name ?? '')).' '.((string) ($staff->last_name ?? '')));
                $push(
                    self::PARTICIPANT_STAFF,
                    (string) $staff->id,
                    $sName !== '' ? $sName : 'Staff',
                    trim((string) ($staff->phone ?? '')) ?: null
                );

                continue;
            }

            if ($type === self::PARTICIPANT_OTHER) {
                $oName = trim((string) ($item['name'] ?? ''));
                $oPhone = trim((string) ($item['phone'] ?? ''));
                if ($oName === '' || $oPhone === '') {
                    throw new \InvalidArgumentException('Enter both Name and Phone for every "Other" conference participant.');
                }
                $push(self::PARTICIPANT_OTHER, null, $oName, $oPhone);
            }
        }

        if (count($resolved) < 2) {
            throw new \InvalidArgumentException('A conference call requires at least 2 participants (for example: Customer + Provider).');
        }

        $includesCustomer = false;
        $firstProviderId = null;
        $summaryNumber = null;

        foreach ($resolved as $p) {
            if ($p['type'] === self::PARTICIPANT_CUSTOMER) {
                $includesCustomer = true;
                if ($p['phone']) {
                    $summaryNumber = $p['phone'];
                }
            }
            if ($p['type'] === self::PARTICIPANT_PROVIDER && $firstProviderId === null) {
                $firstProviderId = $p['id'];
            }
        }

        if ($summaryNumber === null) {
            foreach ($resolved as $p) {
                if (! empty($p['phone'])) {
                    $summaryNumber = $p['phone'];
                    break;
                }
            }
        }

        $primaryPartyType = $includesCustomer
            ? self::PARTICIPANT_CUSTOMER
            : ($firstProviderId !== null ? self::PARTICIPANT_PROVIDER : self::PARTICIPANT_OTHER);

        $names = array_map(static fn (array $p): string => $p['name'], $resolved);
        $summaryName = mb_substr('Conference: '.implode(' + ', $names), 0, 255);

        return [
            'participants' => $resolved,
            'includes_customer' => $includesCustomer,
            'primary_party_type' => $primaryPartyType,
            'primary_provider_id' => $firstProviderId,
            'summary_name' => $summaryName,
            'summary_number' => $summaryNumber,
        ];
    }

    public static function participantTypeLabel(?string $type): string
    {
        return match (strtolower(trim((string) $type))) {
            self::PARTICIPANT_CUSTOMER => 'Customer',
            self::PARTICIPANT_PROVIDER => 'Provider',
            self::PARTICIPANT_STAFF => 'Staff',
            self::PARTICIPANT_OTHER => 'Other',
            default => 'Participant',
        };
    }

    /**
     * @param  ?array<int, array{type?: string, id?: ?string, name?: string, phone?: ?string}>  $participants
     */
    public static function formatConferenceParticipants(?array $participants): ?string
    {
        if (! is_array($participants) || $participants === []) {
            return null;
        }

        $parts = [];
        foreach ($participants as $p) {
            if (! is_array($p)) {
                continue;
            }
            $label = self::participantTypeLabel($p['type'] ?? null);
            $name = trim((string) ($p['name'] ?? ''));
            $parts[] = $name !== '' ? $label.': '.$name : $label;
        }

        return $parts !== [] ? implode(' · ', $parts) : null;
    }

    /**
     * Parse optional duration inputs (minutes + seconds, or raw seconds) into total seconds.
     */
    public static function parseDurationSeconds(
        mixed $minutes = null,
        mixed $seconds = null,
        mixed $rawSeconds = null,
    ): ?int {
        $hasMin = $minutes !== null && trim((string) $minutes) !== '';
        $hasSec = $seconds !== null && trim((string) $seconds) !== '';

        if ($hasMin || $hasSec) {
            $m = $hasMin ? max(0, (int) $minutes) : 0;
            $s = $hasSec ? max(0, min(59, (int) $seconds)) : 0;

            return ($m * 60) + $s;
        }

        if ($rawSeconds !== null && trim((string) $rawSeconds) !== '') {
            return max(0, (int) $rawSeconds);
        }

        return null;
    }

    public static function formatDuration(?int $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }

        $total = max(0, $seconds);

        return sprintf('%d:%02d', intdiv($total, 60), $total % 60);
    }

    /**
     * Resolve and validate remarks for a manual call log according to its call status.
     *
     * @throws \InvalidArgumentException
     */
    public static function resolveAndValidateRemarks(?string $callStatus, ?string $rawRemarks): string
    {
        $statusKey = strtolower(trim((string) $callStatus)) ?: CallWrapupService::CALL_STATUS_CONNECTED;
        $meta = CallWrapupService::callStatusMeta($statusKey)
            ?: CallWrapupService::callStatusMeta(CallWrapupService::CALL_STATUS_CONNECTED);

        $remarks = trim((string) $rawRemarks);

        if ($remarks === '' && ! empty($meta['default_remark'])) {
            $remarks = (string) $meta['default_remark'];
        }

        if (! CallWrapupService::remarksAreHuman($remarks)) {
            throw new \InvalidArgumentException(
                'Write what happened on this call (at least '.CallWrapupService::MIN_REMARKS.' characters).'
            );
        }

        return mb_substr($remarks, 0, 1000);
    }

    public static function whatsappStatusLabel(?string $status): ?string
    {
        return match (strtolower(trim((string) $status))) {
            CallWrapupWhatsAppService::STATUS_SENT => 'WA Sent',
            CallWrapupWhatsAppService::STATUS_ALREADY_SENT => 'WA Already Sent',
            CallWrapupWhatsAppService::STATUS_SKIPPED => 'WA Skipped',
            CallWrapupWhatsAppService::STATUS_FAILED => 'WA Failed',
            default => null,
        };
    }

    /**
     * Strip any new wrap-up columns that do not yet exist in the target table.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public static function filterExistingWrapupColumns(string $table, array $attributes): array
    {
        foreach (self::WRAPUP_COLUMNS as $col) {
            if (array_key_exists($col, $attributes) && ! Schema::hasColumn($table, $col)) {
                unset($attributes[$col]);
            }
        }

        return $attributes;
    }

    /**
     * Persist a WhatsApp execution result returned by CallWrapupWhatsAppService::executePlanForTarget().
     *
     * @param  array{
     *     status: string,
     *     warning: ?string,
     *     wa_message_id?: ?string,
     *     body?: ?string,
     *     skip_reason?: ?string,
     *     error?: ?string,
     * }  $result
     */
    public function persistWhatsAppOutcome(Model $followup, array $result): void
    {
        $table = $followup->getTable();
        if (! Schema::hasColumn($table, 'whatsapp_status')) {
            return;
        }

        $status = (string) ($result['status'] ?? CallWrapupWhatsAppService::STATUS_NOT_APPLICABLE);
        $skipReason = isset($result['skip_reason']) ? trim((string) $result['skip_reason']) : '';
        $error = isset($result['error']) ? trim((string) $result['error']) : '';

        $attrs = self::filterExistingWrapupColumns($table, [
            'whatsapp_status' => $status,
            'whatsapp_sent_at' => $status === CallWrapupWhatsAppService::STATUS_SENT ? now() : null,
            'whatsapp_message_id' => $result['wa_message_id'] ?? null,
            'whatsapp_body' => $result['body'] ?? null,
            'whatsapp_skip_reason' => $skipReason !== '' ? mb_substr($skipReason, 0, 500) : null,
            'whatsapp_error' => $error !== '' ? mb_substr($error, 0, 500) : null,
        ]);

        if ($attrs === []) {
            return;
        }

        $followup->fill($attrs);
        $followup->save();
    }
}
