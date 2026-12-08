<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    protected $fillable = [
        'appointment_plus_service_id',
        'appointment_plus_c_id',
        'name',
        'description',
        'duration_minutes',
        'price',
        'currency',
        'color',
        'picture_link',
        'sort_order',
        'status',
        'category',
        'type_id',
        'allow_online_booking',
        'is_free_trial',
        'is_public',
        'name_ar',
        'description_ar',
        'buffer_time_minutes',
        'location_id',
        'raw_data',
    ];

    protected function casts(): array
    {
        return [
            'raw_data'             => 'array',
            'allow_online_booking' => 'boolean',
            'is_free_trial'        => 'boolean',
            'is_public'            => 'boolean',
            'price'                => 'decimal:2',
        ];
    }

    public function teachers(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Teacher::class, 'teacher_service');
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->name ?? 'Service';
    }
}
