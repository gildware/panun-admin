<?php

namespace Modules\BookingModule\Entities;

use App\Support\StoragePathPrefix;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Modules\UserManagement\Entities\User;

class BookingFollowup extends Model
{
    public const URGENCY_HIGH = 'high';
    public const URGENCY_MEDIUM = 'medium';
    public const URGENCY_LOW = 'low';

    public const CHANNEL_CALL = 'call';
    public const CHANNEL_WHATSAPP = 'whatsapp';

    public const ACTION_TAKEN = 'taken';
    public const ACTION_RESCHEDULE = 'reschedule';

    public const URGENCIES = [
        self::URGENCY_HIGH,
        self::URGENCY_MEDIUM,
        self::URGENCY_LOW,
    ];

    public const CONTACT_CHANNELS = [
        self::CHANNEL_CALL,
        self::CHANNEL_WHATSAPP,
    ];

    public const FOLLOWUP_ACTIONS = [
        self::ACTION_TAKEN,
        self::ACTION_RESCHEDULE,
    ];

    public const CALLED_PARTY_CUSTOMER = 'customer';
    public const CALLED_PARTY_PROVIDER = 'provider';
    public const CALLED_PARTY_OTHER = 'other';

    public const CALLED_PARTY_TYPES = [
        self::CALLED_PARTY_CUSTOMER,
        self::CALLED_PARTY_PROVIDER,
        self::CALLED_PARTY_OTHER,
    ];

    protected $attributes = [
        'urgency' => self::URGENCY_MEDIUM,
    ];

    protected $fillable = [
        'booking_id',
        'date',
        'followup_at',
        'due_followup_at',
        'next_followup_at',
        'rescheduled_at',
        'reason',
        'for',
        'status',
        'remarks',
        'contact_channel',
        'call_medium',
        'called_from_number',
        'call_direction',
        'call_format',
        'call_duration_seconds',
        'call_status',
        'whatsapp_status',
        'whatsapp_sent_at',
        'whatsapp_message_id',
        'whatsapp_body',
        'whatsapp_skip_reason',
        'whatsapp_error',
        'called_party_type',
        'called_name',
        'called_number',
        'called_provider_id',
        'conference_participants',
        'recording_path',
        'recording_disk',
        'recording_mime',
        'recording_original_name',
        'recording_transcript',
        'recording_summary',
        'transcribed_at',
        'urgency',
        'reschedule_reason',
        'created_by',
    ];

    protected $casts = [
        'date' => 'datetime',
        'followup_at' => 'datetime',
        'due_followup_at' => 'datetime',
        'next_followup_at' => 'datetime',
        'rescheduled_at' => 'datetime',
        'transcribed_at' => 'datetime',
        'call_duration_seconds' => 'integer',
        'whatsapp_sent_at' => 'datetime',
        'conference_participants' => 'array',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function calledProvider(): BelongsTo
    {
        return $this->belongsTo(\Modules\ProviderManagement\Entities\Provider::class, 'called_provider_id');
    }

    public function calledPartyTypeLabel(): ?string
    {
        return match ($this->called_party_type) {
            self::CALLED_PARTY_CUSTOMER => translate('Customer'),
            self::CALLED_PARTY_PROVIDER => translate('Provider'),
            self::CALLED_PARTY_OTHER => translate('Other'),
            default => null,
        };
    }

    public function calledPartyDisplay(): string
    {
        $name = trim((string) ($this->called_name ?? ''));
        $number = trim((string) ($this->called_number ?? ''));

        if ($name !== '' && $number !== '') {
            return $name.' ('.$number.')';
        }

        if ($name !== '') {
            return $name;
        }

        return $number !== '' ? $number : '—';
    }

    public function hasRecording(): bool
    {
        return ! empty($this->recording_path);
    }

    public function hasWhatsappProof(): bool
    {
        $mime = (string) ($this->recording_mime ?? '');

        return $this->hasRecording() && (str_starts_with($mime, 'image/') || $mime === 'application/pdf');
    }

    public function hasTranscript(): bool
    {
        return ! empty($this->recording_transcript);
    }

    public function recordingDisk(): string
    {
        return $this->recording_disk ?: getDisk();
    }

    /**
     * Resolve the stored audio object key.
     *
     * Manual booking uploads live under booking-followups/; Superfone-synced
     * call recordings are stored under lead-followups/ and only the filename
     * is copied onto the booking follow-up row.
     */
    public function recordingStoragePath(): ?string
    {
        if (! $this->hasRecording()) {
            return null;
        }

        $relative = ltrim((string) $this->recording_path, '/');
        $disk = Storage::disk($this->recordingDisk());

        foreach (['booking-followups/', 'lead-followups/'] as $dir) {
            $path = StoragePathPrefix::apply($dir.$relative);
            if ($disk->exists($path)) {
                return $path;
            }
        }

        return null;
    }

    public function getRecordingUrlAttribute(): ?string
    {
        if (! $this->hasRecording()) {
            return null;
        }

        return route('admin.booking.followup.recording', $this);
    }

    public function contactChannelLabel(): ?string
    {
        return match ($this->contact_channel) {
            self::CHANNEL_CALL => translate('Call'),
            self::CHANNEL_WHATSAPP => translate('WhatsApp'),
            default => null,
        };
    }

    public function callMediumLabel(): ?string
    {
        $meta = \Modules\LeadManagement\Services\ManualCallLogWrapupService::callMediumMeta($this->call_medium);

        return $meta ? $meta['short_label'] : null;
    }

    public function callDirectionLabel(): ?string
    {
        return \Modules\LeadManagement\Services\ManualCallLogWrapupService::callDirectionLabel($this->call_direction);
    }

    public function isConferenceCall(): bool
    {
        return \Modules\LeadManagement\Services\ManualCallLogWrapupService::normalizeCallFormat(
            $this->call_format,
            $this->call_medium
        ) === \Modules\LeadManagement\Services\ManualCallLogWrapupService::FORMAT_CONFERENCE;
    }

    public function callFormatLabel(): ?string
    {
        return \Modules\LeadManagement\Services\ManualCallLogWrapupService::callFormatLabel($this->call_format);
    }

    /**
     * @return list<array{type: string, id: ?string, name: string, phone: ?string}>
     */
    public function conferenceParticipantList(): array
    {
        return is_array($this->conference_participants) ? $this->conference_participants : [];
    }

    public function conferenceSummaryLabel(): ?string
    {
        return \Modules\LeadManagement\Services\ManualCallLogWrapupService::formatConferenceParticipants(
            $this->conferenceParticipantList()
        );
    }

    public function callDurationLabel(): string
    {
        return \Modules\LeadManagement\Services\ManualCallLogWrapupService::formatDuration($this->call_duration_seconds);
    }

    public function callStatusLabel(): ?string
    {
        $meta = \Modules\LeadManagement\Services\CallWrapupService::callStatusMeta($this->call_status);

        return $meta ? $meta['label'] : null;
    }

    public function callStatusShortLabel(): ?string
    {
        $meta = \Modules\LeadManagement\Services\CallWrapupService::callStatusMeta($this->call_status);

        return $meta ? $meta['short_label'] : null;
    }

    public function callStatusTone(): string
    {
        $meta = \Modules\LeadManagement\Services\CallWrapupService::callStatusMeta($this->call_status);

        return $meta ? $meta['tone'] : 'muted';
    }

    public function whatsappStatusLabel(): ?string
    {
        return \Modules\LeadManagement\Services\ManualCallLogWrapupService::whatsappStatusLabel($this->whatsapp_status);
    }

    public function isRescheduled(): bool
    {
        return $this->status === 'rescheduled';
    }

    public function isTaken(): bool
    {
        return $this->status === 'completed';
    }

    public function followupStatusLabel(): string
    {
        return match ($this->status) {
            'rescheduled' => translate('Cannot_take_now'),
            'completed' => translate('Taken'),
            'scheduled' => translate('Scheduled'),
            'cancelled' => translate('Cancelled'),
            default => translate(ucfirst((string) $this->status)),
        };
    }

    /**
     * @return list<string>
     */
    public static function parseTranscriptLines(string $transcript): array
    {
        $transcript = trim($transcript);
        if ($transcript === '') {
            return [];
        }

        $transcript = preg_replace("/\r\n|\r|\n/", "\n", $transcript) ?? $transcript;
        $transcript = preg_replace('/\s*(?=Support:|Customer:|User:)/i', "\n", $transcript) ?? $transcript;

        $chunks = preg_split('/(?=(?:Support:|Customer:|User:))/i', $transcript) ?: [];
        $lines = [];

        foreach ($chunks as $chunk) {
            $chunk = trim($chunk);
            if ($chunk === '') {
                continue;
            }

            $chunk = preg_replace('/^Customer:/i', 'User:', $chunk) ?? $chunk;
            $lines[] = $chunk;
        }

        return $lines;
    }

    public static function formatTranscript(string $transcript): string
    {
        return implode("\n", self::parseTranscriptLines($transcript));
    }

    public static function transcriptLineClass(string $line): string
    {
        if (preg_match('/^User:/i', trim($line))) {
            return 'voice-call-transcript-line--user';
        }

        if (preg_match('/^Support:/i', trim($line))) {
            return 'voice-call-transcript-line--llm';
        }

        return '';
    }
}
