<?php

namespace Modules\LeadManagement\Entities;

use Illuminate\Database\Eloquent\Model;

class CustomerLeadStatus extends Model
{
    public const BASE_TYPE_PENDING = 'pending';

    public const BASE_TYPE_BOOKED = 'booked';

    public const BASE_TYPE_COMPLETED = 'completed';

    public static function isBookedBaseType(?string $baseType): bool
    {
        return in_array(strtolower(trim((string) $baseType)), [self::BASE_TYPE_BOOKED, self::BASE_TYPE_COMPLETED], true);
    }

    public static function isHoldName(?string $name): bool
    {
        return $name !== null && $name !== '' && str_contains(strtolower($name), 'hold');
    }

    protected $fillable = [
        'name',
        'description',
        'base_type',
        'color',
        'is_active',
    ];

    protected $casts = [
        'base_type' => 'string',
        'is_active' => 'boolean',
    ];

    /**
     * Active status row with base_type pending (default for new / converted customer leads).
     */
    public static function defaultPendingStatusId(): ?int
    {
        $id = static::query()
            ->where('is_active', true)
            ->where('base_type', self::BASE_TYPE_PENDING)
            ->orderBy('id')
            ->value('id');

        return $id !== null ? (int) $id : null;
    }
}
