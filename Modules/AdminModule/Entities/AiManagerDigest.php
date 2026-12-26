<?php

namespace Modules\AdminModule\Entities;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UserManagement\Entities\User;

class AiManagerDigest extends Model
{
    use HasUuid;

    protected $table = 'ai_manager_digests';

    protected $fillable = [
        'user_id',
        'kind',
        'digest_date',
        'title',
        'summary',
        'payload',
        'used_ai',
        'notified_at',
    ];

    protected $casts = [
        'digest_date' => 'date',
        'payload' => 'array',
        'used_ai' => 'boolean',
        'notified_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
