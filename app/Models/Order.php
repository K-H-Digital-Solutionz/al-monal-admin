<?php

namespace App\Models;

use App\Support\CityDetector;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'dedupe_key',
        'customer_name',
        'customer_phone',
        'customer_notes',
        'cancel_reason',
        'payment_type',
        'currency',
        'subtotal',
        'shipping',
        'total',
        'items_quantity',
        'prepaid_amount',
        'cod_collected',
        'cod_collected_at',
        'cod_collected_by',
        'payment_marked_online_at',
        'online_payment_removed_at',
        'payment_slip_path',
        'cod_settled_by',
        'cod_settled_at',
        'cod_settled',
        'pickup_address',
        'pickup_lat',
        'pickup_lng',
        'destination_address',
        'destination_lat',
        'destination_lng',
        'city_id',
        'status',
        'assigned_rider_id',
        'created_by',
        'assigned_at',
        'picked_up_at',
        'delivered_at',
        'completed_at',
    ];

    protected $casts = [
        'pickup_lat'       => 'decimal:7',
        'pickup_lng'       => 'decimal:7',
        'destination_lat'  => 'decimal:7',
        'destination_lng'  => 'decimal:7',
        'subtotal'         => 'decimal:2',
        'shipping'         => 'decimal:2',
        'total'            => 'decimal:2',
        'cod_collected'    => 'boolean',
        'cod_collected_at' => 'datetime',
        'cod_settled'      => 'boolean',
        'cod_settled_at'   => 'datetime',
        'payment_marked_online_at' => 'datetime',
        'online_payment_removed_at' => 'datetime',
        'assigned_at'      => 'datetime',
        'picked_up_at'     => 'datetime',
        'delivered_at'     => 'datetime',
        'completed_at'     => 'datetime',
    ];

    public const STATUS_ORDER_CREATED   = 'ORDER_CREATED';
    public const STATUS_RIDER_ASSIGNED  = 'RIDER_ASSIGNED';
    public const STATUS_PICKUP          = 'PICKUP';
    public const STATUS_IN_TRANSIT      = 'IN_TRANSIT';
    public const STATUS_DELIVERY        = 'DELIVERY';
    public const STATUS_COMPLETED       = 'COMPLETED';
    public const STATUS_CANCELLED       = 'CANCELLED';

    public const PAYMENT_COD   = 'cod';
    public const PAYMENT_CLEAR = 'clear';

    public const CANCEL_REASONS = [
        'changed_mind' => 'Customer changed their mind',
        'did_not_order' => 'Customer did not place the order',
        'no_money' => 'Customer does not have the money',
        'visit_shop' => 'Customer wants to visit the shop',
        'changed_location' => 'Customer changed the location',
        'already_purchased' => 'Customer already purchased the item',
    ];

    public static function statuses(): array
    {
        return [
            self::STATUS_ORDER_CREATED,
            self::STATUS_RIDER_ASSIGNED,
            self::STATUS_PICKUP,
            self::STATUS_IN_TRANSIT,
            self::STATUS_DELIVERY,
            self::STATUS_COMPLETED,
            self::STATUS_CANCELLED,
        ];
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function rider()
    {
        return $this->belongsTo(Rider::class, 'assigned_rider_id')->withTrashed();
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusHistories()
    {
        return $this->hasMany(OrderStatusHistory::class)->latest();
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isCod(): bool
    {
        return $this->payment_type === self::PAYMENT_COD;
    }

    public function isPaidClear(): bool
    {
        return $this->payment_type === self::PAYMENT_CLEAR;
    }


    /** Live item qty (relation) or snapshot column */
    public function itemsQuantity(): int
    {
        if ($this->relationLoaded('items')) {
            return (int) $this->items->sum('quantity');
        }
        if (array_key_exists('items_quantity', $this->attributes) && $this->attributes['items_quantity'] !== null) {
            return (int) $this->attributes['items_quantity'];
        }
        return (int) $this->items()->sum('quantity');
    }

    public function scopeActive($query)
    {
        // Open / in-progress only — not completed and not cancelled
        return $query->whereNotIn('status', [
            self::STATUS_COMPLETED,
            self::STATUS_CANCELLED,
        ]);
    }

    public function scopeStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function getDestinationCityAttribute(): string
    {
        if ($this->relationLoaded('city') && $this->city) {
            return $this->city->name;
        }
        if ($this->city_id) {
            $c = $this->city()->first();
            if ($c) {
                return $c->name;
            }
        }
        return CityDetector::detect($this->destination_address);
    }
    public function hasRecordedOnlinePayment(): bool
    {
        return $this->payment_type === self::PAYMENT_CLEAR
            || ((float) $this->prepaid_amount > 0 && ($this->payment_marked_online_at || $this->payment_slip_path));
    }

    public function canResetOnlinePaymentToCash(): bool
    {
        return !in_array($this->status, [self::STATUS_DELIVERY, self::STATUS_COMPLETED], true)
            && ($this->payment_type !== self::PAYMENT_COD || !$this->cod_collected);
    }

    public function deletionRequiresPassword(): bool
    {
        return $this->hasRecordedOnlinePayment() || $this->cod_collected;
    }

    /** Cash COD still due from customer (total minus already prepaid/online portion) */
    public function codDueAmount(): float
    {
        if (($this->payment_type ?? '') !== self::PAYMENT_COD) {
            return 0.0;
        }
        $due = (float) $this->total - (float) ($this->prepaid_amount ?? 0);
        return round(max(0, $due), 2);
    }

}
