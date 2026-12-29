<?php

namespace Modules\PaymentModule\Entities;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UserManagement\Entities\User;

class RazorpayRefund extends Model
{
    use HasUuid;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSED = 'processed';

    public const STATUS_FAILED = 'failed';

    protected $table = 'razorpay_refunds';

    protected $fillable = [
        'razorpay_payment_id',
        'razorpay_refund_id',
        'razorpay_order_id',
        'amount',
        'currency_code',
        'status',
        'speed',
        'note',
        'payment_link_id',
        'booking_id',
        'ledger_transaction_id',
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

    public function paymentLink(): BelongsTo
    {
        return $this->belongsTo(PaymentLink::class, 'payment_link_id');
    }
}
