<?php

namespace Modules\AdminModule\Entities;

use App\Traits\HasUuid;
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
        'title',
        'problem',
        'fix_steps',
        'visit_url',
        'visit_label',
        'status',
        'first_detected_at',
        'last_detected_at',
        'notified_at',
        'resolved_at',
    ];

    protected $casts = [
        'fix_steps' => 'array',
        'first_detected_at' => 'datetime',
        'last_detected_at' => 'datetime',
        'notified_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }
}
