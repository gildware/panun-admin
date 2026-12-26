<?php

/**
 * Read-only detail breakdown for the AI Manager proposal (counts only, no personal data).
 */

use Illuminate\Support\Facades\DB;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$now = now();
$out = [];
$m = function (string $k, callable $f) use (&$out) {
    try { $out[$k] = $f(); } catch (\Throwable $e) { $out[$k] = 'ERROR: ' . substr($e->getMessage(), 0, 160); }
};

// ---- WhatsApp drafts
$drafts = fn () => DB::table('whatsapp_bookings')->whereIn('status', ['DRAFT', 'TENTATIVE_PENDING_HUMAN'])->whereNull('system_booking_id');
$m('drafts_by_status', fn () => $drafts()->select('status', DB::raw('count(*) c'))->groupBy('status')->pluck('c', 'status'));
$m('drafts_by_age', fn () => [
    '2h-24h' => $drafts()->where('created_at', '<', $now->copy()->subHours(2))->where('created_at', '>=', $now->copy()->subDay())->count(),
    '1-7d' => $drafts()->where('created_at', '<', $now->copy()->subDay())->where('created_at', '>=', $now->copy()->subDays(7))->count(),
    '7-30d' => $drafts()->where('created_at', '<', $now->copy()->subDays(7))->where('created_at', '>=', $now->copy()->subDays(30))->count(),
    '30d+' => $drafts()->where('created_at', '<', $now->copy()->subDays(30))->count(),
]);
$m('drafts_total_incl_recent', fn () => $drafts()->count());
$m('drafts_with_lead_linked', fn () => $drafts()->where('created_at', '<', $now->copy()->subHours(2))->whereNotNull('lead_id')->count());
$m('drafts_missing_key_fields', fn () => [
    'no_service' => $drafts()->where('created_at', '<', $now->copy()->subHours(2))->where(fn ($w) => $w->whereNull('service')->orWhere('service', ''))->count(),
    'no_address' => $drafts()->where('created_at', '<', $now->copy()->subHours(2))->where(fn ($w) => $w->whereNull('address')->orWhere('address', ''))->count(),
    'no_datetime' => $drafts()->where('created_at', '<', $now->copy()->subHours(2))->where(fn ($w) => $w->whereNull('prefered_datetime')->orWhere('prefered_datetime', ''))->count(),
]);
$m('drafts_older2h_phone_has_system_booking_later', fn () => $drafts()->where('whatsapp_bookings.created_at', '<', $now->copy()->subHours(2))
    ->whereExists(fn ($s) => $s->selectRaw('1')->from('whatsapp_bookings as w2')->whereColumn('w2.phone', 'whatsapp_bookings.phone')
        ->whereNotNull('w2.system_booking_id')->whereColumn('w2.created_at', '>', 'whatsapp_bookings.created_at'))->count());
$m('drafts_older2h_distinct_phones', fn () => $drafts()->where('created_at', '<', $now->copy()->subHours(2))->distinct()->count('phone'));

// ---- WhatsApp human waiting
$h = fn () => DB::table('whatsapp_users')->whereNotNull('human_support_requested_at');
$m('human_waiting_total', fn () => $h()->count());
$m('human_waiting_age', fn () => $h()->get(['human_support_requested_at'])->map(function ($r) use ($now) {
    $mins = $now->diffInMinutes(\Carbon\Carbon::parse($r->human_support_requested_at));
    return $mins < 15 ? '<15m' : ($mins < 60 ? '15-60m' : ($mins < 1440 ? '1-24h' : '1d+'));
})->countBy());
$m('human_waiting_handled_by', fn () => $h()->get(['handled_by'])->map(fn ($r) => (!$r->handled_by || $r->handled_by === '0' || $r->handled_by === '') ? 'nobody' : (strtoupper($r->handled_by) === 'AI' ? 'AI' : 'human'))->countBy());
$m('human_waiting_last_message_direction', fn () => $h()->get(['phone'])->map(function ($r) {
    $d = DB::table('whatsapp_messages')->where('phone', $r->phone)->orderByDesc('id')->value('direction');
    return $d ?: 'none';
})->countBy());

echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
