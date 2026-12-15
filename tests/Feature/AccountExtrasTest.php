<?php

namespace Tests\Feature;

use App\Services\Account\AccountDeletionService;
use App\Services\Account\MyCouponService;
use App\Services\Account\ReferralService;
use Tests\AccountTestCase;

/** Profile > My Coupons, Refer & Earn and Delete Account (the app's screens on the website). */
class AccountExtrasTest extends AccountTestCase
{
    public function test_the_sidebar_offers_the_new_tabs(): void
    {
        $this->actingAs($this->customer())->get('/profile')->assertOk()
            ->assertSee('My Coupons')->assertSee('Refer &amp; Earn', false)->assertSee('Delete Account')
            ->assertSee(route('profile', ['tab' => 'coupons']), false);
    }

    public function test_my_coupons_lists_the_customers_coupons(): void
    {
        $this->app->instance(MyCouponService::class, new class extends MyCouponService
        {
            public function forUser(\App\Models\User $user): array
            {
                return ['coupons' => [[
                    'id' => 1, 'code' => 'WELCOME50', 'description' => 'On your first order', 'discount_type' => 'flat', 'discount_value' => 50.0,
                    'discount_label' => '₹50 OFF', 'max_discount_amount' => null, 'min_cart_value' => 199.0, 'start_at' => null, 'end_at' => null,
                    'status' => 'active', 'is_personal' => true, 'times_used' => 0, 'uses_left' => 1,
                ]], 'active_count' => 1];
            }
        });

        $this->actingAs($this->customer())->get('/profile?tab=coupons')->assertOk()
            ->assertSee('WELCOME50')->assertSee('₹50 OFF')->assertSee('Just for you')->assertSee('data-copy="WELCOME50"', false);
    }

    public function test_tabs_still_open_when_the_data_cannot_be_read(): void
    {
        // no shared database in the tests: the services fail and the tabs fall back
        $this->actingAs($this->customer())->get('/profile?tab=coupons')->assertOk()->assertSee('No coupons yet');
        $this->actingAs($this->customer())->get('/profile?tab=refer')->assertOk()->assertSee('Refer &amp; Earn is not running right now', false);
        $customer = $this->customer();
        $customer->user_type = 'customer';
        $this->actingAs($customer)->get('/profile?tab=delete')->assertOk()->assertSee('could not check your account')->assertDontSee('Delete my account</button>', false);

        $staff = $this->customer();
        $staff->user_type = 'vendor';
        $this->actingAs($staff)->get('/profile?tab=delete')->assertOk()->assertSee('Only customer accounts can be deleted here.');
    }

    public function test_refer_and_earn_shows_the_code_and_share_text(): void
    {
        $this->app->instance(ReferralService::class, new class extends ReferralService
        {
            public function show(\App\Models\User $user): array
            {
                return ['enabled' => true, 'code' => 'TKAB12CD', 'share_text' => 'Use my code TKAB12CD', 'share_link' => 'https://x', 'reward_kind' => 'coupon',
                    'reward_text' => '₹50 OFF coupon', 'friend_reward_text' => null,
                    'stats' => ['invited' => 2, 'rewarded' => 1, 'in_review' => 1, 'points_earned' => 0.0, 'coupons_earned' => 1],
                    'referrals' => [['name' => 'R***l', 'mobile' => '******3210', 'status' => 'rewarded', 'date' => null, 'reward_text' => '₹50 OFF coupon']]];
            }
        });

        $this->actingAs($this->customer())->get('/profile?tab=refer')->assertOk()
            ->assertSee('TKAB12CD')->assertSee('data-share-text="Use my code TKAB12CD"', false)->assertSee('R***l')->assertSee('Get a ₹50 OFF coupon');
    }

    public function test_an_account_with_an_open_order_is_not_deleted(): void
    {
        $deletion = $this->mock(AccountDeletionService::class);
        $deletion->shouldReceive('blocker')->andReturn('You have an order that is still in progress.');
        $deletion->shouldNotReceive('delete');

        $this->actingAs($this->customer())->get('/profile?tab=delete')->assertOk()->assertSee('still in progress')->assertDontSee('Delete my account</button>', false);
        $this->actingAs($this->customer())->post('/profile/delete-account', ['confirm' => '1', 'confirm_text' => 'DELETE'])
            ->assertRedirect(route('profile', ['tab' => 'delete']));
    }

    public function test_deleting_needs_both_confirmations_and_logs_out(): void
    {
        $deletion = $this->mock(AccountDeletionService::class);
        $deletion->shouldReceive('blocker')->andReturn(null);

        $this->actingAs($this->customer())->get('/profile?tab=delete')->assertOk()->assertSee(route('profile.delete-account'), false);
        $this->actingAs($this->customer())->post('/profile/delete-account', ['confirm' => '1', 'confirm_text' => 'delete'])->assertSessionHasErrors('confirm_text');

        $deletion->shouldReceive('delete')->once();
        $this->actingAs($this->customer())->post('/profile/delete-account', ['confirm' => '1', 'confirm_text' => 'DELETE'])->assertRedirect(route('home'));
        $this->assertGuest();
    }

    public function test_guests_cannot_delete(): void
    {
        $this->post('/profile/delete-account', ['confirm' => '1', 'confirm_text' => 'DELETE'])->assertRedirect();
        $this->assertGuest();
    }
}
