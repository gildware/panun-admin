<?php

namespace Modules\AdminModule\Entities;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;

class PeopleShiftTemplate extends Model
{
    use HasUuid;

    protected $table = 'people_shift_templates';

    protected $fillable = [
        'name',
        'start_time',
        'end_time',
        'shift_slots',
        'grace_minutes',
        'max_break_minutes',
        'is_active',
    ];

    protected $casts = [
        'shift_slots' => 'array',
        'grace_minutes' => 'integer',
        'max_break_minutes' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * @return list<array{start: string, end: string}>
     */
    public function resolvedSlots(): array
    {
        $slots = \Modules\AdminModule\Services\EmployeeShiftService::normalizeSlots($this->shift_slots);
        if ($slots !== []) {
            return $slots;
        }

        return \Modules\AdminModule\Services\EmployeeShiftService::normalizeSlots([
            ['start' => $this->start_time, 'end' => $this->end_time],
        ]);
    }

    public function windowLabel(): string
    {
        $slots = $this->resolvedSlots();
        if ($slots !== []) {
            return \Modules\AdminModule\Services\EmployeeShiftService::formatHumanSlots($slots);
        }

        return trim($this->start_time.' – '.$this->end_time);
    }
}
