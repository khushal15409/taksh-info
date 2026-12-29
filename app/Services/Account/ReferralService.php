<?php

namespace App\Services\Account;

use App\Models\BusinessSetting;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The app's Refer & Earn screen (taksh-admin's Api\ReferralController@show, GET /referral): my code, the share text, what I and my
 * friend get, my referrals. The code is made the first time it is asked for, exactly as taksh-admin makes it ("TK" + 6 characters).
 * Entering a friend's code is ReferralCodeService; rewards are paid by taksh-admin.
 */
class ReferralService
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_REWARDED = 'rewarded';

    public const STATUS_REVIEW = 'review';

    public const KIND_POINTS = 'points';

    public const KIND_COUPON = 'coupon';

    public const TYPE_REFERRER = 'referrer';

    public const WALLET_SOURCE = 'referral_bonus';

    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const DEFAULT_PLAY_STORE_URL = 'https://play.google.com/store/apps/details?id=in.takshallinone.app';

    /** taksh-admin's App\Helpers\ReferralSettings::DEFAULTS (only what this site reads). */
    public const DEFAULTS = [
        'referral_enabled' => '0',
        'referral_referrer_bonus' => '50',
        'referral_referred_bonus' => '50',
        'referral_share_message' => 'Shop on Taksh All In One! Use my referral code {code} when you sign up. {bonus} {link}',
        'referral_reward_kind' => 'coupon',
        'referral_referred_reward_kind' => 'none',
        'referral_coupon_type' => 'flat',
        'referral_coupon_value' => '50',
        'referral_referred_coupon_value' => '50',
        'referral_withdrawable' => '0',
        'referral_lock_days' => '30',
        'referral_max_per_referrer' => '0',
        'referral_max_per_ip_day' => '5',
        'referral_max_per_referrer_day' => '10',
        'referral_apply_window_hours' => '48',
    ];

    public static function settings(): array
    {
        try {
            $saved = BusinessSetting::query()->whereIn('key', array_keys(self::DEFAULTS))->pluck('value', 'key')->all();
        } catch (\Throwable) {
            return self::DEFAULTS;
        }

        return array_merge(self::DEFAULTS, array_filter($saved, fn ($v) => $v !== null));
    }

    /**
     * Referral points that may not be withdrawn yet: all of them while the admin keeps referral points non-withdrawable, otherwise those
     * younger than the lock days (taksh-admin's ReferralService::lockedPoints). 0 when that cannot be read, so the wallet keeps working.
     */
    public function lockedPoints(int $userId): float
    {
        try {
            $s = self::settings();
            $credits = WalletTransaction::where('user_id', $userId)->where('source', self::WALLET_SOURCE)->where('type', 'credit')->where('status', 'completed');
            if ($s['referral_withdrawable'] === '1') {
                $days = max(0, (int) $s['referral_lock_days']);
                if ($days === 0) {
                    return 0.0;
                }
                $credits->where('created_at', '>', now()->subDays($days));
            }

            return round((float) $credits->sum('amount'), 2);
        } catch (\Throwable) {
            return 0.0;
        }
    }

    public static function tablesReady(): bool
    {
        try {
            return Schema::hasTable('referral_codes') && Schema::hasTable('referrals') && Schema::hasTable('referral_rewards');
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array<string, mixed> the screen's data; ['enabled' => false] while Refer & Earn is switched off */
    public function show(User $user): array
    {
        $s = self::settings();
        if ($s['referral_enabled'] !== '1' || ! self::tablesReady()) {
            return ['enabled' => false];
        }

        $code = $this->codeFor($user);
        $storeUrl = (string) (config('taksh.play_store_url') ?: self::DEFAULT_PLAY_STORE_URL);
        $friendReward = self::rewardText($s['referral_referred_reward_kind'], false, $s);
        $shareText = trim(preg_replace('/\s+/', ' ', strtr($s['referral_share_message'], [
            '{code}' => $code,
            '{bonus}' => $friendReward ? 'You get a '.$friendReward.'!' : '',
            '{link}' => $storeUrl,
        ])));

        $mine = fn () => DB::table('referrals')->where('referrer_id', $user->id);
        $rewards = fn () => DB::table('referral_rewards')->where('user_id', $user->id)->where('reward_type', self::TYPE_REFERRER)->where('status', 'credited');

        $list = $mine()->leftJoin('users', 'users.id', '=', 'referrals.referred_user_id')
            ->orderByDesc('referrals.id')->limit(50)
            ->get(['referrals.id', 'referrals.status', 'referrals.created_at', 'users.name', 'users.mobile']);
        $paid = $list->isEmpty() ? collect() : DB::table('referral_rewards')
            ->leftJoin('coupons', 'coupons.id', '=', 'referral_rewards.coupon_id')
            ->whereIn('referral_rewards.referral_id', $list->pluck('id'))
            ->where('referral_rewards.reward_type', self::TYPE_REFERRER)
            ->orderBy('referral_rewards.id')
            ->get(['referral_rewards.referral_id', 'referral_rewards.kind', 'referral_rewards.amount', 'coupons.discount_type'])
            ->groupBy('referral_id');

        return [
            'enabled' => true,
            'code' => $code,
            'share_text' => $shareText,
            'share_link' => $storeUrl,
            'reward_kind' => $s['referral_reward_kind'],
            'reward_text' => self::rewardText($s['referral_reward_kind'], true, $s),
            'friend_reward_text' => $friendReward,
            'stats' => [
                'invited' => $mine()->count(),
                'rewarded' => $mine()->where('status', self::STATUS_REWARDED)->count(),
                'in_review' => $mine()->whereIn('status', [self::STATUS_REVIEW, self::STATUS_PENDING])->count(),
                'points_earned' => (float) $rewards()->where('kind', self::KIND_POINTS)->sum('amount'),
                'coupons_earned' => $rewards()->where('kind', self::KIND_COUPON)->count(),
            ],
            'referrals' => $list->map(fn ($r) => [
                'name' => self::maskName($r->name),
                'mobile' => self::maskMobile($r->mobile),
                'status' => $r->status === self::STATUS_PENDING ? self::STATUS_REVIEW : $r->status,
                'date' => $r->created_at,
                'reward_text' => self::rewardOf($paid->get($r->id)?->first()),
            ])->values()->all(),
        ];
    }

    /** The customer's code, made once (same format and retry as taksh-admin). */
    public function codeFor(User $user): string
    {
        $existing = DB::table('referral_codes')->where('user_id', $user->id)->value('code');
        if ($existing) {
            return (string) $existing;
        }

        for ($i = 0; $i < 8; $i++) {
            $code = 'TK'.$this->random(6);
            try {
                DB::table('referral_codes')->insert(['user_id' => $user->id, 'code' => $code, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

                return $code;
            } catch (QueryException) {
                $mine = DB::table('referral_codes')->where('user_id', $user->id)->value('code');
                if ($mine) {
                    return (string) $mine;
                }
            }
        }

        throw new \RuntimeException('Could not make a referral code.');
    }

    public static function rewardText(string $kind, bool $forReferrer, ?array $s = null): ?string
    {
        $s ??= self::settings();
        if ($kind === self::KIND_COUPON) {
            $value = (float) ($forReferrer ? $s['referral_coupon_value'] : $s['referral_referred_coupon_value']);
            if ($value <= 0) {
                return null;
            }
            $v = rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');

            return ($s['referral_coupon_type'] === 'percentage' ? $v.'% OFF' : '₹'.$v.' OFF').' coupon';
        }
        if ($kind === self::KIND_POINTS) {
            $p = (float) ($forReferrer ? $s['referral_referrer_bonus'] : $s['referral_referred_bonus']);

            return $p > 0 ? rtrim(rtrim(number_format($p, 2, '.', ''), '0'), '.').' wallet points' : null;
        }

        return null;
    }

    private function random(int $length): string
    {
        $s = '';
        for ($i = 0; $i < $length; $i++) {
            $s .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }

        return $s;
    }

    private static function rewardOf(?object $rw): ?string
    {
        if (! $rw) {
            return null;
        }
        $v = rtrim(rtrim(number_format((float) $rw->amount, 2, '.', ''), '0'), '.');
        if ($rw->kind === self::KIND_COUPON) {
            return ($rw->discount_type === 'percentage' ? $v.'%' : '₹'.$v).' OFF coupon';
        }

        return $v.' points';
    }

    /** Hash of the last 10 digits of a mobile number, the one taksh-admin keeps in referral_claims and offer_redemptions. */
    public static function mobileHash(?string $mobile): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $mobile);

        return strlen($digits) < 10 ? null : hash_hmac('sha256', substr($digits, -10), 'taksh-referral-mobile');
    }

    public static function maskName(?string $name): string
    {
        $name = trim((string) $name);
        if ($name === '' || str_starts_with($name, 'User ') || $name === 'Deleted user') {
            return 'New friend';
        }
        $first = explode(' ', $name)[0];
        $len = mb_strlen($first);

        return $len <= 2 ? $first : mb_substr($first, 0, 1).str_repeat('*', $len - 2).mb_substr($first, -1);
    }

    public static function maskMobile(?string $mobile): ?string
    {
        $d = preg_replace('/\D/', '', (string) $mobile);

        return strlen($d) >= 10 ? '******'.substr($d, -4) : null;
    }
}
