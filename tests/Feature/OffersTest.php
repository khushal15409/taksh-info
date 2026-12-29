<?php

namespace Tests\Feature;

use App\Models\Offer;
use App\Repositories\Contracts\AddressRepositoryInterface;
use App\Repositories\Contracts\QuickVendorRepositoryInterface;
use App\Services\Account\ReferralService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\OrderTestCase;
use Tests\Support\FakeAddressRepository;
use Tests\Support\FakeQuickVendors;
use Tests\Support\FakeVendor;

require_once __DIR__.'/../Support/AccountFakes.php';

/** Offers made in taksh-admin give the same benefit on this site's cart, checkout and orders as in the app. */
class OffersTest extends OrderTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(AddressRepositoryInterface::class, $book = new FakeAddressRepository);
        $this->app->instance(QuickVendorRepositoryInterface::class, new FakeQuickVendors);
        $this->checkoutStore->vendors[7] ??= (new FakeVendor)->forceFill(['id' => 7, 'status' => 'approved', 'shop_name' => 'First']);
        $this->cartCatalog->vendorRows[7] = $this->checkoutStore->vendors[7];
        $address = $book->seed(5, ['is_default' => true]);
        $this->checkoutStore->addresses[$address->id] = $address;

        Schema::create('offers', function (Blueprint $t) {
            $t->id();
            foreach (['title', 'theme', 'badge_text', 'headline', 'highlight', 'subtitle', 'note', 'cta_label', 'cta_action', 'coupon_code', 'benefit', 'discount_type', 'popup_frequency'] as $c) {
                $t->string($c)->nullable();
            }
            foreach (['discount_value', 'max_discount', 'min_order'] as $c) {
                $t->decimal($c, 10, 2)->nullable();
            }
            foreach (['first_order_only', 'stack_with_coupon', 'is_active', 'show_popup'] as $c) {
                $t->boolean($c)->default(false);
            }
            foreach (['new_user_days', 'per_user_limit', 'priority'] as $c) {
                $t->integer($c)->nullable();
            }
            $t->json('weekdays')->nullable();
            $t->dateTime('start_at')->nullable();
            $t->dateTime('end_at')->nullable();
            $t->timestamps();
        });
        Schema::create('offer_redemptions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('offer_id');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('mobile_hash')->nullable();
            $t->unsignedBigInteger('order_id')->nullable();
            $t->decimal('amount', 10, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('mobile')->nullable();
            $t->timestamps();
        });
        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('order_status');
        });

        DB::table('users')->insert(['id' => 5, 'mobile' => '9876543210', 'created_at' => now()->subDays(3)]);
    }

    private function offer(array $with = []): Offer
    {
        return tap((new Offer)->forceFill($with + [
            'title' => 'Welcome', 'theme' => 'first_order_discount', 'benefit' => 'discount', 'discount_type' => 'percent', 'discount_value' => 10,
            'min_order' => 0, 'is_active' => true, 'show_popup' => true, 'popup_frequency' => 'daily', 'priority' => 0,
        ]))->save();
    }

    private function deliveryCosts(float $amount): void
    {
        $this->settings->values['delivery_charge_standard'] = json_encode(['enabled' => true, 'unknown' => $amount, 'rows' => [['from' => 0, 'to' => null, 'charge' => $amount]]]);
    }

    private function cart(): array
    {
        return $this->actingAs($this->customer(5))->getJson('/cart/cart?delivery_type=normal')->json('data.cart');
    }

    public function test_a_discount_is_on_the_cart_the_order_and_its_totals(): void
    {
        $offer = $this->offer(['max_discount' => 15]);
        $this->inCart($this->sold(1, 100), 2);

        $cart = $this->cart();
        $this->assertEquals(185, $cart['total_with_delivery']);   // 10% of 200 is 20, capped at 15
        $this->assertSame(15, (int) $cart['offer']['saved']);
        $this->assertSame('Offer (Welcome)', $cart['charges'][0]['label']);

        $this->place(['shown_total' => 185])->assertOk();
        $this->assertEquals(185, $this->db->orders[1]->grand_total);
        $this->assertEquals(15, $this->db->orders[1]->discount_total);
        $this->assertDatabaseHas('offer_redemptions', ['offer_id' => $offer->id, 'order_id' => 1, 'user_id' => 5, 'amount' => 15, 'mobile_hash' => ReferralService::mobileHash('9876543210')]);
    }

    public function test_the_best_discount_wins_and_a_coupon_stops_it_unless_they_stack(): void
    {
        $this->offer(['title' => 'Small', 'discount_value' => 5, 'priority' => 9]);
        $big = $this->offer(['title' => 'Big', 'discount_value' => 20]);
        $this->inCart($this->sold(1, 100), 1);
        $this->assertSame('Big', $this->cart()['offer']['applied'][0]['title']);

        $service = app(\App\Services\OfferService::class);
        $this->assertNull($service->benefits(5, 100, 30)['discount']);

        $big->forceFill(['stack_with_coupon' => true])->save();
        $this->assertEquals(20, $service->benefits(5, 100, 30)['discount']['amount']);
        $this->assertEquals(5, $service->benefits(5, 100, 95)['discount']['amount']);   // never more than what the coupon left
    }

    public function test_free_delivery_cancels_the_delivery_charge_for_the_chosen_address(): void
    {
        $this->offer(['title' => 'Free', 'benefit' => 'free_delivery', 'min_order' => 150]);
        $this->deliveryCosts(40);
        $this->inCart($this->sold(1, 100), 1);
        $this->assertEquals(140, $this->cart()['total_with_delivery']);   // below the minimum order

        $this->inCart($this->cartCatalog->variants[1], 1);
        $this->assertEquals(200, $this->cart()['total_with_delivery']);
        $html = $this->actingAs($this->customer(5))->post('/checkout/bill', ['address_id' => 1])->assertOk()->getContent();
        $this->assertStringContainsString('Free delivery (Free)', $html);
        $this->assertStringContainsString('value="200.00"', $html);

        $this->place(['shown_total' => 200])->assertOk();
        $this->assertEquals(200, $this->db->orders[1]->grand_total);
        $this->assertEquals(40, $this->db->orders[1]->discount_total);
    }

    public function test_two_shops_share_one_offer_and_it_counts_once(): void
    {
        $this->offer(['discount_type' => 'flat', 'discount_value' => 10]);
        $this->checkoutStore->vendors[8] = (new FakeVendor)->forceFill(['id' => 8, 'status' => 'approved', 'shop_name' => 'Second']);
        $this->inCart($this->sold(1, 100), 1);
        $this->inCart($this->sold(2, 200, 10, ['vendor_id' => 8]), 1);
        $total = $this->cart()['total_with_delivery'];

        $this->place(['shown_total' => $total])->assertOk();
        $this->assertCount(2, $this->db->orders);
        $this->assertEquals($total, collect($this->db->orders)->sum('grand_total'));
        $this->assertEquals(10, collect($this->db->orders)->sum('discount_total'));
        $this->assertSame(1, DB::table('offer_redemptions')->count());
        $this->assertEquals(10, DB::table('offer_redemptions')->value('amount'));
    }

    public function test_a_limited_offer_is_used_up_and_given_back_by_a_cancel(): void
    {
        $this->offer(['per_user_limit' => 1]);
        $this->inCart($this->sold(1, 100), 1);
        $this->place()->assertOk();

        $this->inCart($this->cartCatalog->variants[1], 1);
        $this->assertNull($this->cart()['offer']);

        $this->actingAs($this->customer(5))->postJson('/order/orders/1/cancel')->assertOk();
        $this->assertSame('cancelled', $this->db->orders[1]->order_status);
        $this->assertNotNull($this->cart()['offer']);
    }

    public function test_who_may_have_it(): void
    {
        $service = app(\App\Services\OfferService::class);
        $first = $this->offer(['first_order_only' => true]);
        $this->assertNotNull($service->benefits(5, 100)['discount']);
        DB::table('orders')->insert(['user_id' => 5, 'order_status' => 'cancelled']);
        $this->assertNotNull($service->benefits(5, 100)['discount']);
        DB::table('orders')->insert(['user_id' => 5, 'order_status' => 'pending']);
        $this->assertNull($service->benefits(5, 100)['discount']);
        $this->assertSame([], $service->popupsFor($this->customer(5)));
        $this->assertCount(1, $service->popupsFor(null));   // a guest may still become a new customer
        $first->delete();

        $new = $this->offer(['new_user_days' => 30]);
        $this->assertNotNull($service->benefits(5, 100)['discount']);
        DB::table('offer_redemptions')->insert(['offer_id' => 99, 'user_id' => 4, 'mobile_hash' => ReferralService::mobileHash('9876543210')]);
        $this->assertNull($service->benefits(5, 100)['discount']);   // the number was on an older account
        $new->delete();

        $this->assertNull($service->benefits(null, 100)['discount']);
    }

    /** The admin types Indian time; this site runs on UTC. */
    public function test_start_end_and_weekdays_follow_indian_time(): void
    {
        $service = app(\App\Services\OfferService::class);
        $this->offer(['start_at' => '2026-12-26 00:00:00', 'end_at' => '2026-12-26 23:59:59', 'weekdays' => [6]]);   // a Saturday

        foreach (['2026-12-25 18:29:00' => false, '2026-12-25 18:31:00' => true, '2026-12-26 18:29:00' => true, '2026-12-26 18:31:00' => false] as $utc => $live) {
            Carbon::setTestNow(Carbon::parse($utc, 'UTC'));
            $this->assertSame($live, $service->benefits(5, 100)['discount'] !== null, $utc);
        }
        Carbon::setTestNow();
    }

    public function test_without_the_tables_nothing_changes(): void
    {
        Schema::drop('offers');
        $this->inCart($this->sold(1, 100), 1);
        $this->assertNull($this->cart()['offer']);
        $this->place(['shown_total' => 100])->assertOk();
        $this->assertSame([], $this->db->charges[1]);
    }
}
