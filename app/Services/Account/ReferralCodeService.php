<?php

namespace App\Services\Account;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * A friend entering a referral code, at login or later on Refer & Earn: the checks of taksh-admin's ReferralService::apply(). A browser
 * has no device id, and taksh-admin sends every referral from an unknown device to review, so nothing is paid from here.
 */
class ReferralCodeService
{
    /** @return array{ok: bool, status: ?string, message: string} */
    public function apply(User $user, string $code, ?string $ip, bool $atSignup): array
    {
        $settings = ReferralService::settings();
        $code = strtoupper(trim($code));
        $fail = fn (string $message) => ['ok' => false, 'status' => null, 'message' => $message];

        if ($settings['referral_enabled'] !== '1') {
            return $fail('Referral rewards are not active right now.');
        }
        if (! preg_match('/^[A-Z0-9]{4,20}$/', $code)) {
            return $fail('Invalid referral code.');
        }
        if ($user->user_type !== User::TYPE_CUSTOMER) {
            return $fail('Referral codes are for customer accounts.');
        }
        if ($this->alreadyReferred($user)) {
            return $fail('You have already used a referral code.');
        }
        if (! $atSignup && ! $this->isNewEnough($user, $settings)) {
            return $fail('Referral codes can only be used by new accounts.');
        }

        $referrer = User::find(DB::table('referral_codes')->where('code', $code)->where('is_active', true)->value('user_id'));
        if (! $referrer || $referrer->user_type !== User::TYPE_CUSTOMER || $referrer->status === 'blocked') {
            return $fail('Invalid referral code.');
        }
        $mobileHash = ReferralService::mobileHash($user->mobile);
        if ($referrer->id === $user->id || ($mobileHash !== null && ReferralService::mobileHash($referrer->mobile) === $mobileHash)) {
            return $fail('You cannot use your own referral code.');
        }
        // A referred B, so B cannot refer A back.
        if (DB::table('referrals')->where('referrer_id', $user->id)->where('referred_user_id', $referrer->id)->exists()) {
            return $fail('Invalid referral code.');
        }
        if ($mobileHash === null || $this->mobileUsed($mobileHash)) {
            return $fail('This mobile number has already used a referral code.');
        }

        $rules = $this->riskRules($referrer->id, $ip, $settings);
        $rejected = in_array('high', $rules, true);

        try {
            DB::transaction(fn () => $this->save($user, $referrer->id, $code, $ip, $mobileHash, $rules, $rejected));
        } catch (QueryException $e) {
            if ($this->alreadyReferred($user) || $this->mobileUsed($mobileHash)) {   // two requests at once
                return $fail('You have already used a referral code.');
            }
            throw $e;
        }

        return $rejected
            ? ['ok' => false, 'status' => 'rejected', 'message' => 'This referral could not be accepted.']
            : ['ok' => true, 'status' => ReferralService::STATUS_REVIEW, 'message' => 'Referral code applied. It will be confirmed shortly.'];
    }

    /** May this customer still enter a code (the "Have a referral code?" box)? */
    public function canApply(User $user): bool
    {
        try {
            $settings = ReferralService::settings();
            $hash = ReferralService::mobileHash($user->mobile);

            return $settings['referral_enabled'] === '1' && $user->user_type === User::TYPE_CUSTOMER && $hash !== null
                && ! $this->alreadyReferred($user) && $this->isNewEnough($user, $settings) && ! $this->mobileUsed($hash);
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    private function alreadyReferred(User $user): bool
    {
        return DB::table('referrals')->where('referred_user_id', $user->id)->exists();
    }

    private function mobileUsed(string $hash): bool
    {
        return DB::table('referral_claims')->where('mobile_hash', $hash)->exists();
    }

    /** Within the apply window after signup and no order yet. */
    private function isNewEnough(User $user, array $settings): bool
    {
        $hours = max(0, (int) $settings['referral_apply_window_hours']);

        return $user->created_at && $user->created_at->gte(now()->subHours($hours)) && ! Order::where('user_id', $user->id)->exists();
    }

    /** taksh-admin's ReferralRisk rules that can apply without a device id. @return array<string, string> rule => severity */
    private function riskRules(int $referrerId, ?string $ip, array $settings): array
    {
        $today = now()->startOfDay();
        $byReferrer = fn () => DB::table('referrals')->where('referrer_id', $referrerId);
        $maxTotal = (int) $settings['referral_max_per_referrer'];

        return array_filter([
            'referrer_limit_reached' => $maxTotal > 0 && $byReferrer()->where('status', ReferralService::STATUS_REWARDED)->count() >= $maxTotal ? 'high' : null,
            'device_unknown' => 'medium',
            'ip_daily_limit' => $ip && DB::table('referrals')->where('ip_address', $ip)->where('created_at', '>=', $today)->count() >= max(1, (int) $settings['referral_max_per_ip_day']) ? 'medium' : null,
            'referrer_daily_limit' => $byReferrer()->where('created_at', '>=', $today)->count() >= max(1, (int) $settings['referral_max_per_referrer_day']) ? 'medium' : null,
        ]);
    }

    private function save(User $user, int $referrerId, string $code, ?string $ip, string $mobileHash, array $rules, bool $rejected): void
    {
        // the unique mobile_hash also stops two requests at once
        $claimId = DB::table('referral_claims')->insertGetId(['mobile_hash' => $mobileHash, 'created_at' => now()]);
        $referralId = DB::table('referrals')->insertGetId([
            'referrer_id' => $referrerId, 'referred_user_id' => $user->id, 'code' => $code,
            'status' => $rejected ? 'rejected' : ReferralService::STATUS_REVIEW,
            'reject_reason' => $rejected ? 'Referrer reached the maximum rewarded referrals' : null,
            'ip_address' => $ip,
            'risk_score' => array_sum(array_map(fn ($severity) => $severity === 'high' ? 100 : 40, $rules)),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('referral_claims')->where('id', $claimId)->update(['referral_id' => $referralId]);
        DB::table('referral_risk_logs')->insert(collect($rules)->map(fn ($severity, $rule) => [
            'referral_id' => $referralId, 'user_id' => $user->id, 'rule' => $rule, 'severity' => $severity,
            'details' => json_encode(['referrer_id' => $referrerId]), 'created_at' => now(),
        ])->values()->all());
    }
}
