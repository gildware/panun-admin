<?php

namespace Modules\LeadManagement\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadContactProof extends Model
{
    protected $table = 'lead_contact_proofs';

    protected $guarded = ['id'];

    protected $casts = [];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function whoLabel(): string
    {
        $who = trim((string) ($this->contacted_who ?? ''));
        if ($who !== '') {
            return $who;
        }

        return trim((string) ($this->account ?? '')) ?: '—';
    }
}
