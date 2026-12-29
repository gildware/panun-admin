<?php

namespace Modules\ProviderManagement\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UserManagement\Entities\User;

class ProviderIncidentRevision extends Model
{
    protected $table = 'provider_incident_revisions';

    protected $fillable = [
        'provider_incident_id',
        'incident_type',
        'tags',
        'score_delta',
        'notes',
        'changed_by',
    ];

    protected $casts = [
        'tags' => 'array',
        'score_delta' => 'integer',
    ];

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
