<?php

namespace Modules\ProviderManagement\Entities;

use App\Support\ProviderPhone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingIgnore;
use Modules\BusinessSettingsModule\Entities\PackageSubscriber;
use Modules\BusinessSettingsModule\Entities\Storage;
use Modules\ReviewModule\Entities\Review;
use Modules\LeadManagement\Entities\CustomerLeadArea;
use Modules\UserManagement\Entities\Serviceman;
use Modules\UserManagement\Entities\User;
use App\Traits\HasUuid;
use Modules\ZoneManagement\Entities\Zone;

class Provider extends Model
{
    use HasFactory;
    use HasUuid;
    use SoftDeletes;

    protected $casts = [
        'order_count' => 'integer',
        'service_man_count' => 'integer',
        'service_capacity_per_day' => 'integer',
        'rating_count' => 'integer',
        'avg_rating' => 'float',
        'commission_status' => 'integer',
        'commission_percentage' => 'float',
        'commission_tier_setup' => 'array',
        'is_active' => 'integer',
        'app_availability' => 'integer',
        'allow_advertisement' => 'integer',
        'is_approved' => 'integer',
        'approved_at' => 'datetime',
        'coordinates' => 'json',
        'company_identity_images' => 'array',
        'is_active_for_jobs' => 'integer',
    ];

    /** Districts of the Kashmir division, offered in the provider "District" select. */
    public const KASHMIR_DISTRICTS = [
        'Anantnag',
        'Bandipora',
        'Baramulla',
        'Budgam',
        'Ganderbal',
        'Kulgam',
        'Kupwara',
        'Pulwama',
        'Shopian',
        'Srinagar',
    ];

    protected $fillable = [];

    protected $hidden = [];

    protected $appends = ['logo_full_path', 'cover_image_full_path', 'company_identity_images_full_path', 'contact_person_photo_full_path', 'list_avatar_full_path'];

    public function scopeOfStatus($query, $status)
    {
        $query->where('is_active', '=', $status);
        if ((int) $status === 1 && is_customer_api_request()) {
            $query->availableInCustomerApp();
        }
    }

    /**
     * Customer app discovery: App Availability must be on.
     */
    public function scopeAvailableInCustomerApp($query)
    {
        $query->where('app_availability', 1);
    }

    public function scopeOfApproval($query, $status)
    {
        $query->where('is_approved', '=', $status);
    }

    /**
     * Providers subscribed to at least one category/subcategory that is on for the customer app.
     */
    public function scopeHasCustomerAppVisibleSubscription($query)
    {
        $query->whereHas('subscribed_services', function ($subscription) {
            $subscription->visibleInCustomerAppCatalog();
        });
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->where('user_type', 'provider-admin');
    }

    public function deniedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'denied_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'zone_id');
    }

    /**
     * Leaf (and only operational) zones this provider serves — use for eligibility.
     */
    public function zones(): BelongsToMany
    {
        return $this->belongsToMany(Zone::class, 'provider_zone')->withTimestamps();
    }

    /**
     * Neighbourhood / locality for this provider (same catalog as leads). One area only.
     */
    public function areas(): BelongsToMany
    {
        return $this->belongsToMany(CustomerLeadArea::class, 'provider_area', 'provider_id', 'area_id')->withTimestamps();
    }

    /**
     * Sync the provider's single area from form/API input (existing id or free-typed name).
     */
    public function syncServiceAreasFromInput(mixed $raw): void
    {
        $ids = CustomerLeadArea::resolveIds($raw);
        $this->areas()->sync(array_slice($ids, 0, 1));
    }

    public function scopeCoveringLeafZone($query, ?string $leafZoneId)
    {
        return static::applyCoveringZoneScope($query, $leafZoneId);
    }

    /**
     * Cover providers for a zone, whether it's a leaf or a parent zone.
     * Matches providers whose coverage overlaps the selection (parent, exact, or child zones).
     */
    public function scopeCoveringZoneOrDescendants($query, ?string $zoneId)
    {
        return static::applyCoveringZoneScope($query, $zoneId);
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<static>  $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    protected static function applyCoveringZoneScope($query, ?string $zoneId)
    {
        if (! $zoneId) {
            return $query->whereRaw('1 = 0');
        }

        $zoneIds = Zone::coverageMatchZoneIds((string) $zoneId);
        if ($zoneIds === []) {
            return $query->whereRaw('1 = 0');
        }

        $table = $query->getModel()->getTable();

        return $query->where(function ($outer) use ($zoneIds, $table) {
            $outer->whereHas('zones', function ($q) use ($zoneIds) {
                $q->whereIn('zones.id', $zoneIds);
            })->orWhere(function ($q) use ($zoneIds, $table) {
                $q->whereDoesntHave('zones')
                    ->whereIn($table . '.zone_id', $zoneIds);
            });
        });
    }

    /**
     * Leaf zone IDs this provider serves (pivot), with legacy zone_id fallback.
     *
     * @return array<int, string>
     */
    public function coveredLeafZoneIds(): array
    {
        if ($this->relationLoaded('zones') && $this->zones->isNotEmpty()) {
            return $this->zones->pluck('id')->map(fn ($id) => (string) $id)->unique()->values()->all();
        }

        $ids = $this->zones()->pluck('zones.id')->filter()->map(fn ($id) => (string) $id)->unique()->values()->all();
        if ($ids === [] && $this->zone_id) {
            return [(string) $this->zone_id];
        }

        return $ids;
    }

    public function bank_detail(): HasOne
    {
        return $this->hasOne(BankDetail::class, 'provider_id');
    }

    public function bank_details(): HasMany
    {
        return $this->hasMany(BankDetail::class, 'provider_id');
    }

    public function bookings($booking_status = null): HasMany
    {
        if ($booking_status == null) {
            return $this->hasMany(Booking::class, 'provider_id');
        }

        return $this->hasMany(Booking::class, 'provider_id')->where('booking_status', $booking_status);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(FavoriteProvider::class, 'provider_id', 'id');
    }

    public function subscribed_services(): HasMany
    {
        return $this->hasMany(SubscribedService::class, 'provider_id')->where('is_subscribed', 1);
    }

    public function expertise(): HasMany
    {
        return $this->hasMany(ProviderExpertise::class, 'provider_id');
    }

    public function servicemen(): HasMany
    {
        return $this->hasMany(Serviceman::class, 'provider_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'provider_id', 'id');
    }

    public function givenCustomerReviews(): HasMany
    {
        return $this->hasMany(\Modules\ReviewModule\Entities\ProviderCustomerReview::class, 'provider_id', 'id');
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(\Modules\ProviderManagement\Entities\ProviderIncident::class, 'provider_id', 'id');
    }

    public function showcaseItems(): HasMany
    {
        return $this->hasMany(ProviderShowcaseItem::class, 'provider_id', 'id');
    }

    public function questionnaire(): HasOne
    {
        return $this->hasOne(ProviderQuestionnaire::class, 'provider_id');
    }

    public function storage()
    {
        return $this->hasOne(Storage::class, 'model_id');
    }

    public function packageSubscriptions()
    {
        return $this->hasOne(PackageSubscriber::class);
    }
    public function ignoredBookings()
    {
        return $this->hasMany(BookingIgnore::class);
    }


    public function getLogoFullPathAttribute(): ?string
    {
        $defaultPath = asset('assets/provider-module/img/user2x.png');
        $image = $this->logo;

        if (! $image || strlen((string) $image) < 2) {
            return request()->is('api/*') ? null : $defaultPath;
        }

        $resolved = resolve_media_storage_url(
            resolve_stored_media_key((string) $image, \App\Support\MediaStoragePath::legacyPrefixForProviderLogo()),
            '',
            $this->storage?->storage_type,
            request()->is('api/*') ? null : $defaultPath
        );

        if (request()->is('api/*') && ($resolved === null || $resolved === '' || $resolved === $defaultPath)) {
            return null;
        }

        return $resolved ?? (request()->is('api/*') ? null : $defaultPath);
    }

    public function getCoverImageFullPathAttribute(): ?string
    {
        $defaultPath = asset('assets/provider-module/img/user2x.png');
        $image = $this->cover_image;

        if (! $image || strlen((string) $image) < 2) {
            return request()->is('api/*') ? null : $defaultPath;
        }

        $resolved = resolve_media_storage_url(
            resolve_stored_media_key((string) $image, \App\Support\MediaStoragePath::legacyPrefixForProviderCover()),
            '',
            $this->storage?->storage_type,
            request()->is('api/*') ? null : $defaultPath
        );

        if (request()->is('api/*') && ($resolved === null || $resolved === '' || $resolved === $defaultPath)) {
            return null;
        }

        return $resolved ?? (request()->is('api/*') ? null : $defaultPath);
    }

    public function getContactPersonPhotoFullPathAttribute(): ?string
    {
        $defaultPath = asset('assets/admin-module/img/placeholder.png');
        $photo = $this->contact_person_photo;

        if (! $photo || strlen((string) $photo) < 2) {
            return request()->is('api/*') ? null : $defaultPath;
        }

        $resolved = resolve_media_storage_url(
            resolve_stored_media_key((string) $photo, 'provider/contact_person_photo/'),
            '',
            null,
            request()->is('api/*') ? null : $defaultPath
        );

        if (request()->is('api/*') && ($resolved === null || $resolved === '' || $resolved === $defaultPath)) {
            return null;
        }

        return $resolved ?? (request()->is('api/*') ? null : $defaultPath);
    }

    /**
     * Avatar for admin lists: company logo when set, otherwise contact person photo.
     * Skips Storage::exists() checks — those remote round-trips make provider list hang.
     * Blade already has onerror fallback to a local placeholder.
     */
    public function getListAvatarFullPathAttribute(): ?string
    {
        $defaultPath = asset('assets/provider-module/img/user2x.png');
        $isApi = request()->is('api/*');

        if ($this->hasStoredListAvatarFilename($this->logo)) {
            $resolved = resolve_media_storage_url(
                resolve_stored_media_key((string) $this->logo, \App\Support\MediaStoragePath::legacyPrefixForProviderLogo()),
                '',
                $this->storage?->storage_type,
                $isApi ? null : $defaultPath,
                false
            );

            return $resolved ?? ($isApi ? null : $defaultPath);
        }

        if ($this->hasStoredListAvatarFilename($this->contact_person_photo)) {
            $resolved = resolve_media_storage_url(
                resolve_stored_media_key((string) $this->contact_person_photo, 'provider/contact_person_photo/'),
                '',
                null,
                $isApi ? null : $defaultPath,
                false
            );

            return $resolved ?? ($isApi ? null : $defaultPath);
        }

        return $isApi ? null : $defaultPath;
    }

    private function hasStoredListAvatarFilename(mixed $filename): bool
    {
        if ($filename === null || $filename === '') {
            return false;
        }

        $filename = (string) $filename;

        return strlen($filename) >= 2 && $filename !== 'def.png';
    }

    public function getCompanyIdentityImagesFullPathAttribute()
    {
        $path = 'provider/company-identity/';

        return getIdentityImageFullPath(
            identityImages: $this->company_identity_images ?? [],
            path: $path,
            defaultPath: null
        );
    }

    public static function boot()
    {
        parent::boot();

        // Always store provider phones as "+91XXXXXXXXXX", whichever code path saves them.
        self::saving(function ($model) {
            foreach (['contact_person_phone', 'company_phone'] as $column) {
                $value = $model->getAttribute($column);
                if ($value === null || $value === '') {
                    continue;
                }
                $canonical = ProviderPhone::canonical((string) $value);
                if ($canonical !== null) {
                    $model->setAttribute($column, $canonical);
                }
            }
        });

        self::creating(function ($model) {
            // ... code here
        });

        self::created(function ($model) {
            // ... code here
        });

        self::updated(function ($model) {
            // ... code here
        });

        self::deleting(function ($model) {
            // ... code here
        });

        self::deleted(function ($model) {
            // Prefer a fresh query: eager-loaded servicemen may already be deleted mid-destroy.
            $model->servicemen()->with('user')->get()->each(function ($serviceman) {
                $serviceman->user?->update(['is_active' => 0]);
            });
        });

        static::saved(function ($model) {
            $storageType = getDisk();
            if ($model->isDirty('logo') && $storageType != 'public') {
                saveSingleImageDataToStorage(model: $model, modelColumn: 'logo', storageType: $storageType);
            }
            if ($model->isDirty('cover_image') && $storageType != 'public') {
                saveSingleImageDataToStorage(model: $model, modelColumn: 'cover_image', storageType: $storageType);
            }
        });
    }
}
