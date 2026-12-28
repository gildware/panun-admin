<?php

namespace Modules\WhatsAppModule\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\WhatsAppModule\Entities\Concerns\HasSocialInboxChannelScope;
use Modules\WhatsAppModule\Support\SocialInboxChannel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\LeadManagement\Entities\Lead;

/**
 * Booking in the WhatsApp PostgreSQL database.
 * Columns: id, booking_id, phone, name, alt_phone, address, service, service_description, district, prefered_datetime, status, cancellation_reason, location_hint, admin_prefill_json, system_booking_id, created_at, updated_at
 */
class WhatsAppBooking extends Model
{
    use HasSocialInboxChannelScope;

    public function getTable()
    {
        return config('whatsappmodule.tables.bookings', 'whatsapp_bookings');
    }

    public const STATUS_DRAFT = 'DRAFT';

    public const STATUS_TENTATIVE_PENDING_HUMAN = 'TENTATIVE_PENDING_HUMAN';

    public const STATUS_HUMAN_CONFIRMED = 'HUMAN_CONFIRMED';

    public const STATUS_CANCELLED = 'CANCELLED';

    protected $fillable = [
        'channel',
        'booking_id',
        'phone',
        'name',
        'alt_phone',
        'address',
        'district',
        'service',
        'service_description',
        'prefered_datetime',
        'status',
        'cancellation_reason',
        'location_hint',
        'admin_prefill_json',
        'system_booking_id',
        'lead_id',
    ];

    protected $casts = [
        'prefered_datetime' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'admin_prefill_json' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (WhatsAppBooking $model) {
            if (empty($model->channel)) {
                $model->channel = SocialInboxChannel::current();
            }
        });

        static::saved(function (WhatsAppBooking $model) {
            if ($model->wasRecentlyCreated || $model->wasChanged('status')) {
                \App\Support\AdminMenuCounts::forget();
            }
        });

        static::deleted(fn () => \App\Support\AdminMenuCounts::forget());
    }

    /**
     * Staff-facing label and colour tone for a booking request status.
     *
     * @return array{label: string, tone: string}
     */
    public static function staffStatusMeta(?string $status): array
    {
        $status = strtoupper(trim((string) $status));

        return match ($status) {
            self::STATUS_DRAFT => ['label' => translate('WhatsApp_booking_staff_status_incomplete'), 'tone' => 'draft'],
            self::STATUS_TENTATIVE_PENDING_HUMAN => ['label' => translate('WhatsApp_booking_staff_status_needs_confirmation'), 'tone' => 'pending'],
            self::STATUS_HUMAN_CONFIRMED => ['label' => translate('WhatsApp_booking_staff_status_booked'), 'tone' => 'booked'],
            self::STATUS_CANCELLED => ['label' => translate('WhatsApp_booking_staff_status_cancelled'), 'tone' => 'cancelled'],
            '' => ['label' => '—', 'tone' => 'draft'],
            default => ['label' => ucwords(strtolower(str_replace('_', ' ', $status))), 'tone' => 'draft'],
        };
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
