<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLES = ['admin', 'supervisor', 'security', 'warehouse', 'safety_officer', 'logistics'];

    public const STATUSES = ['active', 'inactive'];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'full_name',
        'email',
        'password',
        'status',
        'role',
        'email_new_requests',
        'email_cancelled_trips',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'email_new_requests' => 'boolean',
            'email_cancelled_trips' => 'boolean',
        ];
    }

    public function isActive(): bool
    {
        return strtolower((string) $this->status) === 'active';
    }

    /** May approve, clear or remove reported goods discrepancies. */
    public function canApproveDiscrepancies(): bool
    {
        return $this->isActive() && in_array($this->role, ['admin', 'supervisor'], true);
    }

    /** May authorise company vehicle trips and choose which vehicles and drivers are the company's. */
    public function canManageFleet(): bool
    {
        return $this->isActive() && in_array($this->role, ['admin', 'logistics'], true);
    }
}
