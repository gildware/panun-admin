<?php

namespace Modules\LeadManagement\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadAiReview extends Model
{
    protected $table = 'lead_ai_reviews';

    protected $guarded = ['id'];

    protected $casts = ['evidence' => 'array', 'flags' => 'array', 'mismatch' => 'boolean', 'reviewed_at' => 'datetime'];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
