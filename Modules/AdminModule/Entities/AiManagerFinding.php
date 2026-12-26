<?php

namespace Modules\AdminModule\Entities;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UserManagement\Entities\User;

class AiManagerFinding extends Model
{
    use HasUuid;

    protected $table = 'ai_manager_findings';

    protected $fillable = [
        'rule_key',
        'severity',
        'entity_type',
        'entity_id',
        'fingerprint',
        'owner_user_id',
        'team_lead_user_id',
        'title',
        'problem',
        'fix_steps',
        'visit_url',
        'visit_label',
        'focus_key',
        'status',
        'first_detected_at',
        'last_detected_at',
        'notified_at',
        'notified_severity',
        'notify_deferred_at',
        'escalated_at',
        'escalation_level',
        'snoozed_until',
        'dismiss_reason',
        'resolved_at',
        'resolved_by',
    ];

    protected $casts = [
        'fix_steps' => 'array',
        'first_detected_at' => 'datetime',
        'last_detected_at' => 'datetime',
        'notified_at' => 'datetime',
        'notify_deferred_at' => 'datetime',
        'escalated_at' => 'datetime',
        'escalation_level' => 'integer',
        'snoozed_until' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function scopeCurrentlyOpen(Builder $query): Builder
    {
        return $query->where(function (Builder $inner) {
            $inner->where('status', 'open')
                ->orWhere(function (Builder $snoozed) {
                    $snoozed->where('status', 'snoozed')
                        ->where(function (Builder $until) {
                            $until->whereNull('snoozed_until')
                                ->orWhere('snoozed_until', '<=', now());
                        });
                });
        });
    }

    public function isCurrentlyOpen(): bool
    {
        if ($this->status === 'open') {
            return true;
        }

        return $this->status === 'snoozed'
            && ($this->snoozed_until === null || $this->snoozed_until->lte(now()));
    }
}
