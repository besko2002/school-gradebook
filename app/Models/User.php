<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'password_hash', 'role', 'is_active',
        'student_number', 'activation_token_hash', 'activation_expires_at', 'activated_at',
    ];

    protected $hidden = [
        'password_hash', 'remember_token', 'activation_token_hash',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'email_verified_at' => 'datetime',
        'student_number' => 'string',
        'activation_expires_at' => 'datetime',
        'activated_at' => 'datetime',
    ];

    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }

    public function hasRole(string $role): bool
    {
        return $this->role === $role;
    }

    // ---- Scopes ----

    public function scopeStudentNumber($query, ?string $number)
    {
        return $query->when($number, fn ($q, $number) => $q->where('student_number', $number));
    }

    public function scopeRole($query, string $role)
    {
        return $query->where('role', $role);
    }

    // ---- Activation ----

    public function isActivationValid(): bool
    {
        return $this->activation_token_hash !== null
            && $this->activation_expires_at !== null
            && $this->activation_expires_at->isFuture();
    }

    public static function findByActivationToken(string $token): ?self
    {
        return static::query()
            ->where('activation_token_hash', hash('sha256', $token))
            ->where('activation_expires_at', '>', now())
            ->first();
    }

    // ---- Relationships ----

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'student_id');
    }

    public function teacherOf(): HasMany
    {
        return $this->hasMany(Classroom::class, 'teacher_id');
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'student_id');
    }
}
