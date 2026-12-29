<?php

namespace Modules\ProviderManagement\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UserManagement\Entities\User;

class CustomerIncidentRevision extends Model
{
    protected $table = 'customer_incident_revisions';

    protected $fillable = [
        'customer_incident_id',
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
