<?php

namespace Modules\LeadManagement\Entities;

use App\Support\StoragePathPrefix;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Modules\UserManagement\Entities\User;

class SuperfoneCallContact extends Model
{
    protected $fillable = [
        'superfone_call_id',
        'customer_phone_digits',
        'channel',
        'remarks',
        'attachment_disk',
        'attachment_path',
        'attachment_mime',
        'attachment_original_name',
        'employee_user_id',
        'contacted_at',
    ];

    public function call(): BelongsTo
    {
        return $this->belongsTo(SuperfoneCall::class, 'superfone_call_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_user_id')->withTrashed();
    }

    public function actorName(): string
    {
        $user = $this->employee;
        if (! $user) {
            return '';
        }

        $full = trim((string) (($user->first_name ?? '').' '.($user->last_name ?? '')));
        if ($full !== '') {
            return $full;
        }

        return (string) ($user->email ?: ($user->phone ?: ''));
    }

    public function formattedContactedAt(): string
    {
        $raw = $this->contacted_at ?: $this->created_at;
        if (! $raw) {
            return '';
        }

        try {
            $moment = $raw instanceof \Carbon\CarbonInterface
                ? Carbon::instance($raw)->timezone('Asia/Kolkata')
                : Carbon::parse((string) $raw, 'Asia/Kolkata');

            return $moment->format('d M Y, h:i A');
        } catch (\Throwable) {
            return (string) $raw;
        }
    }

    public function hasAttachment(): bool
    {
        return trim((string) ($this->attachment_path ?? '')) !== '';
    }

    public function attachmentStoragePath(): ?string
    {
        if (! $this->hasAttachment()) {
            return null;
        }

        return StoragePathPrefix::apply('superfone-call-contacts/'.ltrim((string) $this->attachment_path, '/'));
    }

    public function attachmentDisk(): string
    {
        return (string) ($this->attachment_disk ?: getDisk());
    }

    public function isImageAttachment(): bool
    {
        return str_starts_with(strtolower((string) ($this->attachment_mime ?? '')), 'image/');
    }

    public function isAudioAttachment(): bool
    {
        $mime = strtolower((string) ($this->attachment_mime ?? ''));

        return str_starts_with($mime, 'audio/') || $mime === 'video/mp4' || $mime === 'video/webm';
    }

    public function channelLabel(): string
    {
        return match ($this->channel) {
            'chat' => translate('Contacted_by_chat'),
            'not_picked' => translate('Customer_did_not_pick_up'),
            default => translate('Contacted_by_phone'),
        };
    }

    public function channelIcon(): string
    {
        return match ($this->channel) {
            'chat' => 'chat',
            'not_picked' => 'phone_missed',
            default => 'call',
        };
    }

    /**
     * Latest contact mark that applies to each call on the page.
     *
     * @param  iterable<int, SuperfoneCall>  $calls
     * @return array<int, self>
     */
    public static function marksForCalls(iterable $calls): array
    {
        $calls = collect($calls);
        if ($calls->isEmpty()) {
            return [];
        }

        $ids = $calls->pluck('id');
        $digits = $calls->pluck('customer_phone_digits')->filter(fn ($digits) => $digits !== null && $digits !== '')->unique()->values();
        $contacts = static::query()
            ->with(['employee:id,first_name,last_name,email,phone'])
            ->where(function ($query) use ($ids, $digits) {
                $query->whereIn('superfone_call_id', $ids);
                if ($digits->isNotEmpty()) {
                    $query->orWhereIn('customer_phone_digits', $digits);
                }
            })
            ->orderByDesc('contacted_at')
            ->orderByDesc('id')
            ->get();

        $marks = [];
        foreach ($calls as $call) {
            $start = (string) ($call->getRawOriginal('started_at') ?: $call->getRawOriginal('created_at'));
            $mark = $contacts->first(function (self $contact) use ($call, $start) {
                if ((int) $contact->superfone_call_id === (int) $call->id) {
                    return true;
                }

                $digits = (string) $call->customer_phone_digits;

                return $digits !== ''
                    && $contact->customer_phone_digits === $digits
                    && $start !== ''
                    && (string) $contact->contacted_at >= $start;
            });
            if ($mark) {
                $marks[$call->id] = $mark;
            }
        }

        return $marks;
    }

    /**
     * All contact marks that apply to a single call (direct marks and later marks on the same phone).
     *
     * @return Collection<int, self>
     */
    public static function allForCall(SuperfoneCall $call): Collection
    {
        $digits = (string) ($call->customer_phone_digits ?: '');
        $start = (string) ($call->getRawOriginal('started_at') ?: $call->getRawOriginal('created_at'));

        return static::query()
            ->with(['employee:id,first_name,last_name,email,phone'])
            ->where(function ($query) use ($call, $digits, $start) {
                $query->where('superfone_call_id', $call->id);
                if ($digits !== '' && $start !== '') {
                    $query->orWhere(function ($later) use ($digits, $start) {
                        $later->where('customer_phone_digits', $digits)
                            ->where('contacted_at', '>=', $start);
                    });
                }
            })
            ->orderByDesc('contacted_at')
            ->orderByDesc('id')
            ->get();
    }
}
