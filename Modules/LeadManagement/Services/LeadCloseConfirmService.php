<?php

namespace Modules\LeadManagement\Services;

use Carbon\Carbon;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadProgress;
use Modules\WhatsAppModule\Entities\WhatsAppMessage;
use Modules\WhatsAppModule\Services\WhatsAppCloudService;

class LeadCloseConfirmService
{
    public function sendDue(int $limit = 20): int
    {
        if (! LeadProgressService::ready()) {
            return 0;
        }
        $after = (int) config('leadmanagement.progress.confirm_after_hours', 2);
        $rows = LeadProgress::query()
            ->where('customer_confirm_status', 'pending')
            ->whereIn('outcome', ['cancelled', 'non_responsive'])
            ->where('closed_at', '<=', now()->subHours($after))
            ->where('closed_at', '>=', now()->subDays(7))
            ->whereHas('lead')
            ->with('lead')
            ->limit($limit)
            ->get();
        $n = 0;
        foreach ($rows as $progress) {
            if ($this->send($progress)) {
                $n++;
            }
        }
        $this->collectReplies();

        return $n;
    }

    public function send(LeadProgress $progress): bool
    {
        $lead = $progress->lead ?? Lead::query()->find($progress->lead_id);
        if (! $lead || ! $lead->phone_number) {
            return false;
        }
        $phone = app(WhatsAppCloudService::class);
        $error = null;
        $template = trim((string) config('leadmanagement.progress.confirm_template'));
        $quote = $progress->quoted_price ? '₹'.number_format((float) $progress->quoted_price) : 'the quote we shared';
        $sent = null;
        if ($template !== '') {
            $sent = $phone->sendTemplateMessage(
                (string) $lead->phone_number,
                $template,
                (string) config('leadmanagement.progress.confirm_template_lang', 'en'),
                [$quote],
                $error
            );
        }
        if (! $sent) {
            $body = 'Panun Kaergar: please confirm the amount quoted ('.$quote.') and why the job did not go ahead. Reply YES if this is correct, or tell us what was different. Official number '.config('leadmanagement.progress.official_phone', '+91-8899881555').'.';
            $sent = $phone->sendText((string) $lead->phone_number, $body, $error);
        }
        $progress->customer_confirm_sent_at = now();
        $progress->customer_confirm_status = $sent ? 'sent' : 'failed';
        $progress->customer_confirm_note = $sent ? null : mb_substr((string) $error, 0, 500);
        $progress->save();
        if (! $sent) {
            app(LeadProgressService::class)->notifyManagers(
                'Close confirmation not sent',
                'Lead #'.$lead->id.' could not be asked to confirm the close. '.($error ?: ''),
                route('admin.lead.show', $lead->id),
                'confirm-fail-'.$lead->id
            );
        }

        return (bool) $sent;
    }

    public function collectReplies(): void
    {
        $rows = LeadProgress::query()->where('customer_confirm_status', 'sent')->whereNotNull('customer_confirm_sent_at')->whereHas('lead')->with('lead')->limit(50)->get();
        foreach ($rows as $progress) {
            $lead = $progress->lead;
            if (! $lead) {
                continue;
            }
            try {
                $digits = app(LeadEvidenceService::class)->phoneDigits($lead->phone_number);
                $keys = PartyPhoneDirectory::storedPhoneKeys($digits);
                $reply = WhatsAppMessage::query()->withoutGlobalScope('social_inbox_channel')
                    ->where('channel', 'whatsapp')
                    ->whereIn('phone', $keys)
                    ->where('direction', 'IN')
                    ->where('created_at', '>=', Carbon::parse($progress->customer_confirm_sent_at))
                    ->orderBy('id')
                    ->first();
            } catch (\Throwable) {
                continue;
            }
            if (! $reply) {
                continue;
            }
            $text = mb_strtolower(trim((string) $reply->message_text));
            $ok = $text === 'yes' || str_starts_with($text, 'yes ') || str_contains($text, 'correct');
            $progress->customer_confirm_status = $ok ? 'confirmed' : 'disputed';
            $progress->customer_confirm_note = mb_substr(trim((string) $reply->message_text), 0, 500);
            $progress->save();
            if (! $ok) {
                app(LeadProgressService::class)->notifyManagers(
                    'Customer disputed a closed lead',
                    'Lead #'.$lead->id.' replied: '.$progress->customer_confirm_note,
                    route('admin.lead.progress.reviews'),
                    'confirm-dispute-'.$lead->id
                );
            }
        }
    }
}
