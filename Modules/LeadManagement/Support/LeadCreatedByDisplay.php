<?php

namespace Modules\LeadManagement\Support;

use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\Source;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\UserManagement\Entities\User;

class LeadCreatedByDisplay
{
    public const ORIGIN_MANUAL = 'manual';

    public const ORIGIN_CALL = 'call';

    /**
     * @return array{name: ?string, initials: string, origin: ?string, origin_label: ?string}
     */
    public static function forLead(Lead $lead): array
    {
        $lead->loadMissing(['createdBy', 'source']);

        $call = self::originatingCall($lead);
        $fromCall = self::originatedFromCall($lead, $call);
        $user = $lead->createdBy;

        if (! $user && $fromCall && $call?->employee_user_id) {
            $user = User::query()->find($call->employee_user_id);
        }

        $name = self::personName($user);
        if (! $name && $call) {
            $staffName = trim((string) ($call->staff_name ?? ''));
            $name = $staffName !== '' ? $staffName : null;
        }

        $origin = $fromCall
            ? self::ORIGIN_CALL
            : ($lead->created_by ? self::ORIGIN_MANUAL : null);

        return [
            'name' => $name,
            'initials' => self::initials($name),
            'origin' => $origin,
            'origin_label' => self::originLabel($origin),
        ];
    }

    public static function originatedFromCall(Lead $lead, ?SuperfoneCall $call = null): bool
    {
        $remarks = (string) ($lead->remarks ?? '');
        if (str_contains($remarks, 'Superfone call')) {
            return true;
        }

        $sourceName = strtolower(trim((string) ($lead->source?->name ?? '')));
        if ($sourceName !== strtolower(Source::NAME_SUPERFONE)) {
            return false;
        }

        if (! $lead->created_by) {
            return true;
        }

        $call ??= self::originatingCall($lead);
        if (! $call) {
            return false;
        }

        $leadAt = $lead->created_at;
        $callAt = $call->started_at ?? $call->created_at;
        if (! $leadAt || ! $callAt) {
            return (string) $call->employee_user_id === (string) $lead->created_by;
        }

        return abs($leadAt->diffInSeconds($callAt)) <= 600;
    }

    private static function originatingCall(Lead $lead): ?SuperfoneCall
    {
        if (! $lead->id) {
            return null;
        }

        return SuperfoneCall::query()
            ->where('lead_id', $lead->id)
            ->orderBy('started_at')
            ->orderBy('id')
            ->first();
    }

    private static function personName(?User $user): ?string
    {
        if (! $user) {
            return null;
        }

        $fullName = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));

        return $fullName !== '' ? $fullName : ($user->email ?: null);
    }

    private static function initials(?string $name): string
    {
        $name = trim((string) $name);
        if ($name === '') {
            return '—';
        }

        $parts = preg_split('/\s+/', $name) ?: [];

        return strtoupper(mb_substr($parts[0], 0, 1).(isset($parts[1]) ? mb_substr($parts[1], 0, 1) : ''));
    }

    private static function originLabel(?string $origin): ?string
    {
        return match ($origin) {
            self::ORIGIN_CALL => translate('Created_from_call') ?: 'From call',
            self::ORIGIN_MANUAL => translate('Created_manually') ?: 'Manual',
            default => null,
        };
    }
}
