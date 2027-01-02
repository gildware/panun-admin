<?php

namespace Modules\LeadManagement\Entities;

use App\Support\StoragePathPrefix;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Modules\BookingModule\Entities\Booking;
use Modules\LeadManagement\Services\SuperfoneCallService;
use Modules\ProviderManagement\Entities\Provider;
use Modules\UserManagement\Entities\User;

class SuperfoneCall extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'cdr_uuid',
        'cdr_id',
        'cdr_request_uuid',
        'last_event',
        'direction',
        'disposition',
        'outcome',
        'duration_seconds',
        'ringing_seconds',
        'started_at',
        'answered_at',
        'ended_at',
        'customer_phone',
        'customer_phone_digits',
        'superfone_number',
        'organization_name',
        'staff_first_name',
        'staff_last_name',
        'staff_phone',
        'staff_name',
        'employee_user_id',
        'lead_id',
        'lead_followup_id',
        'provider_id',
        'customer_user_id',
        'booking_id',
        'booking_followup_id',
        'manual_unmatched',
        'wrapup_required_at',
        'wrapup_completed_at',
        'wrapup_completed_by',
        'wrapup_remarks',
        'wrapup_call_status',
        'wrapup_followup_snapshot',
        'wrapup_skip_reason',
        'wrapup_reverted_at',
        'wrapup_reverted_by',
        'wrapup_revert_reason',
        'wrapup_reverted_skip_reason',
        'wrapup_whatsapp_status',
        'wrapup_whatsapp_sent_at',
        'wrapup_whatsapp_message_id',
        'wrapup_whatsapp_body',
        'wrapup_whatsapp_skip_reason',
        'wrapup_whatsapp_error',
        'called_party_type',
        'recording_url',
        'recording_url_expires_at',
        'recording_file_expires_at',
        'recording_path',
        'recording_disk',
        'recording_mime',
        'recording_original_name',
        'recording_error',
        'summary_text',
        'summary_insights',
        'payloads',
        'deleted_by',
    ];

    protected $casts = [
        'cdr_id' => 'integer',
        'duration_seconds' => 'integer',
        'ringing_seconds' => 'integer',
        'started_at' => 'datetime',
        'answered_at' => 'datetime',
        'ended_at' => 'datetime',
        'recording_url_expires_at' => 'datetime',
        'recording_file_expires_at' => 'datetime',
        'deleted_at' => 'datetime',
        'summary_insights' => 'array',
        'payloads' => 'array',
        'manual_unmatched' => 'boolean',
        'wrapup_required_at' => 'datetime',
        'wrapup_completed_at' => 'datetime',
        'wrapup_reverted_at' => 'datetime',
        'wrapup_whatsapp_sent_at' => 'datetime',
        'wrapup_followup_snapshot' => 'array',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function deletedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by', 'id')->withTrashed();
    }

    public function followup(): BelongsTo
    {
        return $this->belongsTo(LeadFollowup::class, 'lead_followup_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_user_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_user_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function wrapupCompletedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'wrapup_completed_by', 'id')->withTrashed();
    }

    public function wrapupRevertedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'wrapup_reverted_by', 'id')->withTrashed();
    }

    public function contacts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SuperfoneCallContact::class, 'superfone_call_id');
    }

    public function changeLogs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SuperfoneCallChangeLog::class, 'superfone_call_id');
    }

    public function panelAudit(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(\Modules\AdminModule\Entities\SuperfoneCallPanelAudit::class, 'superfone_call_id');
    }

    public function isWrappedUp(): bool
    {
        return $this->wrapup_completed_at !== null;
    }

    public function wrapupStatus(): string
    {
        if ($this->wrapup_completed_at !== null) {
            return filled($this->wrapup_skip_reason) ? 'not_relevant' : 'wrapped';
        }

        return $this->wrapup_required_at !== null ? 'pending' : 'not_required';
    }

    /**
     * @return ?array{
     *     key: string,
     *     label: string,
     *     short_label: string,
     *     icon: string,
     *     tone: string,
     *     requires_remarks: bool,
     *     default_remark: string,
     *     default_followup_reason: string
     * }
     */
    public function wrapupCallStatusMeta(): ?array
    {
        return \Modules\LeadManagement\Services\CallWrapupService::callStatusMeta($this->wrapup_call_status);
    }

    public function wrapupCallStatusLabel(): ?string
    {
        $meta = $this->wrapupCallStatusMeta();

        return $meta ? $meta['label'] : null;
    }

    public function wrapupCallStatusShortLabel(): ?string
    {
        $meta = $this->wrapupCallStatusMeta();

        return $meta ? $meta['short_label'] : null;
    }

    public function wrapupCallStatusTone(): string
    {
        $meta = $this->wrapupCallStatusMeta();

        return $meta ? $meta['tone'] : 'muted';
    }

    public function needsLeadLink(): bool
    {
        return $this->lead_id === null && $this->customer_user_id === null;
    }

    /**
     * Inbound (and direction-unknown) calls tagged missed. Outbound misses are unanswered.
     */
    public function scopeMissed($query)
    {
        return $query->where('outcome', 'missed')->where(function ($inner) {
            $inner->whereNull('direction')->orWhere('direction', '!=', 'OUTBOUND');
        });
    }

    /**
     * Inbound calls that still raise the Calls badge: misses, and calls Superfone
     * never assigned to an agent. A later answered call, a wrap-up WhatsApp that
     * was sent, or a picked-up / chat contact mark clears every earlier one from
     * that number. An unanswered outbound attempt does not clear the queue.
     * The call rows keep their own result.
     */
    public function scopeAwaitingCallback($query)
    {
        $query->where(function ($candidate) {
            $candidate->where('outcome', 'missed')
                ->orWhere(function ($unallocated) {
                    $unallocated->where('disposition', 'UNALLOCATED')
                        ->where(function ($notAnswered) {
                            $notAnswered->whereNull('outcome')->orWhere('outcome', '!=', 'answered');
                        });
                });
        })->where(function ($inbound) {
            $inbound->whereNull('direction')->orWhere('direction', '!=', 'OUTBOUND');
        });

        if (\Illuminate\Support\Facades\Schema::hasColumn('superfone_calls', 'wrapup_whatsapp_status')) {
            $query->where(function ($whatsapp) {
                $whatsapp->whereNull('superfone_calls.wrapup_whatsapp_status')
                    ->orWhereNotIn('superfone_calls.wrapup_whatsapp_status', ['sent', 'already_sent']);
            });
        }

        return $query->where(function ($open) {
            $open->where(function ($withoutNumber) {
                $withoutNumber->where(function ($blank) {
                    $blank->whereNull('superfone_calls.customer_phone_digits')
                        ->orWhere('superfone_calls.customer_phone_digits', '');
                })->whereNotExists(function ($contact) {
                    $contact->selectRaw('1')
                        ->from('superfone_call_contacts')
                        ->whereColumn('superfone_call_contacts.superfone_call_id', 'superfone_calls.id')
                        ->whereIn('superfone_call_contacts.channel', ['phone', 'chat']);
                });
            })->orWhere(function ($withNumber) {
                $withNumber->whereNotNull('superfone_calls.customer_phone_digits')
                    ->where('superfone_calls.customer_phone_digits', '!=', '')
                    ->whereNotExists(function ($callback) {
                        $callback->selectRaw('1')
                            ->from('superfone_calls as callbacks')
                            ->whereColumn('callbacks.customer_phone_digits', 'superfone_calls.customer_phone_digits')
                            ->where('callbacks.customer_phone_digits', '!=', '')
                            ->where('callbacks.outcome', 'answered')
                            ->when(
                                \Illuminate\Support\Facades\Schema::hasColumn('superfone_calls', 'deleted_at'),
                                fn ($query) => $query->whereNull('callbacks.deleted_at')
                            )
                            ->whereRaw('COALESCE(callbacks.started_at, callbacks.created_at) >= COALESCE(superfone_calls.started_at, superfone_calls.created_at)');
                    });
                if (\Illuminate\Support\Facades\Schema::hasColumn('superfone_calls', 'wrapup_whatsapp_status')) {
                    $withNumber->whereNotExists(function ($whatsapp) {
                        $whatsapp->selectRaw('1')
                            ->from('superfone_calls as wa_calls')
                            ->whereColumn('wa_calls.customer_phone_digits', 'superfone_calls.customer_phone_digits')
                            ->where('wa_calls.customer_phone_digits', '!=', '')
                            ->whereIn('wa_calls.wrapup_whatsapp_status', ['sent', 'already_sent'])
                            ->when(
                                \Illuminate\Support\Facades\Schema::hasColumn('superfone_calls', 'deleted_at'),
                                fn ($query) => $query->whereNull('wa_calls.deleted_at')
                            )
                            ->whereRaw('COALESCE(wa_calls.started_at, wa_calls.created_at) >= COALESCE(superfone_calls.started_at, superfone_calls.created_at)');
                    });
                }
                $withNumber->whereNotExists(function ($contact) {
                        $contact->selectRaw('1')
                            ->from('superfone_call_contacts')
                            ->whereIn('superfone_call_contacts.channel', ['phone', 'chat'])
                            ->where(function ($match) {
                                $match->whereColumn('superfone_call_contacts.superfone_call_id', 'superfone_calls.id')
                                    ->orWhere(function ($later) {
                                        $later->whereColumn('superfone_call_contacts.customer_phone_digits', 'superfone_calls.customer_phone_digits')
                                            ->where('superfone_call_contacts.customer_phone_digits', '!=', '')
                                            ->whereRaw('superfone_call_contacts.contacted_at >= COALESCE(superfone_calls.started_at, superfone_calls.created_at)');
                                    });
                            });
                    });
            });
        });
    }

    /**
     * Calls an employee marked contacted, including earlier misses cleared by that mark.
     */
    public function scopeContacted($query)
    {
        return $query->where(function ($marked) {
            $marked->whereExists(function ($contact) {
                $contact->selectRaw('1')
                    ->from('superfone_call_contacts')
                    ->whereColumn('superfone_call_contacts.superfone_call_id', 'superfone_calls.id')
                    ->whereIn('superfone_call_contacts.channel', ['phone', 'chat']);
            })->orWhereExists(function ($contact) {
                $contact->selectRaw('1')
                    ->from('superfone_call_contacts')
                    ->whereColumn('superfone_call_contacts.customer_phone_digits', 'superfone_calls.customer_phone_digits')
                    ->where('superfone_call_contacts.customer_phone_digits', '!=', '')
                    ->whereIn('superfone_call_contacts.channel', ['phone', 'chat'])
                    ->whereRaw('superfone_call_contacts.contacted_at >= COALESCE(superfone_calls.started_at, superfone_calls.created_at)');
            });
        });
    }

    public function hasRecording(): bool
    {
        return ! empty($this->recording_path);
    }

    public function formatIst(string $attribute): string
    {
        $keys = [
            'started_at' => 'cdr_start',
            'answered_at' => 'cdr_answer',
            'ended_at' => 'cdr_end',
            'recording_url_expires_at' => 'cdr_recording_url_expires_at',
            'recording_file_expires_at' => 'cdr_recording_expire_at',
        ];

        $moment = isset($keys[$attribute])
            ? SuperfoneCallService::instantFromPayloads(is_array($this->payloads) ? $this->payloads : [], $keys[$attribute])
            : null;

        if ($moment === null && $this->{$attribute} instanceof CarbonInterface) {
            $moment = $this->{$attribute};
        }

        return $moment ? $moment->format('d M Y, h:i A') : '—';
    }

    public function durationLabel(): string
    {
        if ($this->duration_seconds === null) {
            return '—';
        }

        $seconds = max(0, (int) $this->duration_seconds);

        return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    public function outcomeLabel(): string
    {
        return match ($this->outcome) {
            'answered' => translate('Answered'),
            'unanswered' => translate('Unanswered'),
            'missed' => $this->direction === 'OUTBOUND' ? translate('Unanswered') : translate('Missed'),
            'other' => $this->disposition ?: translate('Other'),
            default => translate('Unknown'),
        };
    }

    public function directionLabel(): string
    {
        return match ($this->direction) {
            'INBOUND' => translate('Inbound'),
            'OUTBOUND' => translate('Outbound'),
            default => $this->direction ?: '—',
        };
    }

    public function recordingStoragePath(): ?string
    {
        if (! $this->hasRecording()) {
            return null;
        }

        return StoragePathPrefix::apply('lead-followups/'.$this->recording_path);
    }

    public function recordingDisk(): string
    {
        return $this->recording_disk ?: getDisk();
    }

    public function recordingUrl(): ?string
    {
        $path = $this->recordingStoragePath();
        if ($path === null) {
            return null;
        }

        try {
            return Storage::disk($this->recordingDisk())->url($path);
        } catch (\Throwable) {
            return null;
        }
    }
};
