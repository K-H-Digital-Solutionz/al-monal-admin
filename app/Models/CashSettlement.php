<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashSettlement extends Model
{
    protected $fillable = [
        'rider_id',
        'collected_by',
        'amount',
        'currency',
        'orders_count',
        'items_count',
        'cod_orders_count',
        'cod_items_count',
        'clear_orders_count',
        'clear_items_count',
        'order_ids',
        'clear_order_ids',
        'notes',
    ];

    protected $casts = [
        'amount'          => 'decimal:2',
        'order_ids'       => 'array',
        'clear_order_ids' => 'array',
    ];

    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class);
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }
}
