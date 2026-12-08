<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherProfile extends Model
{
    protected $fillable = [
        'teacher_id',
        'photo',
        'bio_en',
        'bio_ar',
        'specialties',
        'languages',
        'intro_video_url',
        'is_public',
        'public_order',
        'rating_avg',
        'rating_count',
    ];

    protected function casts(): array
    {
        return [
            'specialties'  => 'array',
            'languages'    => 'array',
            'is_public'    => 'boolean',
            'public_order' => 'integer',
            'rating_avg'   => 'decimal:2',
            'rating_count' => 'integer',
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }
}
