<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = [
        'appointment_plus_customer_id',
        'appointment_plus_c_id',
        'first_name',
        'middle_name',
        'last_name',
        'email',
        'home_phone',
        'work_phone',
        'cell_phone',
        'address',
        'city',
        'state',
        'zip',
        'country',
        'birth_date',
        'gender',
        'notes',
        'referral_source',
        'status',
        'raw_data',
        'ap_created_at',
        'ap_updated_at',
    ];

    protected function casts(): array
    {
        return [
            'raw_data'   => 'array',
            'birth_date' => 'date',
            'ap_created_at' => 'datetime',
            'ap_updated_at' => 'datetime',
        ];
    }

    public function getFullNameAttribute(): string
    {
        return trim(
            collect([$this->first_name, $this->middle_name, $this->last_name])
                ->filter()
                ->implode(' ')
        );
    }

    public function getNameAttribute(): string
    {
        return $this->full_name ?: ($this->email ?? 'Customer');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'customer_id', 'appointment_plus_customer_id');
    }
}
