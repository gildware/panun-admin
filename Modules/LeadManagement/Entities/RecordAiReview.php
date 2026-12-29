<?php

namespace Modules\LeadManagement\Entities;

use Illuminate\Database\Eloquent\Model;

class RecordAiReview extends Model
{
    protected $table = 'record_ai_reviews';

    protected $guarded = ['id'];

    protected $casts = [
        'details' => 'array',
        'reviewed_at' => 'datetime',
    ];
}
