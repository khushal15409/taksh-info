<?php

namespace App\Services\Orders;

use App\Helpers\AppCharges;
use App\Models\Cart;
use App\Models\Coupon;
use App\Services\CouponService;
use App\Services\OfferService;
use App\Services\PricingService;
use Illuminate\Support\Collection;

/** The extra charges and money summary of an order, always worked out on the server (never taken from the request). */
class OrderChargeCalculator
{
    public function __construct(
        private readonly CouponService $coupons,
        private readonly PricingService $pricing,
        private readonly OfferService $offers,
    ) {}

    /**
     * Platform / quick-delivery fee (once per basket) and the coupon discount, mirroring the cart bill. A coupon charge is
     * added only when the cart's coupon re-validates against the items total; an invalid one is simply dropped here.
     *
     * @param  bool  $withFees  the fees go on the first order of a basket only
     * @param  array|null|false  $couponShare  null: judge the coupon on $itemsTotal; array: this order's share of the basket coupon; false: no coupon
     * @param  list<array<string, mixed>>  $extraLines  the admin's labelled charges for this order's items (ExtraCharge::linesFor), always billed
     * @return array{0: list<array<string, mixed>>, 1: ?array{coupon: Coupon, discount_amount: float}}
     */
    public function charges(Cart $cart, bool $couponApplies, float $itemsTotal, ?int $userId, bool $isQuick, bool $withCoupon, bool $withFees, array|null|false $couponShare = null, array $extraLines = []): array
    {
        $fees = $withFees ? AppCharges::forOrder($isQuick) : ['platform_fee' => 0, 'quick_delivery_fee' => 0];
        $charges = [];

        if ($fees['platform_fee'] > 0) {
            $charges[] = ['type' => 'platform', 'label' => 'Platform Fees', 'amount' => $fees['platform_fee'], 'is_discount' => false];
        }
        if ($fees['quick_delivery_fee'] > 0) {
            $charges[] = ['type' => 'quick_delivery', 'label' => 'Quick Delivery Fee', 'amount' => $fees['quick_delivery_fee'], 'is_discount' => false];
        }

        $applied = null;

        if ($couponShare !== null) {
            if ($couponShare !== false && $couponShare['discount_amount'] > 0) {
                $charges[] = ['type' => 'coupon', 'label' => 'Coupon ('.$couponShare['coupon']->code.')', 'amount' => -$couponShare['discount_amount'], 'is_discount' => true];
                $applied = $couponShare;
            }
        } elseif ($withCoupon && $couponApplies) {
            $result = $this->coupons->resolve($cart->coupon_code, $userId, $itemsTotal);

            if ($result['valid']) {
                $charges[] = ['type' => 'coupon', 'label' => 'Coupon ('.$result['coupon']->code.')', 'amount' => -$result['discount_amount'], 'is_discount' => true];
                $applied = ['coupon' => $result['coupon'], 'discount_amount' => $result['discount_amount']];
            }
        }

        foreach ($extraLines as $line) {
            $charges[] = $line;
        }

        return [$charges, $applied];
    }

    /**
     * The basket's coupon discount, judged once on the whole basket (as the cart shows it) and split between the vendor
     * orders in proportion to their items. Null when the coupon no longer applies.
     * Keys: vendor id => ['coupon', 'discount_amount'], plus '_total'.
     *
     * @param  Collection<int, Collection>  $byVendor  cart lines grouped by vendor id
     */
    public function basketCouponShares(Cart $cart, Collection $byVendor, int $userId): ?array
    {
        $subtotals = $this->vendorSubtotals($byVendor);
        $basketTotal = round($subtotals->sum(), 2);

        $result = $this->coupons->resolve($cart->coupon_code, $userId, $basketTotal);
        if (! $result['valid'] || $basketTotal <= 0) {
            return null;
        }

        $total = round((float) $result['discount_amount'], 2);

        return ['_total' => $total] + array_map(
            fn ($share) => ['coupon' => $result['coupon'], 'discount_amount' => $share],
            $this->splitByItems($total, $subtotals),
        );
    }

    /**
     * The basket's offers, judged once on the whole basket as the cart shows them: the discount is split between the vendor orders
     * like the coupon, free delivery is worked out on each order's own fees (offerLines).
     *
     * @param  Collection<int, Collection>  $byVendor  cart lines grouped by vendor id
     * @param  array|null  $couponShares  basketCouponShares() of a basket with several shops, null for one shop
     * @return array{discount: ?array, shares: array<int, float>, free_delivery: ?\App\Models\Offer}
     */
    public function offerPlan(Cart $cart, Collection $byVendor, int $userId, bool $couponApplies, ?array $couponShares): array
    {
        if (! $this->offers->tablesReady()) {
            return ['discount' => null, 'shares' => [], 'free_delivery' => null];
        }

        $subtotals = $this->vendorSubtotals($byVendor);
        $basketTotal = round($subtotals->sum(), 2);

        // what the coupon takes, so an offer never takes more than what is left
        $couponDiscount = $couponShares !== null ? (float) ($couponShares['_total'] ?? 0) : 0.0;
        if ($couponShares === null && $couponApplies) {
            $couponDiscount = (float) $this->coupons->resolve($cart->coupon_code, $userId, $basketTotal)['discount_amount'];
        }

        $benefits = $this->offers->benefits($userId, $basketTotal, $couponDiscount);

        return $benefits + ['shares' => $benefits['discount'] ? $this->splitByItems($benefits['discount']['amount'], $subtotals) : []];
    }

    /** One vendor order's offer lines, by offer id. $charges: everything else billed on that order, delivery included. */
    public function offerLines(array $plan, int $vendorId, array $charges): array
    {
        $lines = [];
        if (($plan['shares'][$vendorId] ?? 0) > 0) {
            $offer = $plan['discount']['offer'];
            $lines[$offer->id] = OfferService::discountLine($offer, $plan['shares'][$vendorId]);
        }
        if ($plan['free_delivery'] && $line = OfferService::freeDeliveryLine($plan['free_delivery'], $charges)) {
            $lines[$plan['free_delivery']->id] = $line;
        }

        return $lines;
    }

    /** What the items of each shop cost: vendor id => rupees. */
    private function vendorSubtotals(Collection $byVendor): Collection
    {
        return $byVendor->map(fn ($items) => round($items->sum(function ($item) {
            $variant = $item->productVariant;

            return round($this->pricing->calculateCheckoutPrice($variant->product, $variant)['final_sell_price'] * $item->qty, 2);
        }), 2));
    }

    /** A basket discount shared between the shops in proportion to their items; the last one takes the rounding. @return array<int, float> */
    private function splitByItems(float $total, Collection $subtotals): array
    {
        $basketTotal = $subtotals->sum();
        $lastVendor = $subtotals->keys()->last();
        $given = 0.0;
        $shares = [];

        foreach ($subtotals as $vendorId => $subtotal) {
            $shares[$vendorId] = $vendorId === $lastVendor ? round($total - $given, 2) : round($total * $subtotal / $basketTotal, 2);
            $given = round($given + $shares[$vendorId], 2);
        }

        return $shares;
    }

    /**
     * The money summary saved on the order row, so a refund or a payout never has to add the bill up again.
     *
     * @return array<string, float>
     */
    public function totals(array $orderItems, array $charges, float $grandTotal): array
    {
        $chargeOf = function (string $type) use ($charges) {
            foreach ($charges as $charge) {
                if ($charge['type'] === $type) {
                    return (float) $charge['amount'];
                }
            }

            return 0.0;
        };

        $items = 0.0;
        $taksh = 0.0;
        foreach ($orderItems as $item) {
            $qty = (int) $item['qty'];
            $taksh += (float) ($item['taksh_charge'] ?? 0) * $qty;
            $items += ((float) $item['price'] - (float) ($item['taksh_charge'] ?? 0)) * $qty;
        }

        return [
            'items_total' => round($items, 2),
            'taksh_charge_total' => round($taksh, 2),
            'platform_fee' => $chargeOf('platform'),
            'quick_delivery_fee' => $chargeOf('quick_delivery'),
            'discount_total' => round(abs($chargeOf('coupon')) + abs($chargeOf(OfferService::LINE_DISCOUNT)) + abs($chargeOf(OfferService::LINE_FREE_DELIVERY)), 2),
            'grand_total' => round($grandTotal, 2),
        ];
    }
}
