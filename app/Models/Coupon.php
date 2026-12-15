<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A code-gated cart discount (never applies unless the customer supplies its exact code). */
class Coupon extends Model
{
    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'max_discount_amount' => 'decimal:2',
            'min_cart_value' => 'decimal:2',
            'usage_limit' => 'integer',
            'usage_limit_per_user' => 'integer',
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /** Percentage discounts are capped at max_discount_amount (when set); no discount is ever more than the subtotal. */
    public function calculateDiscount(float $cartTotal): float
    {
        $discount = $this->discount_type === 'percentage'
            ? $cartTotal * ((float) $this->discount_value / 100)
            : (float) $this->discount_value;

        if ($this->max_discount_amount !== null) {
            $discount = min($discount, (float) $this->max_discount_amount);
        }

        return round(min($discount, $cartTotal), 2);
    }

    /** A personal coupon (made for one customer, e.g. a referral reward) is usable only by that customer. */
    public function isUsableBy(?int $userId): bool
    {
        return $this->user_id === null || ($userId !== null && (int) $this->user_id === $userId);
    }

    public function usages(): HasMany
    {
        return $this->hasMany(CouponUsage::class);
    }

    /** The customer's personal coupons, the ones shown to everybody (show_in_app) and any the customer has used (taksh-admin's scope). */
    public function scopeVisibleTo($query, int $userId)
    {
        return $query->where(function ($q) use ($userId) {
            $q->where('user_id', $userId)
                ->orWhere(fn ($q2) => $q2->whereNull('user_id')->where('show_in_app', true))
                ->orWhereHas('usages', fn ($u) => $u->where('user_id', $userId));
        });
    }
}
