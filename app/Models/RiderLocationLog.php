<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RiderLocationLog extends Model
{
    protected $fillable = ['rider_id', 'lat', 'lng', 'source', 'logged_at'];

    protected $casts = [
        'lat' => 'float',
        'lng' => 'float',
        'logged_at' => 'datetime',
    ];

    public function rider()
    {
        return $this->belongsTo(Rider::class);
    }
}
