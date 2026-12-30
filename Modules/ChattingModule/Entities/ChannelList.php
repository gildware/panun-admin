<?php

namespace Modules\ChattingModule\Entities;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChannelList extends Model
{
    use HasFactory, SoftDeletes, HasUuid;

    public const SEARCH_MAX_LENGTH = 80;

    public const SEARCH_MIN_TOKEN_LENGTH = 3;

    public const SEARCH_MAX_TOKENS = 3;

    protected $fillable = [
        'reference_id',
        'reference_type',
    ];

    //relation
    public function scopeFilterByType($query, $type = null)
    {
        return $query->when($type, function ($query, $type) {
            return $query->whereHas('channelUsers.user', function ($query) use ($type) {
                $query->where(function ($query) use ($type) {
                    if ($type == 'customer') {
                        $query->whereIn('user_type', CUSTOMER_USER_TYPES);
                    } elseif ($type == 'provider') {
                        $query->where('user_type', 'provider-admin');
                    } elseif ($type == 'serviceman') {
                        $query->where('user_type', 'provider-serviceman');
                    }
                });
            });
        });
    }

    /**
     * Search chats by the other person's name. A pasted sentence used to
     * become one nested EXISTS per word, which could pin MySQL for hours.
     *
     * @param  array<int, string>  $types
     * @param  string|array<int, mixed>|null  $keywords
     * @param  array<int, string>  $searchColumns
     */
    public function scopeSearchByUser($query, array $types, string|array|null $keywords, array $searchColumns): mixed
    {
        $normalized = self::normalizeChatSearch($keywords);
        if ($normalized['phrase'] === '') {
            return $query;
        }

        $userTypes = self::chatSearchUserTypes($types);
        $searchProvider = in_array('provider', $types, true);

        return $query->where(function ($query) use ($normalized, $searchColumns, $userTypes, $searchProvider) {
            if ($userTypes !== []) {
                $query->whereHas('channelUsers.user', function ($userQuery) use ($normalized, $searchColumns, $userTypes) {
                    $userQuery->whereIn('user_type', $userTypes);
                    self::applyChatNameSearch($userQuery, $normalized, $searchColumns, true);
                });
            }

            if ($searchProvider) {
                $method = $userTypes !== [] ? 'orWhereHas' : 'whereHas';
                $query->{$method}('channelUsers.user.provider', function ($providerQuery) use ($normalized) {
                    self::applyChatNameSearch(
                        $providerQuery,
                        $normalized,
                        ['company_name', 'contact_person_name', 'company_phone'],
                        false
                    );
                });
            }
        });
    }

    /**
     * @param  string|array<int, mixed>|null  $keywords
     * @return array{phrase: string, tokens: array<int, string>}
     */
    public static function normalizeChatSearch(string|array|null $keywords): array
    {
        if (is_array($keywords)) {
            $raw = trim(implode(' ', array_map(static fn ($keyword) => trim((string) $keyword), $keywords)));
        } else {
            $raw = trim((string) $keywords);
        }

        $raw = mb_substr(preg_replace('/\s+/u', ' ', $raw) ?? '', 0, self::SEARCH_MAX_LENGTH);
        if ($raw === '') {
            return ['phrase' => '', 'tokens' => []];
        }

        $tokens = [];
        foreach (preg_split('/\s+/u', $raw) ?: [] as $token) {
            $token = trim((string) $token);
            if (mb_strlen($token) < self::SEARCH_MIN_TOKEN_LENGTH) {
                continue;
            }
            $tokens[$token] = $token;
            if (count($tokens) >= self::SEARCH_MAX_TOKENS) {
                break;
            }
        }

        return [
            'phrase' => $raw,
            'tokens' => array_values($tokens),
        ];
    }

    /**
     * @param  array<int, string>  $types
     * @return array<int, string>
     */
    public static function chatSearchUserTypes(array $types): array
    {
        $userTypes = [];

        if (in_array('customer', $types, true)) {
            $userTypes = array_merge($userTypes, CUSTOMER_USER_TYPES);
        }
        if (in_array('provider', $types, true)) {
            $userTypes[] = 'provider-admin';
        }
        if (in_array('serviceman', $types, true)) {
            $userTypes[] = 'provider-serviceman';
        }

        return array_values(array_unique($userTypes));
    }

    /**
     * @param  array{phrase: string, tokens: array<int, string>}  $normalized
     * @param  array<int, string>  $columns
     */
    private static function applyChatNameSearch(Builder $query, array $normalized, array $columns, bool $includeFullName): void
    {
        $phraseLike = self::chatSearchLike($normalized['phrase']);
        $tokens = $normalized['tokens'];

        $query->where(function ($match) use ($columns, $includeFullName, $phraseLike, $tokens) {
            $match->where(function ($phraseMatch) use ($columns, $includeFullName, $phraseLike) {
                foreach ($columns as $column) {
                    $phraseMatch->orWhere($column, 'LIKE', $phraseLike);
                }
                if ($includeFullName) {
                    $phraseMatch->orWhereRaw(
                        "CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) LIKE ?",
                        [$phraseLike]
                    );
                }
            });

            if (count($tokens) > 1) {
                $match->orWhere(function ($tokenMatch) use ($columns, $tokens) {
                    foreach ($tokens as $token) {
                        $tokenLike = self::chatSearchLike($token);
                        $tokenMatch->where(function ($one) use ($columns, $tokenLike) {
                            foreach ($columns as $column) {
                                $one->orWhere($column, 'LIKE', $tokenLike);
                            }
                        });
                    }
                });
            }
        });
    }

    private static function chatSearchLike(string $value): string
    {
        return '%'.addcslashes($value, '%_\\').'%';
    }

    public function channelUsers(): HasMany
    {
        return $this->hasMany(ChannelUser::class, 'channel_id', 'id')->orderBy('id');
    }

    public function channelConversations(): HasMany
    {
        return $this->hasMany(ChannelConversation::class, 'channel_id', 'id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(ConversationFile::class, 'channel_id', 'id');
    }

    public function channelLastConversation(): HasOne
    {
        return $this->hasOne(ChannelConversation::class, 'channel_id', 'id')->with(['user', 'conversationLastFiles'])->latest();
    }

    protected static function newFactory()
    {
        return \Modules\ChattingModule\Database\factories\ChannelListFactory::new();
    }
}
