<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RiderStatusLog extends Model
{
    protected $fillable = [
        'rider_id',
        'status',
        'changed_at',
    ];

    protected $casts = [
        'changed_at' => 'datetime',
    ];

    public function rider()
    {
        return $this->belongsTo(Rider::class);
    }
}
