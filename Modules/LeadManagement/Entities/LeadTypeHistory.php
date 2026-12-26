<?php

namespace Modules\LeadManagement\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadTypeHistory extends Model
{
    protected $fillable = [
        'lead_id',
        'type',
        'data',
        'created_by',
    ];

    protected $casts = [
        'data' => 'array',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * Current snapshot for a lead. Status changes update a row in place, so the
     * row touched last is the later status. Id breaks ties when two rows share
     * the same updated_at, including duplicate rows saved in the same second.
     */
    public function scopeCurrentFirst($query)
    {
        return $query->orderByDesc('updated_at')->orderByDesc('id');
    }

    public static function currentFor(int $leadId, string $type): ?self
    {
        return static::query()
            ->where('lead_id', $leadId)
            ->where('type', $type)
            ->currentFirst()
            ->first();
    }
}

