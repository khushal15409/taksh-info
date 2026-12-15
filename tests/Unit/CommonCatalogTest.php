<?php

namespace Tests\Unit;

use App\Models\Coupon;
use App\Services\Account\MyCouponService;
use App\Services\Account\ReferralService;
use App\Services\Common\DeliveryEstimate;
use App\Services\Common\GstStateRule;
use App\Services\Common\LocationContext;
use App\Support\Presenters\HomeLayout;
use Carbon\Carbon;
use Tests\TestCase;

/** The pure rules ported from taksh-admin for the common screens, My Coupons and Refer & Earn. */
class CommonCatalogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DeliveryEstimate::flush();   // no business_settings table here: the admin's default tags are used
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_delivery_tags_follow_the_distance_like_the_app(): void
    {
        $morning = Carbon::parse('2026-12-14 10:00', 'Asia/Kolkata');
        $night = Carbon::parse('2026-12-14 20:00', 'Asia/Kolkata');

        $this->assertSame('15 min', DeliveryEstimate::label(true, 1.0, $morning));
        $this->assertSame('30 min', DeliveryEstimate::label(true, 10.0, $morning));
        $this->assertSame('30 min', DeliveryEstimate::label(true, 40.0, $morning));      // never over the admin's Quick tag
        $this->assertSame('1 day', DeliveryEstimate::label(false, 10.0, $morning));
        $this->assertSame('2 days', DeliveryEstimate::label(false, 10.0, $night));       // one more day after the cut-off hour
        $this->assertSame('3 days', DeliveryEstimate::label(false, 250.0, $morning));
        $this->assertSame('6 days', DeliveryEstimate::label(false, 3000.0, $morning));
        $this->assertSame('1 day', DeliveryEstimate::label(false, null, $morning));      // distance unknown: the admin's tag
        $this->assertSame('30 min', DeliveryEstimate::label(true, null, $morning));
    }

    public function test_badge_text_keeps_only_the_time(): void
    {
        $this->assertSame('1 day', DeliveryEstimate::badgeText('Delivery in 1 day', 'home_standard_before_cutoff_label'));
        $this->assertSame('2 days', DeliveryEstimate::badgeText('Quick delivery', 'home_standard_after_cutoff_label'));
    }

    public function test_gst_rule_hides_unregistered_sellers_only_outside_their_state(): void
    {
        $this->assertTrue(GstStateRule::isRegistered('23ABCDE1234F1Z5'));
        $this->assertFalse(GstStateRule::isRegistered('123'));
        $this->assertSame('jammuandkashmir', GstStateRule::normalizeState('Jammu & Kashmir'));
        $this->assertTrue(GstStateRule::allows(true, 'gujarat', 'madhyapradesh'));
        $this->assertFalse(GstStateRule::allows(false, 'gujarat', 'madhyapradesh'));
        $this->assertTrue(GstStateRule::allows(false, 'gujarat', 'gujarat'));
        $this->assertTrue(GstStateRule::allows(false, null, 'gujarat'));                 // unknown: nothing hidden on a guess
        $this->assertSame([], GstStateRule::blockedVendorIds(null));
    }

    public function test_location_context(): void
    {
        $here = new LocationContext(22.123456, 74.9, '451551', true, [3, 7]);
        $this->assertTrue($here->quickServiceable());
        $this->assertSame('22.123|74.9|451551', $here->cacheKey());
        $this->assertFalse((new LocationContext(null, null, null, false, []))->quickServiceable());
    }

    public function test_the_home_draws_common_sections_by_their_content_type(): void
    {
        $home = HomeLayout::from([
            ['key' => 'Logo', 'data' => ['title' => 'Taksh']],
            ['key' => 'Categories', 'content_type' => 'categories', 'data' => [['id' => 1, 'name' => 'Fruit', 'slug' => 'fruit']]],
            ['key' => 'Banners', 'content_type' => 'banners', 'data' => [['id' => 4, 'position' => 'home_top', 'image_url' => 'x.jpg']]],
            ['key' => 'Top Services', 'content_type' => 'services', 'data' => [], 'services' => [['id' => 1, 'name' => 'AC Repair']]],
            ['key' => 'Shops near you', 'content_type' => 'shops', 'data' => [], 'shops' => [['id' => 2]]],
            ['key' => 'Empty shops', 'content_type' => 'shops', 'data' => [], 'shops' => []],
            ['key' => 'Trending', 'content_type' => 'products', 'data' => [['id' => 9, 'price' => 10]]],
        ]);

        $this->assertTrue($home['has_content']);
        $this->assertCount(1, $home['hero']);
        $this->assertSame(['services', 'shops', 'products'], array_column($home['blocks'], 'kind'));
    }

    public function test_banner_links(): void
    {
        $this->assertSame('https://example.com/x', HomeLayout::bannerUrl(['redirect_type' => 'external', 'redirect_url' => 'https://example.com/x']));
        $this->assertSame(route('listing'), HomeLayout::bannerUrl(['redirect_type' => 'external', 'redirect_url' => 'javascript:alert(1)']));
        $this->assertSame(route('category', 5), HomeLayout::bannerUrl(['redirect_type' => 'category', 'redirect_id' => 5]));
    }

    public function test_my_coupons_states_match_the_app(): void
    {
        Carbon::setTestNow('2026-12-14 12:00');
        $make = fn (array $a) => (new Coupon)->forceFill($a + [
            'id' => 1, 'code' => 'SAVE', 'discount_type' => 'flat', 'discount_value' => 50, 'min_cart_value' => 199, 'is_active' => true,
            'usage_limit' => null, 'usage_limit_per_user' => null, 'start_at' => null, 'end_at' => null, 'user_id' => null,
            'usages_count' => 0, 'used_by_me' => 0,
        ]);

        $this->assertSame('active', MyCouponService::item($make([]))['status']);
        $this->assertSame('₹50 OFF', MyCouponService::item($make([]))['discount_label']);
        $this->assertSame('10% OFF', MyCouponService::item($make(['discount_type' => 'percentage', 'discount_value' => 10]))['discount_label']);
        $this->assertSame('upcoming', MyCouponService::item($make(['start_at' => '2026-12-20']))['status']);
        $this->assertSame('expired', MyCouponService::item($make(['end_at' => '2026-12-01']))['status']);
        $this->assertSame('expired', MyCouponService::item($make(['usage_limit' => 5, 'usages_count' => 5]))['status']);
        $this->assertSame('used', MyCouponService::item($make(['usage_limit_per_user' => 1, 'used_by_me' => 1]))['status']);
        $this->assertNull(MyCouponService::item($make(['is_active' => false])));                       // switched off, never used: hidden
        $this->assertSame('expired', MyCouponService::item($make(['is_active' => false, 'used_by_me' => 1, 'usage_limit_per_user' => 3]))['status']);
        $this->assertTrue(MyCouponService::item($make(['user_id' => 7]))['is_personal']);
    }

    public function test_a_personal_coupon_is_only_for_its_customer(): void
    {
        $personal = (new Coupon)->forceFill(['user_id' => 7]);
        $this->assertTrue($personal->isUsableBy(7));
        $this->assertFalse($personal->isUsableBy(8));
        $this->assertFalse($personal->isUsableBy(null));
        $this->assertTrue((new Coupon)->forceFill(['user_id' => null])->isUsableBy(null));
    }

    public function test_referral_masks_and_reward_texts(): void
    {
        $this->assertSame('R***l', ReferralService::maskName('Rahul Sharma'));
        $this->assertSame('New friend', ReferralService::maskName('Deleted user'));
        $this->assertSame('******3210', ReferralService::maskMobile('+91 98765 43210'));
        $this->assertNull(ReferralService::maskMobile('123'));

        $s = ReferralService::DEFAULTS;
        $this->assertSame('₹50 OFF coupon', ReferralService::rewardText('coupon', true, $s));
        $this->assertSame('10% OFF coupon', ReferralService::rewardText('coupon', true, ['referral_coupon_type' => 'percentage', 'referral_coupon_value' => '10'] + $s));
        $this->assertSame('50 wallet points', ReferralService::rewardText('points', false, $s));
        $this->assertNull(ReferralService::rewardText('none', false, $s));
    }
}
