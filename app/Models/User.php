<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'avatar',
        'phone',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Check if this user has any administrative role.
     * Uses Spatie roles; falls back to legacy 'role' column during migration.
     */
    public function isAdmin(): bool
    {
        // Spatie check (preferred)
        if ($this->relationLoaded('roles') || $this->roles()->exists()) {
            return $this->hasRole(['super_admin', 'admin']);
        }
        // Legacy fallback
        return in_array($this->role, ['admin', 'super_admin']);
    }

    /**
     * Revoke all tokens when security-sensitive changes happen
     * (password change, role change, account suspension).
     */
    public function revokeAllTokens(): void
    {
        $this->tokens()->delete();
    }

    // ── Relations ────────────────────────────────────────────────────────────

    /** The student profile linked to this user account (for role = student) */
    public function student()
    {
        return $this->hasOne(\App\Models\Student::class);
    }

    /**
     * Students this user manages as a parent/guardian.
     * Used for scope checks in AppointmentPolicy.
     */
    public function managedStudents()
    {
        return $this->belongsToMany(
            \App\Models\Student::class,
            'guardian_student',
            'guardian_id',
            'student_id'
        )->withPivot('relationship', 'can_book', 'can_pay');
    }

    // ── LMS Relations ─────────────────────────────────────────────────────────

    public function lmsEnrollments()
    {
        return $this->hasMany(\App\Models\Lms\LmsEnrollment::class);
    }

    public function lmsTracks()
    {
        return $this->hasMany(\App\Models\Lms\LmsScormTrack::class);
    }

    public function lmsCertificates()
    {
        return $this->hasMany(\App\Models\Lms\LmsCertificate::class);
    }
}

