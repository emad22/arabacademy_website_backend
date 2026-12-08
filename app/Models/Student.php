<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Student extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'display_name',
        'date_of_birth',
        'gender',
        'nationality',
        'native_language',
        'arabic_level',
        'learning_goals',
        'preferred_schedule',
        'is_active',
        'enrolled_at',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth'      => 'date',
            'preferred_schedule' => 'array',
            'is_active'          => 'boolean',
            'enrolled_at'        => 'datetime',
        ];
    }

    // ── Relations ────────────────────────────────────────────────────────────

    /** The user account for this student */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Guardians who manage this student (parents of under-18 students) */
    public function guardians()
    {
        return $this->belongsToMany(User::class, 'guardian_student', 'student_id', 'guardian_id')
                    ->withPivot('relationship', 'can_book', 'can_pay')
                    ->withTimestamps();
    }

    // ── Scopes ───────────────────────────────────────────────────────────────

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
