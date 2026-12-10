<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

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
        return $this->role === 'admin';
    }

    public function isSuperAdmin(): bool
    {
        return $this->isAdmin() && $this->is_super_admin;
    }

    public static function permissionList(): array
    {
        $permissions = [];
        foreach (config('admin_access.sections') as $key => $section) {
            $permissions[$key] = $section['label'];
            $permissions += $section['actions'] ?? [];
        }

        return $permissions;
    }

    /** Normalized permission keys array */
    public function permissionKeys(): array
    {
        $perms = $this->permissions;
        if (is_string($perms)) {
            $decoded = json_decode($perms, true);
            $perms = is_array($decoded) ? $decoded : [];
        }
        $keys = is_array($perms) ? array_filter($perms, 'is_string') : [];
        foreach (config('admin_access.legacy') as $legacy => $grants) {
            if (in_array($legacy, $keys, true)) {
                $keys = array_merge($keys, $grants);
            }
        }

        return array_values(array_intersect(array_keys(self::permissionList()), $keys));
    }

    public function hasPermission(string $key): bool
    {
        if (!$this->isAdmin()) {
            return false;
        }

        if ($key === 'admins.manage') {
            return $this->isSuperAdmin();
        }

        $grants = $this->isSuperAdmin() ? array_keys(self::permissionList()) : $this->permissionKeys();
        if (!in_array($key, $grants, true)) {
            return false;
        }

        foreach (config('admin_access.sections') as $page => $section) {
            if (isset($section['actions'][$key])) {
                return in_array($page, $grants, true);
            }
        }

        return true;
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
