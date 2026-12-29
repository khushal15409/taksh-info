<?php

namespace App\Services;

use App\Helpers\DeliveryCharge;
use App\Models\Offer;
use App\Models\OfferRedemption;
use App\Models\Order;
use App\Models\User;
use App\Services\Account\ReferralService;
use App\Services\Common\DeliveryEstimate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Offers (taksh-admin > Offers): which popups a customer sees, and the benefit an offer gives on the bill. The same rules as
 * taksh-admin's OfferService - change one, change both.
 *
 * The cart bill and order placement both ask benefits(), so the amount shown is the amount charged. Taksh pays for the benefit, like
 * a coupon: the shop's items_total does not change. Without the offers tables everything here does nothing.
 */
class OfferService
{
    public const LINE_DISCOUNT = 'offer';

    public const LINE_FREE_DELIVERY = 'offer_delivery';

    private ?bool $ready = null;

    public function tablesReady(): bool
    {
        try {
            return $this->ready ??= Schema::hasTable('offers') && Schema::hasTable('offer_redemptions');
        } catch (\Throwable) {
            return $this->ready = false;
        }
    }

    /**
     * Why the benefit cannot be given (null = it can).
     *
     * @param  array  $facts  logged_in, subtotal, has_coupon, weekday (0 = Sunday), is_new_user, account_age_days, has_prior_order, uses
     */
    public static function blockedBy(Offer $offer, array $facts): ?string
    {
        if (! in_array($offer->benefit, [Offer::BENEFIT_FREE_DELIVERY, Offer::BENEFIT_DISCOUNT], true)) {
            return 'no_benefit';
        }
        if (empty($facts['logged_in'])) {
            return 'login';
        }
        $days = array_map('intval', (array) ($offer->weekdays ?? []));
        if ($days !== [] && ! in_array((int) ($facts['weekday'] ?? -1), $days, true)) {
            return 'weekday';
        }
        if ((float) ($facts['subtotal'] ?? 0) < (float) $offer->min_order) {
            return 'min_order';
        }
        if ($offer->benefit === Offer::BENEFIT_DISCOUNT && ! empty($facts['has_coupon']) && ! $offer->stack_with_coupon) {
            return 'coupon';
        }
        if ($offer->first_order_only && ! empty($facts['has_prior_order'])) {
            return 'first_order';
        }
        if ($offer->new_user_days && (empty($facts['is_new_user']) || (float) ($facts['account_age_days'] ?? INF) >= $offer->new_user_days)) {
            return 'new_user';
        }
        if ($offer->per_user_limit > 0 && (int) ($facts['uses'] ?? 0) >= $offer->per_user_limit) {
            return 'limit';
        }

        return null;
    }

    /**
     * The offers that give something on this bill: the best discount (never more than what is left after the coupon) and the first
     * free delivery offer.
     *
     * @return array{discount: ?array{offer: Offer, amount: float}, free_delivery: ?Offer}
     */
    public function benefits(?int $userId, float $subtotal, float $couponDiscount = 0.0): array
    {
        $none = ['discount' => null, 'free_delivery' => null];
        if (! $userId || $subtotal <= 0 || ! $this->tablesReady()) {
            return $none;
        }

        try {
            $offers = Offer::live()->whereIn('benefit', [Offer::BENEFIT_FREE_DELIVERY, Offer::BENEFIT_DISCOUNT])->get();
            $user = $offers->isEmpty() ? null : User::find($userId);
            if (! $user) {
                return $none;
            }

            $facts = ['subtotal' => $subtotal, 'has_coupon' => $couponDiscount > 0] + $this->facts($user);
            $uses = $this->usesByOffer($user, $offers->pluck('id')->all());
            $room = max(0.0, round($subtotal - $couponDiscount, 2));
            $found = $none;

            foreach ($offers as $offer) {
                if (self::blockedBy($offer, $facts + ['uses' => $uses[$offer->id] ?? 0]) !== null) {
                    continue;
                }
                if ($offer->benefit === Offer::BENEFIT_FREE_DELIVERY) {
                    $found['free_delivery'] ??= $offer;

                    continue;
                }
                $amount = round(min($offer->discountFor($subtotal), $room), 2);
                if ($amount > ($found['discount']['amount'] ?? 0)) {
                    $found['discount'] = ['offer' => $offer, 'amount' => $amount];
                }
            }

            return $found;
        } catch (\Throwable $e) {
            report($e);

            return $none;
        }
    }

    /**
     * Puts the offer lines on a cart bill, after any delivery charge. Lines already there are worked out again, so a bill can be
     * passed through once more when its address changes.
     */
    public function onBill(array $bill, ?int $userId): array
    {
        [$old, $charges] = collect($bill['charges'])->partition(fn ($c) => in_array($c['type'], [self::LINE_DISCOUNT, self::LINE_FREE_DELIVERY], true));
        $charges = $charges->values()->all();

        $coupon = $bill['coupon'] ?? null;
        $benefits = $this->benefits($userId, (float) $bill['total'], ($coupon['valid'] ?? false) ? (float) ($coupon['discount_amount'] ?? 0) : 0.0);

        $applied = [];
        $give = function (Offer $offer, array $line, int $order) use (&$applied, &$charges) {
            $charges[] = $line + ['sort_order' => $order];
            $applied[] = ['id' => $offer->id, 'title' => $offer->title, 'amount' => -$line['amount']];
        };
        if ($benefits['discount']) {
            $give($benefits['discount']['offer'], self::discountLine($benefits['discount']['offer'], $benefits['discount']['amount']), 6);
        }
        if ($benefits['free_delivery'] && $line = self::freeDeliveryLine($benefits['free_delivery'], $charges)) {
            $give($benefits['free_delivery'], $line, 9);
        }

        $saved = round(array_sum(array_column($applied, 'amount')), 2);

        return array_replace($bill, [
            'charges' => $charges,
            'offer' => $applied ? ['applied' => $applied, 'saved' => $saved] : null,
            'total_with_delivery' => round($bill['total_with_delivery'] - $old->sum('amount') - $saved, 2),
        ]);
    }

    /** The bill line for a discount offer (negative, like a coupon). */
    public static function discountLine(Offer $offer, float $amount): array
    {
        return ['type' => self::LINE_DISCOUNT, 'label' => 'Offer ('.$offer->title.')', 'amount' => -round($amount, 2), 'is_discount' => true];
    }

    /** The line that cancels the delivery fees on these charges; null when delivery was free already. */
    public static function freeDeliveryLine(Offer $offer, array $charges): ?array
    {
        $fees = round(collect($charges)
            ->filter(fn ($c) => in_array($c['type'], [DeliveryCharge::TYPE, 'quick_delivery'], true) && empty($c['is_discount']))
            ->sum(fn ($c) => max(0.0, (float) $c['amount'])), 2);

        return $fees > 0
            ? ['type' => self::LINE_FREE_DELIVERY, 'label' => 'Free delivery ('.$offer->title.')', 'amount' => -$fees, 'is_discount' => true]
            : null;
    }

    /** What the customer was given, kept for the limits and for "first order" (survives account deletion). */
    public function record(int $offerId, User $user, int $orderId, float $amount): void
    {
        if (! $this->tablesReady() || $amount <= 0) {
            return;
        }
        OfferRedemption::firstOrCreate(
            ['offer_id' => $offerId, 'order_id' => $orderId],
            ['user_id' => $user->id, 'mobile_hash' => ReferralService::mobileHash($user->mobile), 'amount' => round($amount, 2)]
        );
    }

    /** A cancelled order gives its offer uses back. */
    public function releaseForOrder(int $orderId): void
    {
        if (! $this->tablesReady()) {
            return;
        }
        try {
            OfferRedemption::where('order_id', $orderId)->delete();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * The popups to show now, best first. A signed-in customer does not get an offer they can never use (not new any more, not a
     * first order, limit used up); the other rules are left to the cart.
     *
     * @return list<array<string, mixed>>
     */
    public function popupsFor(?User $user): array
    {
        if (! $this->tablesReady()) {
            return [];
        }

        $offers = Offer::live()->where('show_popup', true)->limit(10)->get();

        if ($user && $offers->contains(fn (Offer $o) => $o->benefit !== Offer::BENEFIT_NONE)) {
            $facts = ['subtotal' => PHP_FLOAT_MAX, 'has_coupon' => false] + $this->facts($user);
            $uses = $this->usesByOffer($user, $offers->pluck('id')->all());
            $offers = $offers->reject(fn (Offer $o) => in_array(
                self::blockedBy($o, $facts + ['uses' => $uses[$o->id] ?? 0]),
                ['first_order', 'new_user', 'limit'],
                true
            ));
        }

        return $offers->values()->map(fn (Offer $o) => self::popup($o))->all();
    }

    private static function popup(Offer $o): array
    {
        $theme = array_key_exists($o->theme, Offer::THEMES) ? $o->theme : Offer::DEFAULT_THEME;

        return [
            'id' => $o->id,
            'theme' => $theme,
            ...Offer::THEMES[$theme],
            'title' => $o->title,
            'badge_text' => $o->badge_text,
            'headline' => $o->headline,
            'highlight' => $o->highlight,
            'subtitle' => $o->subtitle,
            'note' => $o->note,
            'cta_label' => $o->cta_label,
            'cta_action' => $o->cta_action ?: 'shop',
            'coupon_code' => $o->coupon_code,
            'frequency' => in_array($o->popup_frequency, Offer::FREQUENCIES, true) ? $o->popup_frequency : 'daily',
            // changes when the admin edits the offer, so a "show once" popup shows again
            'version' => $o->id.'-'.($o->updated_at?->timestamp ?? 0),
        ];
    }

    /** What the rules need to know about the customer (nothing here depends on the bill). */
    private function facts(User $user): array
    {
        $created = $user->created_at;
        $mobileHash = ReferralService::mobileHash($user->mobile);

        // the same mobile number used an offer on an older (deleted) account
        $seenBefore = $mobileHash !== null && OfferRedemption::where('mobile_hash', $mobileHash)->where('user_id', '!=', $user->id)->exists();

        return [
            'logged_in' => true,
            'weekday' => now(DeliveryEstimate::TIMEZONE)->dayOfWeek,
            'is_new_user' => ! $seenBefore && ! $this->sharesPhoneWithOlderAccount($user),
            'account_age_days' => $created ? abs(now()->getTimestamp() - $created->getTimestamp()) / 86400 : INF,
            'has_prior_order' => $seenBefore || Order::where('user_id', $user->id)->where('order_status', '!=', 'cancelled')->exists(),
        ];
    }

    /** The app remembers the phones a customer logs in on; one an older account used first is not a new customer's. */
    private function sharesPhoneWithOlderAccount(User $user): bool
    {
        try {
            if (! Schema::hasTable('referral_devices')) {
                return false;
            }
            $phones = DB::table('referral_devices')->where('user_id', $user->id)->pluck('device_hash');

            return $phones->isNotEmpty() && DB::table('referral_devices')->whereIn('device_hash', $phones)
                ->where('user_id', '!=', $user->id)
                ->when($user->created_at, fn ($q, $created) => $q->where('first_seen_at', '<', $created))
                ->exists();
        } catch (\Throwable) {
            return false;   // no phone data: judge by the account alone
        }
    }

    /** @return array<int, int> offer id => times this customer (or this mobile number) used it */
    private function usesByOffer(User $user, array $offerIds): array
    {
        $mobileHash = ReferralService::mobileHash($user->mobile);

        return OfferRedemption::whereIn('offer_id', $offerIds)
            ->where(fn ($q) => $q->where('user_id', $user->id)->when($mobileHash, fn ($w) => $w->orWhere('mobile_hash', $mobileHash)))
            ->selectRaw('offer_id, COUNT(*) as n')->groupBy('offer_id')
            ->pluck('n', 'offer_id')->map(fn ($n) => (int) $n)->all();
    }
}
