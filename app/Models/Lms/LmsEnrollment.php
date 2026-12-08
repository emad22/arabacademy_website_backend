<?php

namespace App\Models\Lms;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;
use App\Models\Course;

class LmsEnrollment extends Model
{
    use HasFactory;

    protected $table = 'lms_enrollments';

    protected $fillable = [
        'user_id',
        'course_id',
        'status',
        'progress_percent',
        'enrolled_at',
        'completed_at',
        'expires_at',
    ];

    protected $casts = [
        'enrolled_at' => 'datetime',
        'completed_at' => 'datetime',
        'expires_at' => 'datetime',
        'progress_percent' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function scormTrack()
    {
        $relation = $this->hasOne(LmsScormTrack::class, 'course_id', 'course_id');

        if ($this->user_id !== null) {
            $relation->where('user_id', $this->user_id);
        }

        return $relation;
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed' || $this->progress_percent >= 100;
    }

    public function isExpired(): bool
    {
        return $this->expires_at && $this->expires_at->isPast();
    }
}
