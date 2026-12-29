<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Account\ReferralCodeService;
use App\Services\Account\ReferralService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\CatalogTestCase;

/** Entering a friend's code, the wallet lock on referral points, and Rate & Review Taksh: same rules as the app. */
class ReferralAndReviewTest extends CatalogTestCase
{
    private User $friend;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            foreach (['name', 'mobile', 'user_type', 'status', 'email'] as $c) {
                $t->string($c)->nullable();
            }
            $t->boolean('is_verified')->default(true);
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('business_settings', fn (Blueprint $t) => [$t->id(), $t->string('key'), $t->text('value')->nullable()]);
        Schema::create('orders', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('user_id'), $t->softDeletes(), $t->timestamps()]);
        Schema::create('referral_codes', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('user_id'), $t->string('code'), $t->boolean('is_active')->default(true), $t->timestamps()]);
        Schema::create('referral_claims', fn (Blueprint $t) => [$t->id(), $t->string('mobile_hash')->unique(), $t->unsignedBigInteger('referral_id')->nullable(), $t->timestamp('created_at')->nullable()]);
        Schema::create('referrals', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('referrer_id');
            $t->unsignedBigInteger('referred_user_id')->unique();
            foreach (['code', 'status', 'reject_reason', 'device_hash', 'ip_address'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('risk_score')->default(0);
            $t->timestamps();
        });
        Schema::create('referral_risk_logs', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('referral_id'), $t->unsignedBigInteger('user_id'), $t->string('rule'), $t->string('severity'), $t->text('details'), $t->timestamp('created_at')->nullable()]);
        Schema::create('app_reviews', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('user_id')->unique(), $t->integer('rating'), $t->text('review')->nullable(), $t->string('platform')->nullable(), $t->string('app_version')->nullable(), $t->boolean('is_visible'), $t->timestamps()]);
        Schema::create('wallet_transactions', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('user_id'), $t->string('type'), $t->string('source'), $t->string('status'), $t->decimal('amount'), $t->timestamps()]);

        $this->setting('referral_enabled', '1');
        $this->user(1, '9000000001');
        $this->friend = $this->user(2, '9000000002');
        DB::table('referral_codes')->insert(['user_id' => 1, 'code' => 'TKABC234', 'is_active' => true]);
    }

    private function setting(string $key, string $value): void
    {
        DB::table('business_settings')->where('key', $key)->delete();
        DB::table('business_settings')->insert(['key' => $key, 'value' => $value]);
    }

    private function user(int $id, string $mobile, array $attrs = []): User
    {
        DB::table('users')->insert($attrs + ['id' => $id, 'name' => 'U'.$id, 'mobile' => $mobile, 'user_type' => 'customer', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

        return User::find($id);
    }

    private function apply(User $user, string $code = 'tkabc234 ', bool $atSignup = false): array
    {
        return app(ReferralCodeService::class)->apply($user, $code, '10.0.0.1', $atSignup);
    }

    public function test_a_friends_code_waits_for_review_and_counts_once(): void
    {
        $this->assertTrue(app(ReferralCodeService::class)->canApply($this->friend));
        $this->assertSame(['ok' => true, 'status' => 'review', 'message' => 'Referral code applied. It will be confirmed shortly.'], $this->apply($this->friend));

        $row = DB::table('referrals')->first();
        $this->assertSame([1, 2, 'TKABC234', 'review', 40], [(int) $row->referrer_id, (int) $row->referred_user_id, $row->code, $row->status, (int) $row->risk_score]);
        $this->assertSame((int) $row->id, (int) DB::table('referral_claims')->value('referral_id'));
        $this->assertSame(['device_unknown'], DB::table('referral_risk_logs')->pluck('rule')->all());

        $this->assertSame('You have already used a referral code.', $this->apply($this->friend)['message']);
        $this->assertFalse(app(ReferralCodeService::class)->canApply($this->friend));
    }

    public function test_codes_that_are_refused(): void
    {
        $this->assertSame('Invalid referral code.', $this->apply($this->friend, 'NOSUCH1')['message']);
        $this->assertSame('Invalid referral code.', $this->apply($this->friend, 'a b')['message']);
        $this->assertSame('You cannot use your own referral code.', $this->apply(User::find(1))['message']);
        $this->assertSame('Referral codes are for customer accounts.', $this->apply($this->user(3, '9000000003', ['user_type' => 'vendor']))['message']);

        $old = $this->user(4, '9000000004', ['created_at' => now()->subDays(3)]);
        $this->assertSame('Referral codes can only be used by new accounts.', $this->apply($old)['message']);

        DB::table('referral_claims')->insert(['mobile_hash' => ReferralService::mobileHash('9000000002')]);
        $this->assertSame('This mobile number has already used a referral code.', $this->apply($this->friend)['message']);

        $this->setting('referral_enabled', '0');
        $this->assertSame('Referral rewards are not active right now.', $this->apply($this->friend)['message']);
        $this->assertSame(0, DB::table('referrals')->count());
    }

    public function test_a_referrer_over_the_limit_is_rejected(): void
    {
        $this->setting('referral_max_per_referrer', '1');
        DB::table('referrals')->insert(['referrer_id' => 1, 'referred_user_id' => 9, 'status' => 'rewarded', 'created_at' => now()->subWeek()]);

        $this->assertSame(['ok' => false, 'status' => 'rejected', 'message' => 'This referral could not be accepted.'], $this->apply($this->friend, atSignup: true));
        $this->assertSame([140, 'rejected'], [(int) DB::table('referrals')->where('referred_user_id', 2)->value('risk_score'), DB::table('referrals')->where('referred_user_id', 2)->value('status')]);
    }

    public function test_the_code_box_on_refer_and_earn(): void
    {
        $this->actingAs($this->friend)->post('/profile/referral-code', ['code' => 'TKABC234'])->assertRedirect(route('profile', ['tab' => 'refer']));
        $this->assertSame(1, DB::table('referrals')->count());
        $this->actingAs($this->friend)->post('/profile/referral-code', ['code' => ''])->assertSessionHasErrors('code');
    }

    public function test_referral_points_are_locked_in_the_wallet(): void
    {
        $credit = fn (float $points, $at, string $source = 'referral_bonus') => DB::table('wallet_transactions')->insert(['user_id' => 2, 'type' => 'credit', 'source' => $source, 'status' => 'completed', 'amount' => $points, 'created_at' => $at]);
        $credit(50, now()->subDays(40));
        $credit(30, now()->subDay());
        $credit(500, now(), 'order_reward');
        $locked = fn () => app(ReferralService::class)->lockedPoints(2);

        $this->assertSame(80.0, $locked());
        $this->setting('referral_withdrawable', '1');
        $this->assertSame(30.0, $locked());
        $this->setting('referral_lock_days', '0');
        $this->assertSame(0.0, $locked());
    }

    public function test_taksh_is_rated_once(): void
    {
        $this->post('/profile/rate', ['rating' => 5])->assertRedirect();
        $this->assertSame(0, DB::table('app_reviews')->count());   // a login is needed

        $this->actingAs($this->friend)->get('/profile?tab=rate')->assertOk()->assertSee('You can rate Taksh only once.');
        $this->actingAs($this->friend)->post('/profile/rate', ['rating' => 6])->assertSessionHasErrors('rating');
        $this->actingAs($this->friend)->post('/profile/rate', ['rating' => 4, 'review' => ' Nice shops '])->assertRedirect(route('profile', ['tab' => 'rate']));
        $this->actingAs($this->friend)->post('/profile/rate', ['rating' => 1]);

        $row = DB::table('app_reviews')->get()->sole();
        $this->assertSame([4, 'Nice shops', 'web', 1], [(int) $row->rating, $row->review, $row->platform, (int) $row->is_visible]);
        $this->actingAs($this->friend)->get('/profile?tab=rate')->assertSee('Thank you for rating Taksh!')->assertSee('Nice shops')->assertDontSee('Submit Review');
    }
}
