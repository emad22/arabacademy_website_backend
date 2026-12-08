<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Teacher extends Model
{
    protected $fillable = [
        'appointment_plus_c_id',
        'appointment_plus_employee_id',

        'first_name',
        'middle_name',
        'last_name',
        'screen_name',
        'display_name',

        'login',
        'email',
        'status',
        'type_id',
        'user_group',
        'company',

        'bio',
        'notes',
        'picture_link',

        'home_phone',
        'work_phone',
        'cell_phone',

        'address',
        'city',
        'state',
        'zip',

        'location_id',
        'timezone_id',
        'entity_type_id',
        'sort_order',

        'raw_data',
    ];

    protected function casts(): array
    {
        return [
            'raw_data' => 'array',
        ];
    }

    public function getNameAttribute(): string
    {
        return $this->display_name ?: ($this->full_name ?: ($this->screen_name ?: 'Teacher'));
    }

    public function getFullNameAttribute(): string
    {
        return trim(
            collect([
                $this->first_name,
                $this->middle_name,
                $this->last_name,
            ])
                ->filter()
                ->implode(' ')
        );
    }
	
	public function appointments(): HasMany
	{
		return $this->hasMany(
			Appointment::class
		);
	}

    public function profile(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(TeacherProfile::class);
    }

    public function services(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'teacher_service');
    }

    public function availableSlots(): HasMany
    {
        return $this->hasMany(AvailableSlot::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(TeacherSchedule::class);
    }
}