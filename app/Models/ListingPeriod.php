<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A month a product was paid for, by one listing payment. */
class ListingPeriod extends Model
{
    protected $fillable = ['listing_payment_id', 'product_id', 'tailor_id', 'starts_at', 'ends_at', 'amount'];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'amount' => 'float',
    ];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(ListingPayment::class, 'listing_payment_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
