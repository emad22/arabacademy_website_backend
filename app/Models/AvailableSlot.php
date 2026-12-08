<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AvailableSlot extends Model
{
    protected $fillable = [
        'appointment_plus_key',
        'employee_id',
        'teacher_id',
        'location_id',
        'service_id',
        'room_id',
        'slot_date',
        'start_minutes',
        'start_time',
        'timezone',
        'utc_offset',
        'timezone_abbreviation',
        'raw_data',
    ];

    protected function casts(): array
    {
        return [
            'slot_date' => 'date',
            'raw_data' => 'array',
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }
}