<?php

namespace App\Services\Account;

use App\Models\Coupon;
use App\Models\User;

/**
 * The app's My Coupons screen (taksh-admin's Api\MyCouponController, GET /coupons/mine): the customer's personal coupons, the ones the
 * admin shows to everybody (show_in_app) and any the customer has used, each with its state for this customer - active first, then
 * upcoming, used and expired. Showing a coupon grants nothing: the discount is still decided only by CouponService when it is applied.
 */
class MyCouponService
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_UPCOMING = 'upcoming';

    public const STATUS_USED = 'used';

    public const STATUS_EXPIRED = 'expired';

    private const ORDER = [self::STATUS_ACTIVE => 0, self::STATUS_UPCOMING => 1, self::STATUS_USED => 2, self::STATUS_EXPIRED => 3];

    /** @return array{coupons: list<array>, active_count: int} */
    public function forUser(User $user): array
    {
        $userId = (int) $user->id;

        $items = Coupon::query()
            ->visibleTo($userId)
            ->withCount('usages')
            ->withCount(['usages as used_by_me' => fn ($q) => $q->where('user_id', $userId)])
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (Coupon $c) => self::item($c))
            ->reject(fn ($i) => $i === null)
            ->sort(function ($a, $b) {
                $byStatus = self::ORDER[$a['status']] <=> self::ORDER[$b['status']];
                if ($byStatus !== 0) {
                    return $byStatus;
                }
                if (in_array($a['status'], [self::STATUS_ACTIVE, self::STATUS_UPCOMING], true)) {
                    $ka = $a['status'] === self::STATUS_UPCOMING ? $a['start_at'] : $a['end_at'];
                    $kb = $b['status'] === self::STATUS_UPCOMING ? $b['start_at'] : $b['end_at'];

                    return [$ka === null, $ka] <=> [$kb === null, $kb];
                }

                return $b['id'] <=> $a['id'];
            })
            ->values();

        return ['coupons' => $items->all(), 'active_count' => $items->where('status', self::STATUS_ACTIVE)->count()];
    }

    /** One coupon with its state for this customer; null = do not list (switched off and never used by them). */
    public static function item(Coupon $c): ?array
    {
        $now = now();
        $usedByMe = (int) ($c->used_by_me ?? 0);
        $perUser = $c->usage_limit_per_user;
        $usesLeft = $perUser === null ? null : max(0, $perUser - $usedByMe);
        $exhausted = $c->usage_limit !== null && (int) $c->usages_count >= $c->usage_limit;

        if (! $c->is_active && $usedByMe === 0) {
            return null;
        }

        $status = match (true) {
            $perUser !== null && $usesLeft === 0 => self::STATUS_USED,
            ! $c->is_active,
            $c->end_at !== null && $c->end_at->lt($now),
            $exhausted => self::STATUS_EXPIRED,
            $c->start_at !== null && $c->start_at->gt($now) => self::STATUS_UPCOMING,
            default => self::STATUS_ACTIVE,
        };

        $isPercent = $c->discount_type === 'percentage';
        $value = (float) $c->discount_value;
        $valueText = rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');

        return [
            'id' => $c->id,
            'code' => $c->code,
            'description' => $c->description,
            'discount_type' => $c->discount_type,
            'discount_value' => $value,
            'discount_label' => $isPercent ? $valueText.'% OFF' : '₹'.$valueText.' OFF',
            'max_discount_amount' => $c->max_discount_amount !== null ? (float) $c->max_discount_amount : null,
            'min_cart_value' => (float) $c->min_cart_value,
            'start_at' => $c->start_at?->toIso8601String(),
            'end_at' => $c->end_at?->toIso8601String(),
            'status' => $status,
            'is_personal' => $c->user_id !== null,
            'times_used' => $usedByMe,
            'uses_left' => $usesLeft,
        ];
    }
}
