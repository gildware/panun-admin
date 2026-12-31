<?php

namespace Modules\PaymentModule\Services;

use App\Support\ProviderPhone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Modules\PaymentModule\Entities\PaymentLink;
use Modules\WhatsAppModule\Entities\WhatsAppMessage;
use Modules\WhatsAppModule\Services\WhatsAppCloudService;

final class PaymentLinkWhatsAppService
{
    public const LANGUAGE = 'en';

    public function __construct(
        private readonly WhatsAppCloudService $cloud
    ) {}

    /**
     * @return array<string, string>
     */
    public function templateStatuses(): array
    {
        return Cache::remember('payment_link_whatsapp_template_statuses', 60, function () {
            $error = null;
            [$rows] = $this->cloud->fetchMessageTemplates($error);
            $wanted = array_values($this->templateMap());
            $statuses = [];
            foreach ($wanted as $name) {
                $statuses[$name] = 'MISSING';
            }
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $name = trim((string) ($row['name'] ?? ''));
                if (! in_array($name, $wanted, true)) {
                    continue;
                }
                if (WhatsAppCloudService::languageCodeFromGraphTemplateRow($row) !== self::LANGUAGE) {
                    continue;
                }
                $statuses[$name] = strtoupper((string) ($row['status'] ?? 'UNKNOWN'));
            }

            return $statuses;
        });
    }

    public function templateNameFor(PaymentLink $link): string
    {
        return $this->templateMap()[$link->purpose] ?? $this->templateMap()[PaymentLink::PURPOSE_BOOKING];
    }

    public function send(PaymentLink $link, ?string $phone = null): void
    {
        $link = app(PaymentLinkService::class)->refreshStatus($link);
        if ($link->status !== PaymentLink::STATUS_PENDING) {
            throw ValidationException::withMessages(['whatsapp' => translate('Payment_link_whatsapp_not_pending')]);
        }

        $link = app(PaymentLinkRazorpayService::class)->ensureHostedLink($link);

        $phone = trim((string) ($phone !== null && trim($phone) !== '' ? $phone : $link->payer_phone));
        if ($phone === '') {
            throw ValidationException::withMessages(['whatsapp' => translate('Payment_link_whatsapp_phone_missing')]);
        }
        if (! ProviderPhone::isAcceptableCustomerPhone($phone)) {
            throw ValidationException::withMessages(['phone' => 'Enter a valid WhatsApp number.']);
        }

        $templateName = $this->templateNameFor($link);
        $status = $this->templateStatuses()[$templateName] ?? 'MISSING';
        if ($status !== 'APPROVED') {
            throw ValidationException::withMessages(['whatsapp' => translate('Payment_link_whatsapp_template_pending')]);
        }

        $body = $this->bodyParameters($link);
        $error = null;
        $graph = null;
        $waId = $this->cloud->sendTemplateMessage(
            $phone,
            $templateName,
            self::LANGUAGE,
            $body,
            $error,
            $graph,
            [],
            null,
            null,
            null,
            null,
            (string) $link->share_token,
            '0'
        );

        if ($waId === null) {
            $graphMsg = WhatsAppCloudService::graphErrorMessageFromContext($graph);
            throw ValidationException::withMessages([
                'whatsapp' => $graphMsg ?: translate('whatsapp_template_send_failed'),
            ]);
        }

        Cache::forget('payment_link_whatsapp_template_statuses');
        $this->persistConversationMessage($link, $templateName, $body, $waId, $phone);
    }

    /**
     * @return array<string, string>
     */
    private function templateMap(): array
    {
        return [
            PaymentLink::PURPOSE_LEAD => 'payment_link_booking_confirmation',
            PaymentLink::PURPOSE_PROVIDER => 'payment_link_provider_balance',
            PaymentLink::PURPOSE_BOOKING => 'payment_link_customer_booking',
        ];
    }

    /**
     * @return list<string>
     */
    private function bodyParameters(PaymentLink $link): array
    {
        $name = trim((string) $link->payer_name) ?: 'there';
        $amount = function_exists('with_currency_symbol')
            ? (string) with_currency_symbol($link->amount)
            : ('Rs. '.number_format((float) $link->amount, 2));

        if ($link->purpose === PaymentLink::PURPOSE_BOOKING) {
            $record = trim((string) ($link->context_label ?: $link->context_id ?: 'booking'));

            return [$name, $amount, $record];
        }

        return [$name, $amount];
    }

    /**
     * @param  list<string>  $body
     */
    private function persistConversationMessage(PaymentLink $link, string $templateName, array $body, string $waId, ?string $phone = null): void
    {
        try {
            $phone = $this->cloud->normalizeRecipientPhone((string) ($phone ?: $link->payer_phone));
            if (! $phone) {
                return;
            }
            $message = new WhatsAppMessage();
            $message->phone = $phone;
            $message->direction = 'OUT';
            $message->message_type = 'TEMPLATE';
            $message->message_text = 'Template: '.$templateName."\n\n".implode(' | ', $body)."\n".$link->shareUrl();
            $message->wa_message_id = $waId;
            $message->save();
        } catch (\Throwable) {
            // Conversation logging must not block a successful payment-link send.
        }
    }
}
