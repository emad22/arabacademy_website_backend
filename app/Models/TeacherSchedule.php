<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherSchedule extends Model
{
    protected $fillable = [
        'teacher_id',
        'day_of_week',
        'is_off',
        'first_appt_minutes',
        'last_appt_minutes',
        'start_time',
        'end_time',
    ];

    protected function casts(): array
    {
        return [
            'is_off' => 'boolean',
            'first_appt_minutes' => 'integer',
            'last_appt_minutes' => 'integer',
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }
}
