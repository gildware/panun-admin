<?php

namespace Modules\AdminModule\Services;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\AdminModule\Entities\StaffActivityLog;
use Modules\UserManagement\Entities\User;

class StaffActivityTracker
{
    private const DEDUPE_WINDOW_SECONDS = 60;

    public function __construct(
        private readonly EmployeeShiftService $shiftService,
        private readonly ImpersonationService $impersonation,
    ) {}

    /**
     * Log a page/record view or lookup for an admin staff member.
     * Automatically skips during Super Admin impersonation and dedupes within 60s.
     *
     * @param  array<string, mixed>  $meta
     */
    public function log(
        ?User $user,
        string $category,
        string $eventType,
        ?string $subjectType = null,
        int|string|null $subjectId = null,
        ?string $phoneDigits = null,
        ?string $urlPath = null,
        array $meta = []
    ): ?StaffActivityLog {
        if (! $user instanceof User) {
            return null;
        }
        if (! in_array($user->user_type, ADMIN_USER_TYPES, true)) {
            return null;
        }
        if ($this->impersonation->isActive()) {
            return null;
        }
        if (! Schema::hasTable('staff_activity_logs')) {
            return null;
        }

        $now = now();
        $subjectIdStr = $subjectId !== null && $subjectId !== '' ? Str::limit((string) $subjectId, 64, '') : null;
        $normalizedPhone = self::normalizePhoneDigits($phoneDigits);
        $cleanPath = $urlPath !== null ? Str::limit(trim($urlPath), 255, '') : null;

        // Deduplicate rapid repeated views/lookups of the same subject within 60s
        if (in_array($category, [StaffActivityLog::CATEGORY_VIEW, StaffActivityLog::CATEGORY_LOOKUP], true)
            && ($subjectIdStr !== null || $normalizedPhone !== null)) {
            $recentQuery = StaffActivityLog::query()
                ->where('user_id', (string) $user->id)
                ->where('event_type', $eventType)
                ->where('occurred_at', '>=', $now->copy()->subSeconds(self::DEDUPE_WINDOW_SECONDS))
                ->orderByDesc('occurred_at');

            if ($subjectType !== null && $subjectIdStr !== null) {
                $recentQuery->where('subject_type', $subjectType)->where('subject_id', $subjectIdStr);
            } elseif ($normalizedPhone !== null) {
                $recentQuery->where('phone_digits', $normalizedPhone);
            }

            $recent = $recentQuery->first();
            if ($recent) {
                if ($normalizedPhone && ! $recent->phone_digits) {
                    $recent->phone_digits = $normalizedPhone;
                    $recent->save();
                }

                return $recent;
            }
        }

        $shiftContext = $this->shiftService->shiftContextAt($user, $now);

        if (empty($meta['device'])) {
            $detected = $this->detectCurrentRequestDevice($user);
            if ($detected !== null) {
                $meta['device'] = $detected['device_type'];
                if (! empty($detected['device_label'])) {
                    $meta['device_label'] = $detected['device_label'];
                }
            }
        }

        return StaffActivityLog::query()->create([
            'user_id' => (string) $user->id,
            'occurred_at' => $now,
            'shift_context' => $shiftContext,
            'category' => $category,
            'event_type' => $eventType,
            'subject_type' => $subjectType,
            'subject_id' => $subjectIdStr,
            'phone_digits' => $normalizedPhone,
            'url_path' => $cleanPath,
            'dwell_seconds' => 0,
            'meta' => $meta === [] ? null : $meta,
        ]);
    }

    public function logLeadView(?User $user, int|string $leadId, ?string $phone = null, ?string $urlPath = null, array $meta = []): void
    {
        $this->log(
            user: $user,
            category: StaffActivityLog::CATEGORY_VIEW,
            eventType: 'lead.viewed',
            subjectType: 'lead',
            subjectId: $leadId,
            phoneDigits: $phone,
            urlPath: $urlPath ?: '/admin/lead/'.$leadId,
            meta: $meta
        );
    }

    public function logBookingView(?User $user, string $bookingId, ?string $phone = null, ?string $urlPath = null, array $meta = []): void
    {
        $this->log(
            user: $user,
            category: StaffActivityLog::CATEGORY_VIEW,
            eventType: 'booking.viewed',
            subjectType: 'booking',
            subjectId: $bookingId,
            phoneDigits: $phone,
            urlPath: $urlPath ?: '/admin/booking/details/'.$bookingId,
            meta: $meta
        );
    }

    public function logPhoneLookup(?User $user, string $rawPhone, array $matchedMeta = []): void
    {
        $subjectType = null;
        $subjectId = null;
        if (! empty($matchedMeta['lead_id'])) {
            $subjectType = 'lead';
            $subjectId = (string) $matchedMeta['lead_id'];
        } elseif (! empty($matchedMeta['booking_id'])) {
            $subjectType = 'booking';
            $subjectId = (string) $matchedMeta['booking_id'];
        } elseif (! empty($matchedMeta['provider_id'])) {
            $subjectType = 'provider';
            $subjectId = (string) $matchedMeta['provider_id'];
        }

        $this->log(
            user: $user,
            category: StaffActivityLog::CATEGORY_LOOKUP,
            eventType: 'phone_lookup.searched',
            subjectType: $subjectType,
            subjectId: $subjectId,
            phoneDigits: $rawPhone,
            urlPath: '/admin/dashboard/phone-lookup',
            meta: $matchedMeta
        );
    }

    public function logCallView(?User $user, int|string $callId, ?string $phone = null, ?int $leadId = null, string $eventType = 'call.viewed'): void
    {
        $this->log(
            user: $user,
            category: StaffActivityLog::CATEGORY_VIEW,
            eventType: $eventType,
            subjectType: 'call',
            subjectId: $callId,
            phoneDigits: $phone,
            urlPath: '/admin/calls/'.$callId,
            meta: $leadId ? ['lead_id' => $leadId] : []
        );
    }

    public function logWhatsAppThreadOpen(?User $user, string $phone, ?int $leadId = null): void
    {
        $this->log(
            user: $user,
            category: StaffActivityLog::CATEGORY_VIEW,
            eventType: 'whatsapp.thread_opened',
            subjectType: 'whatsapp_thread',
            subjectId: self::normalizePhoneDigits($phone) ?: $phone,
            phoneDigits: $phone,
            urlPath: '/admin/social-inbox',
            meta: $leadId ? ['lead_id' => $leadId] : []
        );
    }

    public function logAuth(?User $user, string $eventType, ?string $ip = null, ?string $deviceType = null, array $extra = []): void
    {
        $this->log(
            user: $user,
            category: StaffActivityLog::CATEGORY_AUTH,
            eventType: $eventType,
            subjectType: null,
            subjectId: null,
            phoneDigits: null,
            urlPath: $eventType === 'auth.login' ? '/admin/auth/login' : '/admin/auth/logout',
            meta: array_filter(array_merge([
                'ip' => $ip,
                'device' => $deviceType,
            ], $extra), fn ($v) => $v !== null && $v !== '')
        );
    }

    /**
     * Increment active dwell_seconds on the most recent view matching the user's current URL path.
     * Starts a fresh view session if the user returned to an already-open tab after >5m or after viewing another page.
     */
    public function accumulateDwell(?User $user, ?string $urlPath, int $seconds): void
    {
        if (! $user instanceof User || $seconds <= 0 || ! $urlPath || $this->impersonation->isActive()) {
            return;
        }
        if (! Schema::hasTable('staff_activity_logs')) {
            return;
        }

        $cleanPath = Str::limit(trim(parse_url($urlPath, PHP_URL_PATH) ?: $urlPath), 255, '');
        if ($cleanPath === '') {
            return;
        }

        $now = now();
        $delta = min(120, $seconds);

        $latest = StaffActivityLog::query()
            ->where('user_id', (string) $user->id)
            ->where('category', StaffActivityLog::CATEGORY_VIEW)
            ->where('url_path', $cleanPath)
            ->where('occurred_at', '>=', $now->copy()->subHours(2))
            ->orderByDesc('occurred_at')
            ->first();

        if (! $latest) {
            return;
        }

        $lastTouched = $latest->updated_at ?? $latest->occurred_at;
        $gapSinceLastTouch = $lastTouched ? max(0, (int) $lastTouched->diffInSeconds($now, false)) : 0;
        $viewedAnotherPageAfter = $lastTouched
            ? StaffActivityLog::query()
                ->where('user_id', (string) $user->id)
                ->where('category', StaffActivityLog::CATEGORY_VIEW)
                ->where('id', '!=', $latest->id)
                ->where('url_path', '!=', $cleanPath)
                ->where('occurred_at', '>', $lastTouched)
                ->exists()
            : false;

        if ($gapSinceLastTouch > 300 || $viewedAnotherPageAfter) {
            $startedAt = $now->copy()->subSeconds($delta);
            $meta = is_array($latest->meta) ? $latest->meta : [];
            $meta['resumed_tab'] = true;

            StaffActivityLog::query()->create([
                'user_id' => (string) $user->id,
                'occurred_at' => $startedAt,
                'shift_context' => $this->shiftService->shiftContextAt($user, $startedAt),
                'category' => $latest->category,
                'event_type' => $latest->event_type,
                'subject_type' => $latest->subject_type,
                'subject_id' => $latest->subject_id,
                'phone_digits' => $latest->phone_digits,
                'url_path' => $latest->url_path,
                'dwell_seconds' => $delta,
                'meta' => $meta,
            ]);

            return;
        }

        $latest->increment('dwell_seconds', $delta);
    }

    /**
     * Resolve device type ('desktop' | 'mobile') for the current HTTP request,
     * preferring the verified StaffActiveDevice record for this session (which catches Desktop-Site spoofing).
     *
     * @return array{device_type: string, device_label: ?string}|null
     */
    private function detectCurrentRequestDevice(User $user): ?array
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return null;
        }

        $req = request();
        if (! $req) {
            return null;
        }

        $sessionId = $req->hasSession() ? $req->session()->getId() : null;
        if ($sessionId && Schema::hasTable('staff_active_devices')) {
            $active = \Modules\AdminModule\Entities\StaffActiveDevice::query()
                ->where('user_id', (string) $user->id)
                ->where('session_id', $sessionId)
                ->orderByDesc('last_seen_at')
                ->first();

            if ($active) {
                return [
                    'device_type' => (string) $active->device_type,
                    'device_label' => $active->device_label,
                ];
            }
        }

        $ua = trim((string) $req->userAgent());
        if ($ua === '' && $req->header('Sec-CH-UA-Mobile') === null) {
            return null;
        }

        $resolved = app(StaffDeviceService::class)->resolveDevice($req);

        return [
            'device_type' => $resolved['device_type'],
            'device_label' => $resolved['device_label'],
        ];
    }

    public static function normalizePhoneDigits(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) >= 10) {
            return substr($digits, -10);
        }

        return strlen($digits) >= 7 ? $digits : null;
    }
}
