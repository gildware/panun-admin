<?php

namespace Modules\LeadManagement\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadProgress extends Model
{
    protected $table = 'lead_progress';

    protected $guarded = ['id'];

    protected $casts = ['step_started_at' => 'datetime', 'budget_unknown' => 'boolean', 'price_agreed' => 'boolean', 'no_quote' => 'boolean', 'quote_not_needed' => 'boolean', 'quote_after_visit' => 'boolean', 'second_provider_checked' => 'boolean', 'off_platform_contact' => 'boolean', 'waiver_requested_at' => 'datetime', 'waiver_decided_at' => 'datetime', 'closed_at' => 'datetime', 'customer_confirm_sent_at' => 'datetime', 'customer_needed_at' => 'datetime', 'slot_offered_at' => 'datetime', 'cancel_answers' => 'array', 'ai_facts' => 'array', 'ai_updated_at' => 'datetime', 'ai_checked_at' => 'datetime'];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
