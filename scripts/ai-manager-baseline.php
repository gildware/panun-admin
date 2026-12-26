<?php

/**
 * Read-only baseline for the AI Manager proposal.
 * Usage: php scripts/ai-manager-baseline.php
 * Runs SELECT queries only and prints JSON.
 */

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Services\LeadOpenStatusService;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$now = now();
$out = [];
$m = function (string $key, callable $fn) use (&$out) {
    try {
        $out[$key] = $fn();
    } catch (\Throwable $e) {
        $out[$key] = 'ERROR: ' . substr($e->getMessage(), 0, 160);
    }
};

$openLeads = function () {
    $q = Lead::query();
    app(LeadOpenStatusService::class)->restrictQueryToOpenLeads($q);
    return $q;
};
$unassigned = function ($q) {
    return $q->where(function ($w) {
        $w->whereNull('handled_by')->orWhereIn('handled_by', ['', '0'])->orWhereRaw('LOWER(handled_by) = ?', ['ai']);
    });
};

$m('data_latest', fn () => [
    'lead_created' => (string) DB::table('leads')->max('created_at'),
    'call_started' => (string) DB::table('superfone_calls')->max('started_at'),
    'booking_created' => (string) DB::table('bookings')->max('created_at'),
]);
$m('now', fn () => (string) $now);

$m('leads_total', fn () => DB::table('leads')->whereNull('deleted_at')->count());
$m('leads_open', fn () => $openLeads()->count());
$m('leads_open_no_followup', fn () => $openLeads()->whereNull('next_followup_at')->count());
$m('leads_open_followup_overdue_1h', fn () => $openLeads()->where('next_followup_at', '<', $now->copy()->subHour())->count());
$m('leads_open_followup_overdue_24h', fn () => $openLeads()->where('next_followup_at', '<', $now->copy()->subDay())->count());
$m('leads_open_unassigned', fn () => $unassigned($openLeads())->count());
$m('leads_open_unassigned_over_30m', fn () => $unassigned($openLeads())->where('date_time_of_lead_received', '<', $now->copy()->subMinutes(30))->count());
$m('leads_open_never_contacted_over_24h', fn () => $openLeads()
    ->where('date_time_of_lead_received', '<', $now->copy()->subDay())
    ->whereNotExists(fn ($s) => $s->selectRaw('1')->from('lead_followups')->whereColumn('lead_followups.lead_id', 'leads.id')->where('followup_status', 'taken'))
    ->whereNotExists(fn ($s) => $s->selectRaw('1')->from('superfone_calls')->whereColumn('superfone_calls.lead_id', 'leads.id')->where('outcome', 'answered'))
    ->count());
$m('leads_open_unknown_type', fn () => $openLeads()->where('lead_type', 'unknown')->count());

$m('customer_leads_open_missing_fields', function () use ($openLeads) {
    $ids = $openLeads()->where('lead_type', 'customer')->pluck('id');
    $res = ['checked' => $ids->count(), 'zone' => 0, 'area' => 0, 'service_category' => 0, 'estimated_service_at' => 0, 'any_missing' => 0];
    foreach ($ids->chunk(500) as $chunk) {
        $latest = DB::table('lead_type_histories as h')
            ->whereIn('h.lead_id', $chunk)->where('h.type', 'customer')
            ->whereRaw('h.id = (SELECT MAX(id) FROM lead_type_histories x WHERE x.lead_id = h.lead_id AND x.type = ?)', ['customer'])
            ->get(['h.lead_id', 'h.data'])->keyBy('lead_id');
        foreach ($chunk as $id) {
            $d = isset($latest[$id]) ? (json_decode($latest[$id]->data, true) ?: []) : [];
            $miss = false;
            foreach (['zone_id' => 'zone', 'area_id' => 'area', 'service_category' => 'service_category', 'estimated_service_at' => 'estimated_service_at'] as $k => $label) {
                if (empty($d[$k])) { $res[$label]++; $miss = true; }
            }
            if ($miss) $res['any_missing']++;
        }
    }
    return $res;
});

$m('customer_leads_booked_without_booking', function () {
    $bookedIds = DB::table('customer_lead_statuses')->whereRaw('LOWER(base_type) IN (?, ?)', ['booked', 'completed'])->pluck('id')->map(fn ($v) => (int) $v)->all();
    if (!$bookedIds) return 0;
    $count = 0;
    DB::table('leads')->whereNull('deleted_at')->where('lead_type', 'customer')->select('id')->orderBy('id')
        ->chunk(1000, function ($rows) use (&$count, $bookedIds) {
            $ids = $rows->pluck('id');
            $latest = DB::table('lead_type_histories as h')->whereIn('h.lead_id', $ids)->where('h.type', 'customer')
                ->whereRaw('h.id = (SELECT MAX(id) FROM lead_type_histories x WHERE x.lead_id = h.lead_id AND x.type = ?)', ['customer'])
                ->get(['h.lead_id', 'h.data'])->keyBy('lead_id');
            $withBooking = DB::table('bookings')->whereIn('lead_id', $ids)->whereNull('deleted_at')->pluck('lead_id')->flip();
            foreach ($ids as $id) {
                $d = isset($latest[$id]) ? (json_decode($latest[$id]->data, true) ?: []) : [];
                if (in_array((int) ($d['customer_lead_status_id'] ?? 0), $bookedIds, true) && empty($d['booking_id']) && !isset($withBooking[$id])) $count++;
            }
        });
    return $count;
});

$active = fn () => DB::table('bookings')->whereNull('deleted_at')
    ->whereIn('booking_status', ['pending', 'accepted', 'ongoing', 'on_hold'])->whereNull('customer_non_responsive_at');
$m('bookings_active', fn () => $active()->count());
$m('bookings_active_unassigned', fn () => $active()->whereNull('assignee_id')->count());
foreach (['customer', 'provider'] as $party) {
    $m("bookings_active_no_{$party}_followup", fn () => $active()->whereNotExists(fn ($s) => $s->selectRaw('1')->from('booking_followups')
        ->whereColumn('booking_followups.booking_id', 'bookings.id')->where('for', $party)->where('status', 'scheduled'))->count());
}
$m('booking_followups_overdue_1h', fn () => DB::table('booking_followups')->join('bookings', 'bookings.id', '=', 'booking_followups.booking_id')
    ->whereNull('bookings.deleted_at')->whereIn('bookings.booking_status', ['pending', 'accepted', 'ongoing', 'on_hold'])
    ->where('booking_followups.status', 'scheduled')->where('booking_followups.date', '<', $now->copy()->subHour())->count());
$m('bookings_no_provider_within_24h_or_past', fn () => $active()->whereNull('provider_id')->where('service_schedule', '<', $now->copy()->addDay())->count());
$m('bookings_accepted_past_schedule_2h', fn () => DB::table('bookings')->whereNull('deleted_at')->where('booking_status', 'accepted')
    ->where('service_schedule', '<', $now->copy()->subHours(2))->count());
$m('bookings_pending_cancellation', fn () => DB::table('bookings')->whereNull('deleted_at')->where('booking_status', 'pending_cancellation')->count());

$m('calls_last_30d', fn () => DB::table('superfone_calls')->whereNull('deleted_at')->where('started_at', '>=', $now->copy()->subDays(30))->count());
$m('calls_awaiting_callback_over_30m', fn () => SuperfoneCall::query()->awaitingCallback()->where('started_at', '<', $now->copy()->subMinutes(30))->count());
$m('calls_awaiting_callback_last_7d', fn () => SuperfoneCall::query()->awaitingCallback()->where('started_at', '>=', $now->copy()->subDays(7))->count());
$unlinked = fn () => DB::table('superfone_calls')->whereNull('deleted_at')->whereNull('lead_id')->whereNull('provider_id')->whereNull('booking_id')
    ->where(fn ($w) => $w->whereNull('manual_unmatched')->orWhere('manual_unmatched', 0));
$m('calls_unlinked_all', fn () => $unlinked()->count());
$m('calls_unlinked_last_30d', fn () => $unlinked()->where('started_at', '>=', $now->copy()->subDays(30))->count());

$m('tasks_open_overdue', function () use ($now) {
    $closed = DB::table('task_columns')->whereNull('deleted_at')->whereRaw("LOWER(TRIM(name)) IN ('done','complete','completed','closed')")->pluck('id');
    return DB::table('task_tickets')->whereNull('deleted_at')->whereNotIn('column_id', $closed)->whereDate('end_date', '<', $now->toDateString())->count();
});

$m('whatsapp_human_waiting', fn () => DB::table('whatsapp_users')->whereNotNull('human_support_requested_at')->count());
$m('whatsapp_unread_inbound_over_1h', fn () => DB::table('whatsapp_messages')->where('direction', 'IN')->whereNull('admin_seen_at')
    ->where('created_at', '<', $now->copy()->subHour())->count());
$m('whatsapp_drafts_not_converted_2h', fn () => DB::table('whatsapp_bookings')->whereIn('status', ['DRAFT', 'TENTATIVE_PENDING_HUMAN'])
    ->whereNull('system_booking_id')->where('created_at', '<', $now->copy()->subHours(2))->count());

$m('provider_onboarding_pending', fn () => DB::table('providers')->whereNull('deleted_at')->where('is_approved', 2)->count());
$m('admin_employees_active', fn () => DB::table('users')->whereNull('deleted_at')->where('user_type', 'admin-employee')->where('is_active', 1)->count());
$m('admin_get_pages', fn () => collect(Route::getRoutes())->filter(fn ($r) => in_array('GET', $r->methods())
    && str_starts_with((string) $r->getName(), 'admin.') && !str_contains($r->uri(), '{'))->count());

echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
