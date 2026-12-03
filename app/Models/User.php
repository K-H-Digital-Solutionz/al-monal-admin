<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'role',
        'is_super_admin',
        'permissions',
        'password',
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
            'is_super_admin' => 'boolean',
            'permissions' => 'array',
        ];
    }

    /**
     * Check if user is admin
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin' || $this->is_super_admin;
    }

    public function isSuperAdmin(): bool
    {
        // 1) Explicit flag from DB
        $raw = $this->attributes['is_super_admin'] ?? null;
        if ($raw === true || $raw === 1 || $raw === '1' || $raw === 'true' || $raw === 'yes') {
            return true;
        }
        if (is_numeric($raw) && (int) $raw === 1) {
            return true;
        }

        // 2) Casted attribute
        if (filter_var($this->is_super_admin, FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }

        // 3) Known super admin emails (fallback)
        $emails = [
            'superadmin@al-monal.com'
        ];
        $email = strtolower(trim((string) ($this->email ?? '')));
        if ($email !== '' && in_array($email, $emails, true)) {
            return true;
        }

        return false;
    }

    public static function permissionList(): array
    {
        return [
            'dashboard.view' => 'Dashboard',
            'orders.view' => 'View orders',
            'orders.manage' => 'Create/edit/delete orders',
            'riders.view' => 'View riders',
            'riders.manage' => 'Manage riders',
            'riders.settle' => 'COD collect / settlements',
            'cities.manage' => 'Manage cities',
            'reports.view' => 'Reports & export',
            'admins.manage' => 'Manage sub-admins',
        ];
    }

    /** Normalized permission keys array */
    public function permissionKeys(): array
    {
        $perms = $this->permissions;
        if (is_string($perms)) {
            $decoded = json_decode($perms, true);
            $perms = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($perms)) {
            return [];
        }
        return array_values(array_filter(array_map('strval', $perms)));
    }

    public function hasPermission(string $key): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }
        $perms = $this->permissionKeys();
        if (in_array('*', $perms, true)) {
            return true;
        }
        // manage implies view for same module
        if (in_array($key, $perms, true)) {
            return true;
        }
        // orders.manage → orders.view
        if (str_ends_with($key, '.view')) {
            $manage = str_replace('.view', '.manage', $key);
            if (in_array($manage, $perms, true)) {
                return true;
            }
        }
        // riders.settle also covered by riders.manage
        if ($key === 'riders.settle' && in_array('riders.manage', $perms, true)) {
            return true;
        }
        return false;
    }


    /**
     * Check if user is rider
     */
    public function isRider(): bool
    {
        return $this->role === 'rider';
    }

    /**
     * Rider profile (one-to-one)
     */
    public function rider()
    {
        return $this->hasOne(Rider::class);
    }

    /**
     * Orders created by this admin
     */
    public function createdOrders()
    {
        return $this->hasMany(Order::class, 'created_by');
    }
}
