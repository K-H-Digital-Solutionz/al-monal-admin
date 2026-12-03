<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RiderActivityLog extends Model
{
    protected $fillable = [
        'rider_id', 'user_id', 'order_id', 'action', 'title', 'details', 'logged_at',
    ];

    protected $casts = [
        'logged_at' => 'datetime',
    ];

    public function rider()
    {
        return $this->belongsTo(Rider::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public static function record(?int $riderId, string $action, ?string $title = null, ?string $details = null, ?int $orderId = null, ?int $userId = null): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('rider_activity_logs')) {
            return;
        }
        static::create([
            'rider_id' => $riderId,
            'user_id' => $userId,
            'order_id' => $orderId,
            'action' => $action,
            'title' => $title,
            'details' => $details,
            'logged_at' => now(),
        ]);
    }
}
