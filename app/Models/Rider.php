<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Rider extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'vehicle_type',
        'vehicle_number',
        'status',
        'status_changed_at',
        'duty_started_at',
        'last_active_at',
        'last_lat',
        'last_lng',
        'location_updated_at',
    ];

    protected $casts = [
        'last_lat' => 'decimal:7',
        'last_lng' => 'decimal:7',
        'status_changed_at' => 'datetime',
        'duty_started_at' => 'datetime',
        'last_active_at' => 'datetime',
        'location_updated_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function cashSettlements()
    {
        return $this->hasMany(CashSettlement::class);
    }

    public function cities()
    {
        return $this->belongsToMany(City::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class, 'assigned_rider_id');
    }

    public function statusLogs()
    {
        return $this->hasMany(RiderStatusLog::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function changeDutyStatus(string $status, ?int $actorId = null): void
    {
        DB::transaction(function () use ($status, $actorId) {
            $rider = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if ($rider->status === $status && $rider->status_changed_at
                && ($status !== 'active' || $rider->duty_started_at)) {
                return;
            }

            $changedAt = now();
            $rider->update([
                'status' => $status,
                'status_changed_at' => $changedAt,
                'last_active_at' => $changedAt,
                'duty_started_at' => $status === 'active' ? $changedAt : $rider->duty_started_at,
            ]);
            $rider->statusLogs()->create(['status' => $status, 'changed_at' => $changedAt]);
            RiderActivityLog::record(
                $rider->id,
                'status_' . $status,
                $status === 'active' ? 'Rider went on duty' : 'Rider went off duty',
                $changedAt->toDateTimeString(),
                null,
                $actorId
            );
        });
        $this->refresh();
    }

    public function servesCity(?int $cityId): bool
    {
        return $this->cities()->whereKey($cityId)->exists();
    }

    public function scopeServingCity($query, ?int $cityId)
    {
        return $query->whereHas('cities', fn ($cities) => $cities->whereKey($cityId));
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}
