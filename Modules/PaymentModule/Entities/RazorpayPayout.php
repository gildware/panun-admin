<?php

namespace Modules\PaymentModule\Entities;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\BookingModule\Entities\Booking;
use Modules\UserManagement\Entities\User;

class RazorpayPayout extends Model
{
    use HasUuid;

    public const KIND_LINK = 'payout_link';

    public const KIND_BANK = 'bank';

    public const KIND_UPI = 'upi';

    public const STATUS_PENDING = 'pending';

    public const STATUS_ISSUED = 'issued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_PROCESSED = 'processed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REVERSED = 'reversed';

    public const STATUS_QUEUED = 'queued';

    protected $table = 'razorpay_payouts';

    protected $fillable = [
        'kind',
        'razorpay_payout_id',
        'razorpay_payout_link_id',
        'razorpay_contact_id',
        'razorpay_fund_account_id',
        'customer_id',
        'booking_id',
        'recipient_name',
        'recipient_phone',
        'recipient_email',
        'amount',
        'currency_code',
        'purpose',
        'mode',
        'destination_label',
        'status',
        'short_url',
        'utr',
        'note',
        'failure_reason',
        'created_by',
        'payload',
    ];

    protected $casts = [
        'amount' => 'float',
        'payload' => 'array',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    public function canCancel(): bool
    {
        return $this->kind === self::KIND_LINK
            && in_array($this->status, [self::STATUS_PENDING, self::STATUS_ISSUED], true)
            && filled($this->razorpay_payout_link_id);
    }

    public function canRefresh(): bool
    {
        return filled($this->razorpay_payout_id) || filled($this->razorpay_payout_link_id);
    }
}
