<?php

namespace Modules\PaymentModule\Entities;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\ProviderManagement\Entities\Provider;
use Modules\UserManagement\Entities\User;

class PaymentLink extends Model
{
    use HasUuid;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REFUNDED = 'refunded';

    public const PAYER_CUSTOMER = 'customer';

    public const PAYER_PROVIDER = 'provider';

    public const PURPOSE_CUSTOMER = 'customer';

    public const PURPOSE_BOOKING = 'booking';

    public const PURPOSE_LEAD = 'lead_confirmation';

    public const PURPOSE_PROVIDER = 'provider_collect';

    protected $table = 'payment_links';

    protected $fillable = [
        'share_token',
        'payment_request_id',
        'payer_type',
        'payer_id',
        'payer_name',
        'payer_phone',
        'payer_email',
        'purpose',
        'amount',
        'refunded_amount',
        'currency_code',
        'note',
        'status',
        'created_by',
        'expires_at',
        'paid_at',
        'cancelled_at',
        'cancelled_by',
        'razorpay_order_id',
        'razorpay_payment_link_id',
        'razorpay_short_url',
        'razorpay_payment_id',
        'razorpay_refund_id',
        'ledger_transaction_id',
        'context_type',
        'context_id',
        'applied_booking_id',
        'booking_partial_payment_id',
    ];

    protected $casts = [
        'amount' => 'float',
        'refunded_amount' => 'float',
        'expires_at' => 'datetime',
        'paid_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    /**
     * Display-only fields attached for admin screens. They are not table columns.
     *
     * @var list<string>
     */
    public const VIRTUAL_ATTRIBUTES = [
        'context_label',
        'context_url',
        'applied_booking_label',
        'applied_booking_url',
        'refund_status',
        'refund_id',
        'refund_status_label',
        'detail',
        'whatsapp_other_phones',
    ];

    public function getDirty(): array
    {
        return array_diff_key(parent::getDirty(), array_flip(self::VIRTUAL_ATTRIBUTES));
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function paymentRequest(): BelongsTo
    {
        return $this->belongsTo(PaymentRequest::class, 'payment_request_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payer_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'payer_id');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isPaid(): bool
    {
        return in_array($this->status, [self::STATUS_PAID, self::STATUS_REFUNDED], true);
    }

    public function refundableAmount(): float
    {
        return max(0.0, round((float) $this->amount - (float) ($this->refunded_amount ?? 0), 2));
    }

    public function canRefund(): bool
    {
        return $this->isPaid()
            && filled($this->razorpay_payment_id)
            && $this->refundableAmount() >= 0.01
            && ($this->refund_status ?? '') !== 'pending';
    }

    public function canDelete(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_EXPIRED], true);
    }

    public function shareUrl(): string
    {
        if ($this->isPending() && filled($this->razorpay_short_url)) {
            return (string) $this->razorpay_short_url;
        }

        return $this->publicPayUrl();
    }

    public function publicPayUrl(): string
    {
        return url('/pay/'.$this->share_token);
    }

    public function purposeLabel(): string
    {
        return match ($this->purpose) {
            self::PURPOSE_BOOKING => translate('Booking_payment'),
            self::PURPOSE_LEAD => translate('Lead_confirmation'),
            self::PURPOSE_PROVIDER => translate('Provider_collection'),
            default => translate('Customer_payment'),
        };
    }
}
