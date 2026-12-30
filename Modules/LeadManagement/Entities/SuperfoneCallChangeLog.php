<?php

namespace Modules\LeadManagement\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UserManagement\Entities\User;

class SuperfoneCallChangeLog extends Model
{
    public const ACTION_CONTACTED = 'contacted';
    public const ACTION_LINKED_LEAD = 'linked_lead';
    public const ACTION_CREATED_LEAD = 'created_lead';
    public const ACTION_REOPENED_LEAD = 'reopened_lead';
    public const ACTION_LINKED_BOOKING = 'linked_booking';
    public const ACTION_UNMATCHED = 'unmatched';
    public const ACTION_CLAIMED = 'claimed';
    public const ACTION_WRAPPED = 'wrapped';
    public const ACTION_WRAPUP_EDITED = 'wrapup_edited';
    public const ACTION_MARKED_NOT_RELEVANT = 'marked_not_relevant';
    public const ACTION_REVERTED_NOT_RELEVANT = 'reverted_not_relevant';
    public const ACTION_DELETED = 'deleted';
    public const ACTION_RESTORED = 'restored';

    protected $fillable = [
        'superfone_call_id',
        'action',
        'summary',
        'details',
        'changed_by',
    ];

    protected $casts = [
        'details' => 'array',
    ];

    public function call(): BelongsTo
    {
        return $this->belongsTo(SuperfoneCall::class, 'superfone_call_id')->withTrashed();
    }

    public function changedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by', 'id')->withTrashed();
    }

    public function actorName(): string
    {
        $user = $this->changedByUser;
        if (! $user) {
            return translate('System');
        }

        $full = trim((string) (($user->first_name ?? '').' '.($user->last_name ?? '')));
        if ($full !== '') {
            return $full;
        }

        return (string) ($user->email ?: ($user->phone ?: translate('System')));
    }

    public function actionLabel(): string
    {
        return match ($this->action) {
            self::ACTION_CONTACTED => translate('Marked_contacted'),
            self::ACTION_LINKED_LEAD => translate('Linked_to_lead'),
            self::ACTION_CREATED_LEAD => translate('New_lead_created'),
            self::ACTION_REOPENED_LEAD => translate('Reopened_lead'),
            self::ACTION_LINKED_BOOKING => translate('Linked_to_booking'),
            self::ACTION_UNMATCHED => translate('Call_unlinked'),
            self::ACTION_CLAIMED => translate('Call_picked'),
            self::ACTION_WRAPPED => translate('Wrapped'),
            self::ACTION_WRAPUP_EDITED => translate('Wrap_up_updated'),
            self::ACTION_MARKED_NOT_RELEVANT => translate('Not_relevant'),
            self::ACTION_REVERTED_NOT_RELEVANT => translate('Reverted_not_relevant'),
            self::ACTION_DELETED => translate('Deleted'),
            self::ACTION_RESTORED => translate('Restored'),
            default => ucfirst(str_replace('_', ' ', (string) $this->action)),
        };
    }

    public function badgeStyle(): string
    {
        return match ($this->action) {
            self::ACTION_CONTACTED => 'background:#e7f6ee;color:#0f7a3a;',
            self::ACTION_LINKED_LEAD,
            self::ACTION_CREATED_LEAD,
            self::ACTION_REOPENED_LEAD,
            self::ACTION_LINKED_BOOKING => 'background:#e7f0ff;color:#1d4ed8;',
            self::ACTION_UNMATCHED => 'background:#fee2e2;color:#b91c1c;',
            self::ACTION_CLAIMED => 'background:#eef2ff;color:#4338ca;',
            self::ACTION_WRAPPED => 'background:#e7f6ee;color:#0f7a3a;',
            self::ACTION_WRAPUP_EDITED => 'background:#e7f0ff;color:#1d4ed8;',
            self::ACTION_MARKED_NOT_RELEVANT => 'background:#f1f3f5;color:#4b5563;',
            self::ACTION_REVERTED_NOT_RELEVANT => 'background:#fff4e5;color:#b45309;',
            self::ACTION_DELETED => 'background:#fee2e2;color:#b91c1c;',
            self::ACTION_RESTORED => 'background:#e7f6ee;color:#0f7a3a;',
            default => 'background:#f1f3f5;color:#374151;',
        };
    }
}
