<?php

namespace Tests\Feature;

use App\Helpers\DeliveryCharge;
use AppHttpControllersWebWebController;
use App\Models\Address;
use App\Repositories\Contracts\AddressRepositoryInterface;
use App\Repositories\Contracts\QuickVendorRepositoryInterface;
use Tests\OrderTestCase;
use Tests\Support\FakeAddressRepository;
use Tests\Support\FakeCouponRepository;
use Tests\Support\FakeQuickVendors;
use Tests\Support\FakeVendor;

require_once __DIR__.'/../Support/AccountFakes.php';

/** The km-wise delivery charge on the cart, the checkout page, the placed order and the order page. */
class DeliveryChargeTest extends OrderTestCase
{
    private const TOKEN = '3f2504e0-4f89-41d3-9a0c-0305e82c3301';

    private const LAT = 21.17;

    private const LNG = 72.83;

    private const KM_PER_DEGREE = 111.195;

    private FakeAddressRepository $book;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(AddressRepositoryInterface::class, $this->book = new FakeAddressRepository);
        $quick = new FakeQuickVendors;
        $this->app->instance(QuickVendorRepositoryInterface::class, $quick);

        $this->shop(7, 0);
        $quick->vendorRows[7] = $this->checkoutStore->vendors[7];
        $this->address(3, ['is_default' => true]);   // id 1: 3 km from the shop
    }

    // ------------------------------------------------------------------ set up

    /** A shop some km north of the first one; null km: nobody knows where it is. */
    private function shop(int $id, ?float $km): void
    {
        $vendor = (new FakeVendor)->forceFill(['id' => $id, 'status' => 'approved', 'shop_name' => "Shop $id", 'shop_pincode' => '395001'] + $this->at('shop_', $km));
        $this->checkoutStore->vendors[$id] = $this->cartCatalog->vendorRows[$id] = $vendor;
        $this->cartCatalog->approved[] = $id;
    }

    /** One address, known to the address book and to order placement. */
    private function address(?float $km, array $attrs = [], int $userId = 5): Address
    {
        $address = $this->book->seed($userId, $attrs + $this->at('', $km));

        return $this->checkoutStore->addresses[$address->id] = $address;
    }

    private function at(string $prefix, ?float $km): array
    {
        return [$prefix.'latitude' => $km === null ? null : self::LAT + $km / self::KM_PER_DEGREE, $prefix.'longitude' => $km === null ? null : self::LNG];
    }

    /** Standard: 0-5 km 20, 10-20 km 49.50, nothing in between or beyond, 35 when unknown. Quick: 0-5 km 60. */
    private function chargeOn(bool $standard = true, bool $quick = true): void
    {
        $this->settings->values['delivery_charge_standard'] = json_encode(['enabled' => $standard, 'unknown' => 35, 'rows' => [
            ['from' => 0, 'to' => 5, 'charge' => 20], ['from' => 10, 'to' => 20, 'charge' => 49.5],
        ]]);
        $this->settings->values['delivery_charge_quick'] = json_encode(['enabled' => $quick, 'unknown' => 80, 'rows' => [['from' => 0, 'to' => 5, 'charge' => 60]]]);
    }

    private function me()
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->customer(5));
    }

    private function checkout(string $query = ''): string
    {
        return $this->me()->get('/checkout'.$query)->assertOk()->getContent();
    }

    private function shownTotal(string $html): ?string
    {
        return preg_match('/name="shown_total" value="([^"]+)"/', $html, $m) ? $m[1] : null;
    }

    private function submit(array $extra = [])
    {
        return $this->me()->post('/checkout', $extra + ['address_id' => 1, 'payment_method' => 'cod', 'checkout_token' => self::TOKEN]);
    }

    private function bill(array $extra = [])
    {
        return $this->me()->post('/checkout/bill', $extra + ['address_id' => 1]);
    }

    private function deliveryOn(int $orderId): float
    {
        return (float) collect($this->db->charges[$orderId])->where('type', DeliveryCharge::TYPE)->sum('amount');
    }

    private function placedTotal(): string
    {
        return number_format(collect($this->db->orders)->sum('grand_total'), 2, '.', '');
    }

    // ------------------------------------------------------------------ off

    public function test_while_it_is_off_every_bill_is_as_it_was(): void
    {
        $this->chargeOn(false, false);
        $this->inCart($this->sold(1, 100), 2);

        $cart = $this->me()->getJson('/cart/cart?delivery_type=normal')->json('data.cart');
        $this->assertEquals(200, $cart['total_with_delivery']);
        $this->assertSame([], $cart['charges']);
        $this->assertArrayNotHasKey('delivery_by_address', $cart);

        $this->me()->get('/cart')->assertSee('Delivery Charges')->assertSee('Free')->assertDontSee('estimate');
        $html = $this->checkout();
        $this->assertStringContainsString('FREE', $html);
        $this->assertStringNotContainsString('data-bill-url', $html);
        $this->assertSame('200.00', $this->shownTotal($html));

        // an older page that carries no total still places, as before
        $this->submit()->assertRedirect('/order/placed?order=1');
        $this->assertEquals(200, $this->db->orders[1]->grand_total);
        $this->assertSame([], $this->db->charges[1]);
    }

    public function test_rules_nobody_saved_or_that_cannot_be_used_charge_nothing(): void
    {
        $this->settings->values['delivery_charge_standard'] = json_encode(['enabled' => true, 'unknown' => 35, 'rows' => [['from' => 5, 'to' => 2, 'charge' => 20]]]);
        $this->inCart($this->sold(1, 100), 1);

        $this->place()->assertOk();

        $this->assertEquals(100, $this->db->orders[1]->grand_total);
    }

    // ------------------------------------------------------------------ each order type and distance

    public function test_standard_and_quick_have_their_own_switch_and_amount(): void
    {
        $this->chargeOn();
        $this->inCart($this->sold(1, 100), 1);
        $this->inCart($this->sold(2, 90, 5, ['is_express_30' => true, 'approval_status' => 'approved']), 1);

        $this->assertSame('120.00', $this->shownTotal($this->checkout()));
        $this->assertSame('150.00', $this->shownTotal($this->checkout('?type=30_min')));

        $this->submit(['type' => '30_min', 'shown_total' => '150.00'])->assertRedirect('/order/placed?order=1');
        $this->assertSame(60.0, $this->deliveryOn(1));
        $this->assertEquals(15000, $this->db->payments[1]->amount);

        // quick switched off alone: standard still charges
        $this->chargeOn(true, false);
        $this->inCart($this->sold(3, 90, 5, ['is_express_30' => true, 'approval_status' => 'approved']), 1);
        $this->assertSame('90.00', $this->shownTotal($this->checkout('?type=30_min')));
        $this->assertSame('120.00', $this->shownTotal($this->checkout()));
    }

    public static function distances(): array
    {
        return [
            'in the first row' => [3.0, 20.0], 'in the second row' => [12.0, 49.5], 'in the gap' => [7.0, 0.0],
            'beyond every row' => [40.0, 0.0], 'not known' => [null, 35.0],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('distances')]
    public function test_the_page_shows_what_the_order_charges_at_any_distance(?float $km, float $charge): void
    {
        $this->chargeOn();
        $this->inCart($this->sold(1, 100), 1);
        $address = $this->address($km);

        $html = $this->bill(['address_id' => $address->id])->assertOk()->getContent();

        $this->assertSame(number_format(100 + $charge, 2, '.', ''), $this->shownTotal($html));
        $this->assertSame($charge > 0, str_contains($html, DeliveryCharge::LABEL));
        $this->assertSame($charge <= 0, str_contains($html, 'FREE'));      // never "free" beside a charge

        $this->submit(['address_id' => $address->id, 'shown_total' => $this->shownTotal($html)])->assertRedirect('/order/placed?order=1');
        $this->assertSame($charge, $this->deliveryOn(1));
        $this->assertSame($this->shownTotal($html), $this->placedTotal());
    }

    public function test_a_shop_without_coordinates_is_measured_from_its_pickup_point(): void
    {
        $this->chargeOn();
        $this->cartCatalog->vendorRows[7]->forceFill(['shop_latitude' => 0, 'shop_longitude' => 0] + $this->at('pickup_', 15));
        $this->inCart($this->sold(1, 100), 1);

        $this->assertSame('149.50', $this->shownTotal($this->checkout()));
        $this->submit(['shown_total' => '149.50'])->assertRedirect('/order/placed?order=1');
        $this->assertSame(49.5, $this->deliveryOn(1));
    }

    // ------------------------------------------------------------------ the checkout page

    public function test_the_page_bills_the_selected_address_and_another_pick_is_billed_by_the_server(): void
    {
        $this->chargeOn();
        $this->inCart($this->sold(1, 100), 1);
        $far = $this->address(12);

        $html = $this->checkout();
        $this->assertStringContainsString('data-bill-url', $html);
        $this->assertStringContainsString('id="checkout-bill" data-address="1"', $html);
        $this->assertSame('120.00', $this->shownTotal($html));
        $this->assertSame('149.50', $this->shownTotal($this->checkout('?address='.$far->id)));
        $this->assertSame('149.50', $this->shownTotal($this->bill(['address_id' => $far->id])->getContent()));
        $this->assertSame('120.00', $this->shownTotal($this->bill(['address_id' => 1])->getContent()));
    }

    public function test_a_total_worked_out_for_another_address_is_not_accepted(): void
    {
        $this->chargeOn();
        $this->inCart($this->sold(1, 100), 1);
        $far = $this->address(12);

        $this->submit(['address_id' => $far->id, 'shown_total' => '120.00'])->assertRedirect('/checkout');

        $this->assertSame([], $this->db->orders);
        // the page comes back on the address they picked, with its total
        $this->assertSame('149.50', $this->shownTotal($this->me()->get('/checkout')->getContent()));
    }

    public function test_someone_elses_address_is_refused(): void
    {
        $this->chargeOn();
        $this->inCart($this->sold(1, 100), 1);
        $theirs = $this->address(12, [], 99);

        $this->bill(['address_id' => $theirs->id])->assertNotFound();
        $this->assertSame('120.00', $this->shownTotal($this->checkout('?address='.$theirs->id)));   // billed for their own
        $this->submit(['address_id' => $theirs->id, 'shown_total' => '149.50'])->assertRedirect('/checkout');
        $this->assertSame([], $this->db->orders);
    }

    public function test_the_bill_needs_a_login_an_address_and_a_cart(): void
    {
        $this->chargeOn();
        $this->post('/checkout/bill', ['address_id' => 1])->assertRedirect();
        $this->me()->post('/checkout/bill', [])->assertRedirect()->assertSessionHas('toast');
        $this->bill()->assertStatus(409);
    }

    public function test_buy_now_is_billed_and_placed_with_delivery(): void
    {
        $this->chargeOn();
        $this->sold(1, 100);
        $far = $this->address(12);

        $this->assertSame('220.00', $this->shownTotal($this->checkout('?buy=1&qty=2')));
        $total = $this->shownTotal($this->bill(['address_id' => $far->id, 'buy_variant' => 1, 'buy_qty' => 2])->assertOk()->getContent());
        $this->assertSame('249.50', $total);

        $this->submit(['address_id' => $far->id, 'buy_variant' => 1, 'buy_qty' => 2, 'shown_total' => $total])->assertRedirect('/order/placed?order=1');
        $this->assertSame($total, $this->placedTotal());
    }

    public function test_quick_buy_now_uses_the_quick_charge(): void
    {
        $this->chargeOn();
        $this->sold(2, 90, 5, ['is_express_30' => true, 'approval_status' => 'approved']);

        $this->assertSame('150.00', $this->shownTotal($this->checkout('?buy=2&qty=1')));
        $this->assertSame('150.00', $this->shownTotal($this->bill(['buy_variant' => 2, 'buy_qty' => 1, 'type' => '30_min'])->getContent()));
        $this->submit(['buy_variant' => 2, 'buy_qty' => 1, 'type' => '30_min', 'shown_total' => '150.00'])->assertRedirect('/order/placed?order=1');
        $this->assertSame(60.0, $this->deliveryOn(1));
    }

    // ------------------------------------------------------------------ the total changed

    public function test_rates_edited_after_the_page_was_shown_refuse_the_order_and_show_the_new_total(): void
    {
        $this->chargeOn();
        $this->inCart($this->sold(1, 100), 1);
        $shown = $this->shownTotal($this->checkout());
        $this->settings->values['delivery_charge_standard'] = json_encode(['enabled' => true, 'unknown' => 0, 'rows' => [['from' => 0, 'to' => null, 'charge' => 25.01]]]);

        $this->submit(['shown_total' => $shown, 'payment_method' => 'online'])->assertRedirect('/checkout');

        $this->assertSame([[], [], []], [$this->db->orders, $this->db->payments, $this->db->charges]);
        $this->assertCount(1, $this->cartStore->lines[$this->cartStore->forUser(5)->id]);
        $html = $this->me()->get('/checkout')->assertSee('Your order total is now ₹125.01')->getContent();
        $this->assertSame('125.01', $this->shownTotal($html));
    }

    public function test_switching_it_on_or_off_after_the_page_was_shown_is_refused_too(): void
    {
        $this->inCart($this->sold(1, 100), 1);
        $before = $this->shownTotal($this->checkout());
        $this->chargeOn();
        $this->submit(['shown_total' => $before])->assertRedirect('/checkout');

        $after = $this->shownTotal($this->checkout());
        $this->chargeOn(false, false);
        $this->submit(['shown_total' => $after])->assertRedirect('/checkout');

        $this->assertSame([], $this->db->orders);
    }

    public function test_a_page_without_a_total_is_refused_while_the_charge_is_on(): void
    {
        $this->chargeOn();
        $this->inCart($this->sold(1, 100), 1);

        $this->submit()->assertRedirect()->assertSessionHas('toast.message', 'Your order total has changed. Please check it and confirm again.');

        $this->assertSame([], $this->db->orders);
    }

    // ------------------------------------------------------------------ several shops, coupon

    public function test_every_shop_of_a_basket_charges_its_own_distance_and_the_total_matches_to_the_paisa(): void
    {
        $this->chargeOn();
        $this->settings->values += ['platform_fee_enabled' => '1', 'platform_fee_amount' => '5.35'];
        $this->shop(8, 15);      // 12 km from the address: 49.50
        $this->shop(9, null);    // unknown: 35
        $this->inCart($this->sold(1, 99.99), 3);
        $this->inCart($this->sold(2, 88.88, 10, ['vendor_id' => 8]), 1);
        $this->inCart($this->sold(3, 77.77, 10, ['vendor_id' => 9]), 2);
        $this->catalog->stock->put('8_2', $this->db->stock['8_2'])->put('9_3', $this->db->stock['9_3']);
        $cart = $this->cartStore->forUser(5);
        $cart->coupon_code = 'SAVE30';
        $this->couponStore->coupons['SAVE30'] = FakeCouponRepository::coupon(['id' => 3, 'code' => 'SAVE30', 'discount_type' => 'percentage', 'discount_value' => 7]);

        $shown = $this->shownTotal($this->checkout());
        $this->submit(['shown_total' => $shown, 'payment_method' => 'online'])->assertRedirect();

        $this->assertCount(3, $this->db->orders);
        $this->assertSame([20.0, 49.5, 35.0], array_map($this->deliveryOn(...), [1, 2, 3]));
        $this->assertSame($shown, $this->placedTotal());
        $this->assertSame((int) round($shown * 100), (int) collect($this->db->payments)->sum('amount'));
    }

    public function test_the_coupon_is_judged_on_the_items_only(): void
    {
        $this->inCart($this->sold(1, 100), 2);
        $cart = $this->cartStore->forUser(5);
        $cart->coupon_code = 'SAVE50';
        // 220 with delivery would pass this minimum, 200 of items does not
        $this->couponStore->coupons['SAVE50'] = FakeCouponRepository::coupon(['min_cart_value' => 210]);
        $this->chargeOn();
        $this->assertSame('220.00', $this->shownTotal($this->checkout()));

        $cart->coupon_code = 'TENPC';
        $this->couponStore->coupons['TENPC'] = FakeCouponRepository::coupon(['id' => 2, 'code' => 'TENPC', 'discount_type' => 'percentage', 'discount_value' => 10]);
        $this->assertSame('200.00', $this->shownTotal($this->checkout()));   // 200 - 20 + 20
        $this->submit(['shown_total' => '200.00'])->assertRedirect('/order/placed?order=1');
        $this->assertEquals(20, $this->db->orders[1]->discount_total);
    }

    // ------------------------------------------------------------------ the cart

    public function test_the_cart_shows_an_estimate_for_the_default_address(): void
    {
        $this->chargeOn();
        $this->inCart($this->sold(1, 100), 1);

        $this->me()->get('/cart')->assertSee('Delivery Charge (estimate)')->assertSee('₹120.00')
            ->assertSee('an estimate for your default address')->assertDontSee('uppercase">Free', false);
    }

    public function test_without_an_address_the_cart_and_checkout_do_not_guess(): void
    {
        $this->chargeOn();
        $this->inCart($this->sold(1, 100), 1);
        $this->book->items = [];

        $this->me()->get('/cart')->assertSee('Worked out at checkout')->assertDontSee('(estimate)')->assertDontSee('uppercase">Free', false);
        $html = $this->checkout();
        $this->assertSame('100.00', $this->shownTotal($html));
        $this->assertStringNotContainsString('uppercase">FREE', $html);
        $this->assertMatchesRegularExpression('/id="place-order" disabled/', $html);
    }

    public function test_a_guest_is_told_delivery_is_worked_out_at_checkout(): void
    {
        $this->chargeOn();
        $this->sold(1, 100);
        $this->postJson('/cart/add', ['product_variant_id' => 1, 'qty' => 1, 'delivery_type' => 'normal'])->assertOk()
            ->assertJsonPath('data.cart.total_with_delivery', 100)->assertJsonPath('data.cart.delivery_by_address', 'needs_address');

        $this->get('/cart')->assertSee('Worked out at checkout')->assertDontSee('(estimate)');
    }

    // ------------------------------------------------------------------ the order page

    public function test_the_order_page_shows_the_line_and_no_free_delivery(): void
    {
        $this->chargeOn();
        $this->inCart($this->sold(1, 100), 1);
        $this->submit(['shown_total' => '120.00'])->assertRedirect();
        $this->settings->values = [];   // switched off later: the order keeps its own line

        $html = $this->me()->get('/tracking?id=1')->assertOk()->assertSee('Delivery Charge')->assertSee('₹20.00')->assertSee('₹120.00')->getContent();

        $this->assertStringNotContainsString('uppercase">FREE', $html);
    }
}
