<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryLog extends Model
{
    protected $fillable = [
        'product_id',
        'user_id',
        'order_id',
        'change',
        'quantity_before',
        'quantity_after',
        'reason',
        'low_stock_crossed',
        'low_stock_notified_at',
    ];

    protected function casts(): array
    {
        return [
            'low_stock_crossed' => 'boolean',
            'low_stock_notified_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
