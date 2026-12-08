<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Appointment extends Model
{
    protected $fillable = [
        'appointment_plus_id',
        'slot_key',
        'is_free_trial',
        'global_id',

        'teacher_id',
        'employee_id',
        'location_id',

        'customer_id',

        'customer_first_name',
        'customer_middle_name',
        'customer_last_name',
        'customer_email',
        'customer_phone',

        'service_id',
        'service_name',

        'appointment_date',

        'start_minutes',
        'end_minutes',

        'start_time',
        'end_time',

        'status_id',
        'status_description',
        'status_type',
        'booking_status',

        'recurrence_id',

        'type_id',
        'spots',

        'cost',
        'tip',

        'appointment_created_at',
        'appointment_updated_at',

        'timezone',
        'utc_offset',
        'timezone_abbreviation',

        'raw_data',
    ];

    protected function casts(): array
    {
        return [
            'appointment_date' => 'date',
            'is_free_trial'    => 'boolean',

            'cost' => 'decimal:2',
            'tip' => 'decimal:2',

            'appointment_created_at' => 'datetime',
            'appointment_updated_at' => 'datetime',

            'raw_data' => 'array',
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(
            Teacher::class
        );
    }

    public function getCustomerNameAttribute(): string
    {
        return trim(
            collect([
                $this->customer_first_name,
                $this->customer_middle_name,
                $this->customer_last_name,
            ])
                ->filter()
                ->implode(' ')
        );
    }
}