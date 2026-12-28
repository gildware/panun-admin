<?php

namespace Modules\WhatsAppModule\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\WhatsAppModule\Entities\Concerns\HasSocialInboxChannelScope;
use Modules\WhatsAppModule\Support\SocialInboxChannel;

/**
 * Provider lead in the WhatsApp PostgreSQL database.
 * Columns: lead_id, phone, name, address, service, form_sent, status, created_at
 */
class ProviderLead extends Model
{
    use HasSocialInboxChannelScope;

    // Table has only created_at, no updated_at column.
    public const UPDATED_AT = null;

    public function getTable()
    {
        return config('whatsappmodule.tables.provider_lead', 'whatsapp_provider_leads');
    }

    protected $primaryKey = 'lead_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public const STATUS_DRAFT = 'DRAFT';

    public const STATUS_TENTATIVE_PENDING_HUMAN = 'TENTATIVE_PENDING_HUMAN';

    public const STATUS_HUMAN_CONFIRMED = 'HUMAN_CONFIRMED';

    public const STATUS_CANCELLED = 'CANCELLED';

    protected $fillable = [
        'crm_lead_id',
        'cancellation_reason',
        'channel',
        'lead_id',
        'phone',
        'name',
        'address',
        'service',
        'form_sent',
        'status',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (ProviderLead $model) {
            if (empty($model->channel)) {
                $model->channel = SocialInboxChannel::current();
            }
        });

        static::saved(function (ProviderLead $model) {
            if ($model->wasRecentlyCreated || $model->wasChanged('status')) {
                \App\Support\AdminMenuCounts::forget();
            }
        });

        static::deleted(fn () => \App\Support\AdminMenuCounts::forget());
    }

    public function isAwaitingStaff(): bool
    {
        return ! in_array(strtoupper((string) $this->status), [self::STATUS_HUMAN_CONFIRMED, self::STATUS_CANCELLED], true);
    }

    /**
     * @return array{label: string, tone: string}
     */
    public static function staffStatusMeta(?string $status): array
    {
        if (strtoupper(trim((string) $status)) === self::STATUS_HUMAN_CONFIRMED) {
            return ['label' => translate('WhatsApp_provider_lead_staff_status_handled'), 'tone' => 'booked'];
        }

        return WhatsAppBooking::staffStatusMeta($status);
    }
}
