<?php

namespace Modules\LeadManagement\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadProviderAttempt extends Model
{
    protected $table = 'lead_provider_attempts';

    protected $guarded = ['id'];

    protected $casts = [
        'staff_locked' => 'boolean',
        'next_available_at' => 'datetime',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function proof(): BelongsTo
    {
        return $this->belongsTo(LeadContactProof::class, 'proof_id');
    }
}
