<?php

namespace Modules\LeadManagement\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\LeadManagement\Entities\Concerns\HasReasonFollowupOptions;

class LeadCancellationReason extends Model
{
    use HasReasonFollowupOptions;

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
        return 'cancellation_reason';
    }

    protected $casts = [
        'is_active' => 'boolean',
    ];
}

