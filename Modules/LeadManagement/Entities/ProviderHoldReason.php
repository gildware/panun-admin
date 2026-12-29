<?php

namespace Modules\LeadManagement\Entities;

use Illuminate\Database\Eloquent\Model;

class ProviderHoldReason extends Model
{
    protected $fillable = [
        'name',
        'description',
        'followup_label',
        'is_active',
        'code',
    ];

    public function options(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(LeadReasonFollowupOption::class, 'reason_id')
            ->where('reason_type', $this->followupReasonType())
            ->orderBy('id');
    }

    public function followupReasonType(): string
    {
        return 'provider_hold_reason';
    }

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
