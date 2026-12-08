<?php

namespace App\Models\Lms;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;
use App\Models\Course;

class LmsScormTrack extends Model
{
    use HasFactory;

    protected $table = 'lms_scorm_tracks';

    protected $fillable = [
        'user_id',
        'course_id',
        'lesson_status',
        'lesson_location',
        'score_raw',
        'score_min',
        'score_max',
        'suspend_data',
        'session_time',
        'total_time',
        'entry',
        'cmi_data',
    ];

    protected $casts = [
        'score_raw' => 'float',
        'score_min' => 'float',
        'score_max' => 'float',
        'cmi_data' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function isPassedOrCompleted(): bool
    {
        return in_array($this->lesson_status, ['completed', 'passed']);
    }
}
