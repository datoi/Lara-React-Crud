<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A tailor's card payment for listing fees: one month of each product in it (App\Services\ListingFees). */
class ListingPayment extends Model
{
    protected $fillable = ['tailor_id', 'number', 'reference', 'product_ids', 'amount', 'status', 'gateway_payment_id', 'paid_at'];

    protected $casts = [
        'product_ids' => 'array',
        'amount' => 'float',
        'paid_at' => 'datetime',
    ];

    public function tailor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tailor_id');
    }

    public function periods(): HasMany
    {
        return $this->hasMany(ListingPeriod::class);
    }
}
