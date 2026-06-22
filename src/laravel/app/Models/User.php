<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_blocked',
        'organization_id',
        'invited_by',
        'agreed_to_privacy',
        'phone',
        'last_active_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'agreed_to_privacy' => 'boolean',
        'is_blocked' => 'boolean',
        'last_active_at' => 'datetime',
    ];

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function inviter()
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function createdInvitations()
    {
        return $this->hasMany(InvitationCode::class, 'created_by');
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isMedicalStaff(): bool
    {
        return $this->role === 'medical_staff';
    }

    public function isGuest(): bool
    {
        return $this->role === 'guest';
    }

    public function isBlocked(): bool
    {
        return (bool) ($this->is_blocked ?? false);
    }
}
