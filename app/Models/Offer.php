<?php

namespace App\Models;

use App\Services\Common\DeliveryEstimate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * An offer / announcement made in taksh-admin (Offers): a themed popup, optionally with a real benefit at checkout (OfferService).
 * This site only reads offers.
 */
class Offer extends Model
{
    public const BENEFIT_NONE = 'none';

    public const BENEFIT_FREE_DELIVERY = 'free_delivery';

    public const BENEFIT_DISCOUNT = 'discount';

    public const FREQUENCIES = ['once', 'daily', 'always'];

    public const DEFAULT_THEME = 'first_month_free_delivery';

    /** The popup designs: gradient colours and a lucide icon (the colours are taksh-admin's Offer::THEMES). */
    public const THEMES = [
        'first_month_free_delivery' => ['colors' => ['#FF7A18', '#E53935'], 'icon' => 'bike'],
        'first_order_discount' => ['colors' => ['#F9B233', '#C77800'], 'icon' => 'gift'],
        'weekend_special' => ['colors' => ['#8E2DE2', '#4A00E0'], 'icon' => 'calendar-heart'],
        'free_delivery_above' => ['colors' => ['#1FA971', '#0B7A4B'], 'icon' => 'truck'],
        'refer_friend' => ['colors' => ['#6A11CB', '#2575FC'], 'icon' => 'user-plus'],
    ];

    protected $casts = [
        'discount_value' => 'float',
        'max_discount' => 'float',
        'min_order' => 'float',
        'first_order_only' => 'boolean',
        'new_user_days' => 'integer',
        'weekdays' => 'array',
        'per_user_limit' => 'integer',
        'stack_with_coupon' => 'boolean',
        'is_active' => 'boolean',
        'show_popup' => 'boolean',
        'priority' => 'integer',
        'start_at' => 'datetime',
        'end_at' => 'datetime',
    ];

    /** Switched on and inside its time range right now, best first. The admin's times are plain Indian time, whatever this site runs on. */
    public function scopeLive(Builder $query): Builder
    {
        $now = now(DeliveryEstimate::TIMEZONE)->toDateTimeString();

        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('start_at')->orWhere('start_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('end_at')->orWhere('end_at', '>=', $now))
            ->orderByDesc('priority')->orderByDesc('id');
    }

    /** The discount for an order subtotal (0 when this is not a discount offer). */
    public function discountFor(float $subtotal): float
    {
        if ($this->benefit !== self::BENEFIT_DISCOUNT || $subtotal <= 0 || $this->discount_value <= 0) {
            return 0.0;
        }
        $amount = $this->discount_type === 'percent'
            ? $subtotal * min(100.0, $this->discount_value) / 100
            : $this->discount_value;
        if ($this->max_discount !== null && $this->max_discount > 0) {
            $amount = min($amount, $this->max_discount);
        }

        return round(max(0.0, min($amount, $subtotal)), 2);
    }
}
