<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Course extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'slug',
        'category',
        'level',
        'price',
        'currency',
        'duration_weeks',
        'total_hours',
        'thumbnail_url',
        'description',
        'overview',
        'learning_outcomes',
        'target_audience',
        'status',
        'is_featured',
        'order',
        'scorm_version',
        'scorm_package_path',
        'launch_path',
    ];

    protected $casts = [
        'price'             => 'float',
        'duration_weeks'    => 'integer',
        'total_hours'       => 'integer',
        'learning_outcomes' => 'array',
        'is_featured'       => 'boolean',
        'order'             => 'integer',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($course) {
            if (empty($course->slug)) {
                $course->slug = Str::slug($course->title) . '-' . Str::random(5);
            }
        });

        static::saved(function ($course) {
            \Illuminate\Support\Facades\Cache::forget("course:{$course->slug}");
            if (\Illuminate\Support\Facades\Cache::supportsTags()) {
                \Illuminate\Support\Facades\Cache::tags(['courses'])->flush();
            }
        });

        static::deleted(function ($course) {
            \Illuminate\Support\Facades\Cache::forget("course:{$course->slug}");
            if (\Illuminate\Support\Facades\Cache::supportsTags()) {
                \Illuminate\Support\Facades\Cache::tags(['courses'])->flush();
            }
        });
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(CourseLesson::class)->orderBy('order', 'asc');
    }

    public function scopePublished($query)
    {
        return $query->where('status', 'published');
    }

    public function lmsEnrollments(): HasMany
    {
        return $this->hasMany(\App\Models\Lms\LmsEnrollment::class);
    }

    public function lmsTracks(): HasMany
    {
        return $this->hasMany(\App\Models\Lms\LmsScormTrack::class);
    }
}
