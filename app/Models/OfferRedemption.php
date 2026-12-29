<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One use of an offer's benefit by an order, removed again when that order is cancelled (shared `offer_redemptions`). */
class OfferRedemption extends Model
{
    protected $fillable = ['offer_id', 'user_id', 'mobile_hash', 'order_id', 'amount'];

    protected $casts = ['amount' => 'float'];
}
