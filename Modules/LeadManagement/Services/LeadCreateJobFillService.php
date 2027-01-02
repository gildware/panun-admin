<?php

namespace Modules\LeadManagement\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\CategoryManagement\Entities\Category;
use Modules\LeadManagement\Entities\CustomerLeadArea;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadTypeHistory;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Support\LeadProgressCatalog;
use Modules\WhatsAppModule\Entities\WhatsAppBooking;
use Modules\ZoneManagement\Entities\Zone;

class LeadCreateJobFillService
{
    /**
     * Fill blank customer job fields from the remarks staff already typed.
     *
     * @param  array<string, mixed>  $details
     * @return array{details: array<string, mixed>, urgency: ?string}
     */
    public function complete(array $details, ?string $remarks, ?string $urgency = null): array
    {
        $remarks = trim((string) $remarks);
        $urgency = $this->validUrgency($urgency);

        if ($this->isPlaceholderText($details['service_description'] ?? null)) {
            $details['service_description'] = null;
        }

        if ($remarks !== '' && ! $this->isPlaceholderText($remarks) && ! $this->filled($details['service_description'] ?? null)) {
            $details['service_description'] = $remarks;
        }

        if ($remarks === '' || $this->isPlaceholderText($remarks)) {
            return [
                'details' => $details,
                'urgency' => $urgency ?: $this->inferUrgency('', $details['estimated_service_at'] ?? null),
            ];
        }

        if (! $this->filled($details['zone_id'] ?? null)) {
            $zoneId = $this->matchZoneId($remarks);
            if ($zoneId) {
                $details['zone_id'] = $zoneId;
            }
        }

        $zoneId = $this->filled($details['zone_id'] ?? null) ? (string) $details['zone_id'] : null;

        if ($zoneId && ! $this->filled($details['area_id'] ?? null)) {
            $areaId = $this->matchAreaId($remarks, $zoneId);
            if ($areaId) {
                $details['area_id'] = $areaId;
            }
        }

        if (! $this->filled($details['service_subcategory'] ?? null) || ! $this->filled($details['service_category'] ?? null)) {
            $matched = $this->matchCatalog($remarks, $details['service_category'] ?? null);
            if (! $this->filled($details['service_category'] ?? null) && ! empty($matched['service_category'])) {
                $details['service_category'] = $matched['service_category'];
            }
            if (! $this->filled($details['service_subcategory'] ?? null) && ! empty($matched['service_subcategory'])) {
                $details['service_subcategory'] = $matched['service_subcategory'];
                if (! $this->filled($details['service_category'] ?? null) && ! empty($matched['service_category'])) {
                    $details['service_category'] = $matched['service_category'];
                }
            }
        }

        if (! $this->filled($details['estimated_service_at'] ?? null)) {
            $when = $this->inferEstimatedAt($remarks);
            if ($when) {
                $details['estimated_service_at'] = $when;
            }
        }

        if (! $urgency) {
            $urgency = $this->inferUrgency($remarks, $details['estimated_service_at'] ?? null);
        }

        return ['details' => $details, 'urgency' => $urgency];
    }

    /**
     * Prefill blank customer fields from the call, wrap-up, WhatsApp chat, or booking already on the lead.
     *
     * @param  array<string, mixed>  $details
     * @return array{details: array<string, mixed>, urgency: ?string, story: string}
     */
    public function prefillCustomerDetails(Lead $lead, array $details, ?string $urgency = null): array
    {
        if ($this->isPlaceholderText($details['service_description'] ?? null)) {
            $details['service_description'] = null;
        }
        $details = $this->mergeBookingBlanks($lead, $details);
        $story = $this->storyForLead($lead);
        $filled = $this->completeWithAi($details, $story, $urgency);
        $filled['story'] = $story;

        return $filled;
    }

    /**
     * Keyword fill first, then AI for blanks the words did not match.
     *
     * @param  array<string, mixed>  $details
     * @return array{details: array<string, mixed>, urgency: ?string}
     */
    public function completeWithAi(array $details, ?string $remarks, ?string $urgency = null): array
    {
        $filled = $this->complete($details, $remarks, $urgency);

        return $this->fillBlanksWithAi($filled, trim((string) $remarks));
    }

    public function storyForLead(Lead $lead): string
    {
        $candidates = [];
        $remarks = trim((string) $lead->remarks);
        if ($remarks !== '' && ! $this->isStubRemarks($remarks) && ! $this->isPlaceholderText($remarks)) {
            $candidates[] = $remarks;
        }

        foreach ([$this->callStory($lead), $this->chatStory($lead), $this->bookingStory($lead)] as $story) {
            if ($story !== '') {
                $candidates[] = $story;
            }
        }

        $best = '';
        $bestScore = -1;
        foreach (array_unique($candidates) as $candidate) {
            if ($this->isPlaceholderText($candidate) || $this->isStubRemarks($candidate)) {
                continue;
            }
            $score = $this->storyScore($candidate);
            if ($score > $bestScore || ($score === $bestScore && mb_strlen($candidate) > mb_strlen($best))) {
                $best = $candidate;
                $bestScore = $score;
            }
        }

        return mb_substr(trim($best), 0, 1000);
    }

    public function applyStoryToRemarks(Lead $lead): bool
    {
        if (! $this->isStubRemarks($lead->remarks)) {
            return false;
        }

        $story = $this->storyForLead($lead);
        if ($story === '' || $this->isStubRemarks($story) || $this->isPlaceholderText($story)) {
            return false;
        }

        $lead->remarks = mb_substr($story, 0, 1000);
        $lead->save();

        return true;
    }

    public function repairPlaceholderDetails(Lead $lead): bool
    {
        $changed = $this->applyStoryToRemarks($lead);
        if ($lead->lead_type !== Lead::TYPE_CUSTOMER) {
            return $changed;
        }

        $history = LeadTypeHistory::currentFor((int) $lead->id, Lead::TYPE_CUSTOMER);
        if (! $history || ! is_array($history->data)) {
            return $changed;
        }

        $data = $history->data;
        $current = trim((string) ($data['service_description'] ?? ''));
        if ($current === '' || ! $this->isPlaceholderText($current)) {
            return $changed;
        }

        $story = $this->storyForLead($lead);
        $data['service_description'] = ($story !== '' && ! $this->isPlaceholderText($story)) ? $story : null;
        $history->data = $data;
        $history->save();

        return true;
    }

    public function isPlaceholderText(mixed $value): bool
    {
        $text = trim((string) $value);
        if ($text === '') {
            return true;
        }

        $kept = [];
        foreach (preg_split("/\r\n|\n|\r/", $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $this->isPlaceholderLine($line) || $this->isStubLine($line) || $this->isGreetingLine($line)) {
                continue;
            }
            $kept[] = $line;
        }

        return $kept === [];
    }

    public function cleanJobText(mixed $value): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        $kept = [];
        foreach (preg_split("/\r\n|\n|\r/", $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $this->isPlaceholderLine($line) || $this->isStubLine($line) || $this->isGreetingLine($line)) {
                continue;
            }
            $kept[] = $line;
        }

        return $kept === [] ? null : mb_substr(implode("\n", $kept), 0, 1000);
    }

    public function isStubRemarks(?string $remarks): bool
    {
        $remarks = trim((string) $remarks);
        if ($remarks === '' || $this->isPlaceholderText($remarks)) {
            return true;
        }

        $lines = [];
        foreach (preg_split("/\r\n|\n|\r/", $remarks) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        if ($lines === []) {
            return true;
        }

        foreach ($lines as $line) {
            if (! $this->isStubLine($line)) {
                return false;
            }
        }

        return true;
    }

    public function inferUrgency(string $remarks, mixed $estimatedAt = null): ?string
    {
        $text = mb_strtolower($remarks);
        if ($this->containsAny($text, ['today', 'same day', 'right now', 'asap', 'immediately', 'abhi'])) {
            return 'same_day';
        }
        if ($this->containsAny($text, ['tomorrow', 'kal subah', 'next day'])) {
            return 'next_day';
        }
        if ($this->mentionedWeekday($text) !== null || $this->containsAny($text, ['this week', 'flexible', 'anytime', 'any time'])) {
            return str_contains($text, 'flexible') || str_contains($text, 'anytime') || str_contains($text, 'any time')
                ? 'flexible'
                : 'this_week';
        }

        if (! $this->filled($estimatedAt)) {
            return null;
        }

        try {
            $at = Carbon::parse((string) $estimatedAt);
        } catch (\Throwable) {
            return null;
        }

        if ($at->isToday()) {
            return 'same_day';
        }
        if ($at->isTomorrow()) {
            return 'next_day';
        }
        if ($at->lessThanOrEqualTo(now()->endOfWeek())) {
            return 'this_week';
        }

        return 'flexible';
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private function mergeBookingBlanks(Lead $lead, array $details): array
    {
        $booking = $this->bookingForLead($lead);
        if (! $booking) {
            return $details;
        }

        $service = trim((string) ($booking->service ?? ''));
        $serviceDesc = trim((string) ($booking->service_description ?? ''));
        $address = trim((string) ($booking->address ?? ''));
        $location = trim((string) ($booking->location_hint ?? ''));
        $jobText = $serviceDesc !== '' && ! $this->isPlaceholderText($serviceDesc) ? $serviceDesc : $service;
        if ($this->isPlaceholderText($jobText)) {
            $jobText = '';
        }
        foreach ([$address, $location] as $place) {
            if ($place !== '' && ($jobText === '' || stripos($jobText, $place) === false)) {
                $jobText = $jobText === '' ? $place : $jobText."\n".$place;
            }
        }
        if ($jobText !== '' && ! $this->filled($details['service_description'] ?? null)) {
            $details['service_description'] = mb_substr($jobText, 0, 1000);
        }

        if ($booking->prefered_datetime && ! $this->filled($details['estimated_service_at'] ?? null)) {
            try {
                $at = $booking->prefered_datetime instanceof Carbon
                    ? $booking->prefered_datetime
                    : Carbon::parse((string) $booking->prefered_datetime);
                $details['estimated_service_at'] = $at->format('Y-m-d\TH:i');
            } catch (\Throwable) {
            }
        }

        $prefill = is_array($booking->admin_prefill_json) ? $booking->admin_prefill_json : [];
        foreach ([
            'zone_id' => 'zone_id',
            'category_id' => 'service_category',
            'sub_category_id' => 'service_subcategory',
            'service_id' => 'service_name',
            'variant_key' => 'variant_key',
        ] as $from => $to) {
            $value = trim((string) ($prefill[$from] ?? ''));
            if ($value !== '' && ! $this->filled($details[$to] ?? null)) {
                $details[$to] = $value;
            }
        }

        return $details;
    }

    private function callStory(Lead $lead): string
    {
        try {
            if (! Schema::hasTable('superfone_calls')) {
                return '';
            }

            $calls = SuperfoneCall::query()
                ->where('lead_id', $lead->id)
                ->orderByDesc('id')
                ->limit(8)
                ->get(['wrapup_remarks', 'summary_text']);
        } catch (\Throwable) {
            return '';
        }

        foreach ($calls as $call) {
            $wrap = trim((string) $call->wrapup_remarks);
            if ($wrap !== '' && ! $this->isStubRemarks($wrap) && CallWrapupService::remarksAreHuman($wrap, $call->summary_text)) {
                return $wrap;
            }
            $summary = trim((string) $call->summary_text);
            if ($summary !== '' && ! $this->isStubRemarks($summary)) {
                return $summary;
            }
            if ($wrap !== '' && ! $this->isStubRemarks($wrap)) {
                return $wrap;
            }
        }

        return '';
    }

    private function chatStory(Lead $lead): string
    {
        try {
            $messages = app(LeadEvidenceService::class)->messages($lead);
        } catch (\Throwable) {
            return '';
        }

        $texts = [];
        foreach ($messages as $message) {
            if (strtoupper((string) ($message->direction ?? '')) !== 'IN') {
                continue;
            }
            $text = trim((string) ($message->message_text ?? ''));
            if (mb_strlen($text) < 8 || $this->isPlaceholderLine($text) || $this->isGreetingLine($text)) {
                continue;
            }
            $texts[] = $text;
        }

        $story = mb_substr(trim(implode("\n", array_slice($texts, -8))), 0, 1000);

        return $this->isPlaceholderText($story) ? '' : $story;
    }

    private function bookingStory(Lead $lead): string
    {
        $booking = $this->bookingForLead($lead);
        if (! $booking) {
            return '';
        }

        $serviceDesc = trim((string) ($booking->service_description ?? ''));
        $parts = array_filter([
            trim((string) ($booking->service ?? '')),
            $this->isPlaceholderText($serviceDesc) ? '' : $serviceDesc,
            trim((string) ($booking->address ?? '')),
            trim((string) ($booking->location_hint ?? '')),
            trim((string) ($booking->district ?? '')),
            $booking->prefered_datetime ? 'Preferred time: '.$booking->prefered_datetime : '',
        ]);

        return mb_substr(trim(implode("\n", $parts)), 0, 1000);
    }

    private function bookingForLead(Lead $lead): ?WhatsAppBooking
    {
        try {
            $table = (new WhatsAppBooking)->getTable();
            if (! Schema::hasTable($table)) {
                return null;
            }

            $query = WhatsAppBooking::query()->orderByDesc('id');
            if (Schema::hasColumn($table, 'lead_id')) {
                $booking = (clone $query)->where('lead_id', $lead->id)->first();
                if ($booking) {
                    return $booking;
                }
            }

            $digits = preg_replace('/\D+/', '', (string) $lead->phone_number) ?: '';
            $last10 = strlen($digits) >= 10 ? substr($digits, -10) : $digits;
            if ($last10 === '') {
                return null;
            }

            return $query->where('phone', 'like', '%'.$last10)->first();
        } catch (\Throwable) {
            return null;
        }
    }

    private function storyScore(string $story): int
    {
        $filled = $this->complete([], $story, null);
        $details = $filled['details'];
        $score = 0;
        foreach (['zone_id', 'area_id', 'service_category', 'service_subcategory', 'estimated_service_at', 'service_description'] as $key) {
            if ($this->filled($details[$key] ?? null)) {
                $score += $key === 'service_description' ? 1 : 3;
            }
        }
        if ($filled['urgency']) {
            $score += 2;
        }

        return $score;
    }

    private function isStubLine(string $line): bool
    {
        $line = mb_strtolower(trim($line));
        $patterns = [
            '/^created from an unmatched superfone call\.?$/',
            '/^created by staff from a superfone call/',
            '/^created by staff from a whatsapp chat/',
            '/^created by staff from whatsapp booking request/',
            '/^whatsapp booking request /',
            '/no existing lead or booking matched/',
            '/no linkable lead existed/',
            '/^linked this call to/',
            '/^finished (local )?wrap-up/',
            '/^local whatsapp test data$/',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $line)) {
                return true;
            }
        }

        return $this->isPlaceholderLine($line);
    }

    public function isPlaceholderLine(string $line): bool
    {
        $line = trim($line);
        if ($line === '') {
            return true;
        }

        $lower = mb_strtolower($line);
        $needles = [
            '[image received]',
            '[video received]',
            '[voice message]',
            '[document]',
            '[interactive]',
            'whatsapp api did not deliver content',
            'content not available via whatsapp api',
            'unable to view images, listen to voice notes',
            'chat with agent [act_human]',
        ];
        foreach ($needles as $needle) {
            if (str_contains($lower, $needle)) {
                return true;
            }
        }

        return (bool) preg_match('/^\[[A-Z0-9 _\/-]{2,40}\]$/', $line);
    }

    private function isGreetingLine(string $line): bool
    {
        return (bool) preg_match('/^(hi+|hello|hey|salam|assalamualaikum|asalamualaikum|ok+|okay|thanks|thank you)[\s!.]*$/iu', trim($line));
    }

    private function inferEstimatedAt(string $remarks): ?string
    {
        $text = mb_strtolower($remarks);
        $hour = 10;
        if ($this->containsAny($text, ['evening', 'shaam'])) {
            $hour = 17;
        } elseif ($this->containsAny($text, ['afternoon', 'dopahar'])) {
            $hour = 14;
        } elseif ($this->containsAny($text, ['morning', 'subah'])) {
            $hour = 10;
        }

        if ($this->containsAny($text, ['tomorrow', 'kal '])) {
            return now()->addDay()->setTime($hour, 0)->format('Y-m-d\TH:i');
        }
        if ($this->containsAny($text, ['today', 'same day', 'right now', 'asap'])) {
            $at = now()->setTime($hour, 0);
            if ($at->lessThanOrEqualTo(now())) {
                $at = now()->addHour()->minute(0)->second(0);
            }

            return $at->format('Y-m-d\TH:i');
        }

        $weekday = $this->mentionedWeekday($text);
        if ($weekday !== null) {
            $at = now()->startOfDay();
            if ((int) $at->dayOfWeek !== $weekday) {
                $at = $at->next($weekday);
            }

            return $at->setTime($hour, 0)->format('Y-m-d\TH:i');
        }

        return null;
    }

    private function mentionedWeekday(string $text): ?int
    {
        $days = [
            'sunday' => Carbon::SUNDAY,
            'monday' => Carbon::MONDAY,
            'tuesday' => Carbon::TUESDAY,
            'wednesday' => Carbon::WEDNESDAY,
            'thursday' => Carbon::THURSDAY,
            'friday' => Carbon::FRIDAY,
            'saturday' => Carbon::SATURDAY,
        ];
        $found = [];
        foreach ($days as $name => $day) {
            if (preg_match('/\b'.$name.'\b/u', $text)) {
                $found[] = $day;
            }
        }

        return count($found) === 1 ? $found[0] : null;
    }

    private function matchZoneId(string $remarks): ?string
    {
        $bestId = null;
        $bestLen = 0;
        $zones = Zone::query()->ofStatus(1)->get(['id', 'name']);
        foreach ($zones as $zone) {
            $name = trim((string) $zone->name);
            if (! $this->mentions($remarks, $name)) {
                continue;
            }
            $len = mb_strlen($name);
            if ($len > $bestLen) {
                $bestLen = $len;
                $bestId = (string) $zone->id;
            } elseif ($len === $bestLen) {
                $bestId = null;
            }
        }

        return $bestId;
    }

    private function matchAreaId(string $remarks, string $zoneId): ?int
    {
        $areas = CustomerLeadArea::query()
            ->where('is_active', true)
            ->where('zone_id', $zoneId)
            ->orderBy('name')
            ->get(['id', 'name']);

        $bestId = null;
        $bestLen = 0;
        foreach ($areas as $area) {
            $name = trim((string) $area->name);
            $short = trim(explode(',', $name)[0]);
            if (! $this->mentions($remarks, $name) && ! $this->mentions($remarks, $short)) {
                continue;
            }
            $len = mb_strlen($name);
            if ($len > $bestLen) {
                $bestLen = $len;
                $bestId = (int) $area->id;
            }
        }

        if ($bestId) {
            return $bestId;
        }

        return $areas->count() === 1 ? (int) $areas->first()->id : null;
    }

    /**
     * @return array{service_category?: string, service_subcategory?: string}
     */
    private function matchCatalog(string $remarks, mixed $categoryId): array
    {
        $subs = Category::withoutGlobalScopes()->ofType('sub')->where('is_active', 1)->get(['id', 'name', 'parent_id']);
        $best = null;
        $bestLen = 0;
        foreach ($subs as $sub) {
            if ($this->filled($categoryId) && (string) $sub->parent_id !== (string) $categoryId) {
                continue;
            }
            $name = trim((string) $sub->name);
            if (! $this->mentions($remarks, $name)) {
                continue;
            }
            $len = mb_strlen($name);
            if ($len > $bestLen) {
                $bestLen = $len;
                $best = $sub;
            } elseif ($len === $bestLen) {
                $best = null;
            }
        }

        if ($best) {
            return [
                'service_category' => (string) $best->parent_id,
                'service_subcategory' => (string) $best->id,
            ];
        }

        if ($this->filled($categoryId)) {
            return [];
        }

        $mains = Category::withoutGlobalScopes()->ofType('main')->where('is_active', 1)->get(['id', 'name']);
        $bestMain = null;
        $bestLen = 0;
        foreach ($mains as $main) {
            $name = trim((string) $main->name);
            if (! $this->mentions($remarks, $name)) {
                continue;
            }
            $len = mb_strlen($name);
            if ($len > $bestLen) {
                $bestLen = $len;
                $bestMain = $main;
            } elseif ($len === $bestLen) {
                $bestMain = null;
            }
        }

        return $bestMain ? ['service_category' => (string) $bestMain->id] : [];
    }

    /**
     * @param  array{details: array<string, mixed>, urgency: ?string}  $filled
     * @return array{details: array<string, mixed>, urgency: ?string}
     */
    private function fillBlanksWithAi(array $filled, string $story): array
    {
        if ($story === '' || ! $this->needsAiFill($filled)) {
            return $filled;
        }

        $ai = $this->askAiForJobFields($story);
        if ($ai === []) {
            return $filled;
        }

        $details = $filled['details'];
        if (! $this->filled($details['zone_id'] ?? null) && ! empty($ai['zone_id'])) {
            $details['zone_id'] = $ai['zone_id'];
        }
        $zoneId = $this->filled($details['zone_id'] ?? null) ? (string) $details['zone_id'] : null;
        if ($zoneId && ! $this->filled($details['area_id'] ?? null) && ! empty($ai['area_id'])) {
            $details['area_id'] = $ai['area_id'];
        }
        if (! $this->filled($details['service_category'] ?? null) && ! empty($ai['service_category'])) {
            $details['service_category'] = $ai['service_category'];
        }
        if (! $this->filled($details['service_subcategory'] ?? null) && ! empty($ai['service_subcategory'])) {
            $details['service_subcategory'] = $ai['service_subcategory'];
            if (! $this->filled($details['service_category'] ?? null) && ! empty($ai['service_category'])) {
                $details['service_category'] = $ai['service_category'];
            }
        }
        if (! $this->filled($details['estimated_service_at'] ?? null) && ! empty($ai['estimated_service_at'])) {
            $details['estimated_service_at'] = $ai['estimated_service_at'];
        }
        if (! $filled['urgency'] && ! empty($ai['urgency'])) {
            $filled['urgency'] = $ai['urgency'];
        }
        $filled['details'] = $details;

        return $filled;
    }

    /**
     * @param  array{details: array<string, mixed>, urgency: ?string}  $filled
     */
    private function needsAiFill(array $filled): bool
    {
        $details = $filled['details'];

        return ! $this->filled($details['service_category'] ?? null)
            || ! $this->filled($details['service_subcategory'] ?? null)
            || ! $this->filled($details['zone_id'] ?? null)
            || ! $this->filled($details['estimated_service_at'] ?? null)
            || ! $filled['urgency'];
    }

    /**
     * @return array<string, mixed>
     */
    private function askAiForJobFields(string $story): array
    {
        $key = trim((string) config('services.gemini.api_key'));
        if ($key === '') {
            return [];
        }

        $cacheKey = 'lead-job-fill-ai:'.sha1(mb_strtolower($story));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $raw = $this->geminiJson($key, $this->aiPrompt($story));
            $mapped = $this->mapAiJobFields($raw);
            Cache::put($cacheKey, $mapped, now()->addDay());

            return $mapped;
        } catch (\Throwable $e) {
            Log::warning('Lead job fill AI failed', ['error' => $e->getMessage()]);

            return [];
        }
    }

    private function aiPrompt(string $story): string
    {
        $categories = Category::withoutGlobalScopes()->ofType('main')->where('is_active', 1)->orderBy('name')->pluck('name')->all();
        $subs = Category::withoutGlobalScopes()->ofType('sub')->where('is_active', 1)->orderBy('name')->get(['name', 'parent_id']);
        $parents = Category::withoutGlobalScopes()->ofType('main')->where('is_active', 1)->pluck('name', 'id');
        $subLines = [];
        foreach ($subs as $sub) {
            $parent = trim((string) ($parents[$sub->parent_id] ?? ''));
            $subLines[] = trim((string) $sub->name).($parent !== '' ? ' ('.$parent.')' : '');
        }
        $zones = Zone::query()->ofStatus(1)->orderBy('name')->pluck('name')->all();
        $areas = CustomerLeadArea::query()->where('is_active', true)->orderBy('name')->get(['name', 'zone_id']);
        $zoneNames = Zone::query()->ofStatus(1)->pluck('name', 'id');
        $areaLines = [];
        foreach ($areas as $area) {
            $zone = trim((string) ($zoneNames[$area->zone_id] ?? ''));
            $areaLines[] = trim((string) $area->name).($zone !== '' ? ' ('.$zone.')' : '');
        }

        return "Read this staff note from a customer call or chat and map it to the catalog.\n"
            ."Use only names from the lists. If a field is not clearly stated, return null.\n"
            ."Return JSON only with keys: zone, area, category, subcategory, estimated_service_at, urgency.\n"
            ."estimated_service_at must be YYYY-MM-DDTHH:MM in Asia/Kolkata, or null.\n"
            ."urgency must be one of: same_day, next_day, this_week, flexible, or null.\n"
            ."Today is ".now()->timezone(self::timezone())->toDateString().".\n\n"
            ."Staff note:\n".$story."\n\n"
            ."Categories:\n- ".implode("\n- ", $categories)."\n\n"
            ."Subcategories:\n- ".implode("\n- ", $subLines)."\n\n"
            ."Zones:\n- ".implode("\n- ", $zones)."\n\n"
            ."Areas:\n- ".implode("\n- ", $areaLines);
    }

    /**
     * @return array<string, mixed>
     */
    private function geminiJson(string $key, string $prompt): array
    {
        $models = array_unique(array_filter([
            preg_replace('#^models/#', '', (string) config('services.gemini.model', 'gemini-2.5-flash')),
            'gemini-2.5-flash',
            'gemini-2.5-flash-lite',
        ]));
        $last = 'No response from Gemini';
        foreach ($models as $model) {
            $config = ['temperature' => 0.1, 'maxOutputTokens' => 400, 'responseMimeType' => 'application/json'];
            if (str_starts_with((string) $model, 'gemini-2.5-flash')) {
                $config['thinkingConfig'] = ['thinkingBudget' => 0];
            }
            $res = Http::timeout(25)->withHeaders(['x-goog-api-key' => $key])->acceptJson()
                ->post('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode((string) $model).':generateContent', [
                    'systemInstruction' => ['parts' => [['text' => 'You map home-service customer notes onto a fixed catalog. Reply with JSON only.']]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
                    'generationConfig' => $config,
                ]);
            if ($res->failed()) {
                $last = 'Gemini HTTP '.$res->status();
                continue;
            }
            $text = '';
            foreach ((array) $res->json('candidates.0.content.parts', []) as $part) {
                $text .= (string) ($part['text'] ?? '');
            }
            $decoded = json_decode(trim($text), true);
            if (is_array($decoded)) {
                return $decoded;
            }
            $last = 'Gemini returned invalid JSON';
        }

        throw new \RuntimeException($last);
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function mapAiJobFields(array $raw): array
    {
        $mapped = [];
        $zoneName = $this->aiString($raw['zone'] ?? null);
        $zone = $zoneName !== '' ? Zone::query()->ofStatus(1)->whereRaw('LOWER(name) = ?', [mb_strtolower($zoneName)])->first(['id', 'name']) : null;
        if ($zone) {
            $mapped['zone_id'] = (string) $zone->id;
        }

        $areaName = $this->aiString($raw['area'] ?? null);
        if ($areaName !== '' && ! empty($mapped['zone_id'])) {
            $area = CustomerLeadArea::query()
                ->where('is_active', true)
                ->where('zone_id', $mapped['zone_id'])
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($areaName)])
                ->first(['id']);
            if ($area) {
                $mapped['area_id'] = (int) $area->id;
            }
        }

        $categoryName = $this->aiString($raw['category'] ?? null);
        $category = $categoryName !== ''
            ? Category::withoutGlobalScopes()->ofType('main')->where('is_active', 1)->whereRaw('LOWER(name) = ?', [mb_strtolower($categoryName)])->first(['id', 'name'])
            : null;
        if ($category) {
            $mapped['service_category'] = (string) $category->id;
        }

        $subName = $this->aiString($raw['subcategory'] ?? null);
        if ($subName !== '') {
            $subQuery = Category::withoutGlobalScopes()->ofType('sub')->where('is_active', 1)->whereRaw('LOWER(name) = ?', [mb_strtolower($subName)]);
            if ($category) {
                $subQuery->where('parent_id', $category->id);
            }
            $sub = $subQuery->first(['id', 'parent_id']);
            if ($sub) {
                $mapped['service_subcategory'] = (string) $sub->id;
                $mapped['service_category'] = (string) $sub->parent_id;
            }
        }

        $when = $this->aiString($raw['estimated_service_at'] ?? null);
        if ($when !== '') {
            try {
                $mapped['estimated_service_at'] = Carbon::parse($when, $this->timezone())->format('Y-m-d\TH:i');
            } catch (\Throwable) {
            }
        }

        $urgency = $this->validUrgency($this->aiString($raw['urgency'] ?? null) ?: null);
        if ($urgency) {
            $mapped['urgency'] = $urgency;
        }

        return $mapped;
    }

    private function aiString(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private function timezone(): string
    {
        return SuperfoneCallService::DISPLAY_TIMEZONE;
    }

    private function mentions(string $haystack, string $name): bool
    {
        $name = trim($name);
        if (mb_strlen($name) < 4) {
            return false;
        }

        $hay = mb_strtolower($haystack);
        $needle = mb_strtolower($name);
        if (str_contains($hay, $needle)) {
            return true;
        }

        if (str_ends_with($needle, 's') && mb_strlen($needle) > 4) {
            $singular = mb_substr($needle, 0, -1);

            return (bool) preg_match('/\b'.preg_quote($singular, '/').'\b/u', $hay);
        }

        return false;
    }

    private function containsAny(string $text, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($text, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function validUrgency(?string $urgency): ?string
    {
        $urgency = trim((string) $urgency);

        return isset(LeadProgressCatalog::URGENCY[$urgency]) ? $urgency : null;
    }

    private function filled(mixed $value): bool
    {
        return $value !== null && $value !== '';
    }
}
