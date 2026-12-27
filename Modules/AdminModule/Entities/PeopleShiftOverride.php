<?php

namespace Modules\AdminModule\Entities;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UserManagement\Entities\User;

class PeopleShiftOverride extends Model
{
    use HasUuid;

    protected $table = 'people_shift_overrides';

    protected $fillable = [
        'user_id',
        'shift_date',
        'start_time',
        'end_time',
        'shift_slots',
        'is_off',
        'note',
        'created_by',
    ];

    protected $casts = [
        'shift_date' => 'date',
        'shift_slots' => 'array',
        'is_off' => 'boolean',
    ];

    /**
     * @return list<array{start: string, end: string}>
     */
    public function resolvedSlots(): array
    {
        if ($this->is_off) {
            return [];
        }

        $slots = \Modules\AdminModule\Services\EmployeeShiftService::normalizeSlots($this->shift_slots);
        if ($slots !== []) {
            return $slots;
        }

        return \Modules\AdminModule\Services\EmployeeShiftService::normalizeSlots([
            ['start' => $this->start_time, 'end' => $this->end_time],
        ]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
