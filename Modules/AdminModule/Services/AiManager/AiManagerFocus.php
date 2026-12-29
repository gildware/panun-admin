<?php

namespace Modules\AdminModule\Services\AiManager;

class AiManagerFocus
{
    /**
     * @return array<string, string>
     */
    public static function ruleMap(): array
    {
        return [
            'lead.no_followup' => 'next_followup_at',
            'lead.followup_overdue' => 'next_followup_at',
            'lead.never_contacted' => 'add_followup',
            'lead.unassigned' => 'handled_by',
            'lead.customer_missing_fields' => 'service_subcategory',
            'lead.booked_without_booking' => 'create_booking',
            'provider.onboarding_pending' => 'provider_approve',
            'booking.accepted_past_schedule' => 'booking_status',
            'booking.followup_overdue' => 'booking_followup',
            'call.awaiting_callback' => 'callback',
            'call.unlinked' => 'link_call',
            'lead.reschedule_loop' => 'add_followup',
            'lead.stuck_unknown' => 'lead_type',
            'lead.provider_missing_fields' => 'district_id',
            'lead.customer_not_hunting' => 'start_hunting',
            'lead.closed_without_reason' => 'remarks',
            'booking.unassigned' => 'assignee_id',
            'booking.no_provider_near_schedule' => 'provider_id',
            'booking.no_followup_scheduled' => 'booking_followup',
            'booking.ongoing_too_long' => 'booking_status',
            'booking.pending_cancellation_stale' => 'booking_status',
            'booking.verification_pending' => 'booking_status',
            'booking.reopen_unresolved' => 'booking_status',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function stepMap(): array
    {
        return [
            'lead.unknown.call' => 'add_followup',
            'lead.unknown.log_followup' => 'add_followup',
            'lead.unknown.reclassify' => 'remarks',
            'lead.customer.call' => 'zone_id',
            'lead.customer.path_decided' => 'remarks',
            'lead.customer.create_booking' => 'create_booking',
            'booking.post_create.first_followup' => 'booking_followup',
            'booking.touchpoint.booking_day' => 'booking_followup',
            'booking.touchpoint.day_before' => 'booking_followup',
            'booking.touchpoint.service_day' => 'booking_status',
        ];
    }

    public static function forRule(string $ruleKey, ?string $override = null): string
    {
        $override = trim((string) $override);
        if ($override !== '') {
            return $override;
        }

        return self::ruleMap()[$ruleKey] ?? '';
    }

    public static function forStep(string $stepKey): string
    {
        return self::stepMap()[$stepKey] ?? '';
    }

    public static function url(string $url, string $focus): string
    {
        $focus = trim($focus);
        if ($url === '' || $focus === '') {
            return $url;
        }

        $parts = parse_url($url);
        $query = [];
        if (! empty($parts['query'])) {
            parse_str($parts['query'], $query);
        }
        $query['focus'] = $focus;

        $built = '';
        if (! empty($parts['scheme']) && ! empty($parts['host'])) {
            $built .= $parts['scheme'].'://'.$parts['host'];
            if (! empty($parts['port'])) {
                $built .= ':'.$parts['port'];
            }
        }
        $built .= $parts['path'] ?? '';
        $built .= '?'.http_build_query($query);
        if (! empty($parts['fragment'])) {
            $built .= '#'.$parts['fragment'];
        }

        return $built;
    }
}
