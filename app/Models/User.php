<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'nama_lengkap',
        'nim',
        'email',
        'no_whatsapp',
        'password',
        'role',
        'managed_lab',
        'program_studi',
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

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isSuperAdmin(): bool
    {
        return $this->isAdmin() && empty($this->managed_lab);
    }

    public function canManageLab(?string $lab): bool
    {
        if (!$this->isAdmin()) {
            return false;
        }

        if (empty($this->managed_lab)) {
            return true;
        }

        return $this->managed_lab === $lab;
    }

    public function managedLabLabel(): string
    {
        return $this->managed_lab ?: 'Semua Lab (Kepala Lab)';
    }

    public function isMahasiswa(): bool
    {
        return $this->role === 'mahasiswa';
    }

    public function isDosen(): bool
    {
        return $this->role === 'dosen';
    }

    public function borrowings()
    {
        return $this->hasMany(Borrowing::class, 'mahasiswa_id');
    }

    public function processedBorrowings()
    {
        return $this->hasMany(Borrowing::class, 'diproses_oleh');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeMahasiswa($query)
    {
        return $query->where('role', 'mahasiswa');
    }

    public function scopeDosen($query)
    {
        return $query->where('role', 'dosen');
    }
}
