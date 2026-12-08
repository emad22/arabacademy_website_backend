<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    protected $fillable = [
        'appointment_plus_location_id',
        'appointment_plus_c_id',
        'name',
        'description',
        'phone',
        'email',
        'address',
        'city',
        'state',
        'zip',
        'country',
        'picture_link',
        'timezone_id',
        'sort_order',
        'status',
        'raw_data',
    ];

    protected function casts(): array
    {
        return [
            'raw_data' => 'array',
        ];
    }

    public function teachers(): HasMany
    {
        return $this->hasMany(Teacher::class, 'location_id', 'appointment_plus_location_id');
    }
}
