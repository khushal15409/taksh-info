<?php

namespace Tests\Feature;

use App\Models\Vendor;
use App\Repositories\Contracts\AddressRepositoryInterface;
use App\Repositories\Contracts\QuickVendorRepositoryInterface;
use App\Services\GoLiveService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\OrderTestCase;
use Tests\Support\FakeAddressRepository;
use Tests\Support\FakeQuickVendors;

require_once __DIR__.'/../Support/AccountFakes.php';

/** Go Live: the customer is stopped where admin has not opened a pincode, or where the shop does not sell - as in the app. */
class GoLiveTest extends OrderTestCase
{
    private FakeAddressRepository $book;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(AddressRepositoryInterface::class, $this->book = new FakeAddressRepository);
        $this->app->instance(QuickVendorRepositoryInterface::class, new FakeQuickVendors);

        Schema::create('go_live_pincodes', function (Blueprint $t) {
            $t->id();
            $t->string('pincode');
            $t->boolean('is_live')->default(false);
            $t->boolean('is_quick_live')->default(false);
        });
        Schema::create('vendor_pincodes', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('vendor_id'), $t->string('pincode')]);
        Schema::create('vendor_pincode', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('vendor_id'), $t->unsignedBigInteger('pincode_id')]);
        Schema::create('states', fn (Blueprint $t) => [$t->id(), $t->string('name')]);
        Schema::create('pincodes', function (Blueprint $t) {
            $t->id();
            foreach (['pincode', 'officename', 'district', 'statename'] as $c) {
                $t->string($c)->nullable();
            }
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->boolean('status')->default(true);
        });
        Schema::create('vendors', function (Blueprint $t) {
            $t->id();
            foreach (['status', 'gst_number', 'shop_pincode', 'shop_latitude', 'shop_longitude'] as $c) {
                $t->string($c)->nullable();
            }
            $t->unsignedBigInteger('state_id')->nullable();
            $t->timestamps();
        });

        DB::table('vendors')->insert(['id' => 7, 'status' => 'approved', 'gst_number' => '24ABCDE1234F1Z5', 'shop_pincode' => '395001']);
        foreach ([[1, '395001', 'Surat HO', 'Surat', 'Gujarat'], [2, '380001', 'Ahmedabad GPO', 'Ahmedabad', 'Gujarat'], [3, '400001', 'Mumbai GPO', 'Mumbai', 'Maharashtra']] as [$id, $pin, $office, $district, $state]) {
            DB::table('pincodes')->insert(['id' => $id, 'pincode' => $pin, 'officename' => $office, 'district' => $district, 'statename' => $state]);
        }
    }

    private function live(string $pincode, bool $standard = true, bool $quick = false): void
    {
        DB::table('go_live_pincodes')->insert(['pincode' => $pincode, 'is_live' => $standard, 'is_quick_live' => $quick]);
    }

    private function product(bool $quick = false): \App\Models\Product
    {
        return (new \App\Models\Product)->forceFill(['id' => 1, 'vendor_id' => 7, 'status' => 'active', 'approval_status' => 'approved', 'is_express_30' => $quick]);
    }

    private function codeAt(?string $pincode, bool $quick = false): ?string
    {
        return $this->app->make(GoLiveService::class)->problem($this->product($quick), ['pincode' => $pincode])['code'] ?? null;
    }

    public function test_nothing_is_enforced_until_a_pincode_is_live_for_that_flow(): void
    {
        $this->assertNull($this->codeAt('380001'));
        $this->assertNull($this->codeAt(null));

        $this->live('395001');
        $this->assertNull($this->codeAt('395001'));
        $this->assertSame('pincode_not_live', $this->codeAt('380001'));
        $this->assertSame('invalid_pincode', $this->codeAt(null));
        $this->assertNull($this->codeAt('395001', true));                              // quick is not enforced, and this is the shop's own pincode
        $this->assertSame('quick_not_serviceable', $this->codeAt('380001', true));
    }

    public function test_where_the_shop_may_sell(): void
    {
        $this->live('395001');
        $this->live('380001');
        $this->live('400001');
        DB::table('vendor_pincodes')->insert(['vendor_id' => 7, 'pincode' => '380001']);
        $this->assertSame('vendor_not_selling_here', $this->codeAt('395001'));
        $this->assertNull($this->codeAt('380001'));

        DB::table('vendor_pincodes')->delete();
        DB::table('vendor_pincode')->insert(['vendor_id' => 7, 'pincode_id' => 1]);
        $this->assertNull($this->codeAt('395001'));
        $this->assertSame('vendor_not_selling_here', $this->codeAt('380001'));

        DB::table('vendor_pincode')->delete();
        DB::table('vendors')->update(['gst_number' => null]);                          // no GSTIN: its own state only
        $this->assertNull($this->codeAt('380001'));
        $this->assertSame('vendor_not_selling_here', $this->codeAt('400001'));
        $this->assertFalse(Vendor::find(7)->servesPincode('400001'));
        $this->assertTrue(Vendor::find(7)->servesPincode('380001'));

        DB::table('vendors')->update(['status' => 'inactive']);
        $this->assertSame('vendor_unavailable', $this->codeAt('380001'));
    }

    public function test_try_another_pincode_lists_only_where_it_is_sold(): void
    {
        Schema::create('products', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('vendor_id'), $t->string('status'), $t->string('approval_status'), $t->boolean('is_express_30')->default(false), $t->timestamps()]);
        DB::table('products')->insert(['id' => 1, 'vendor_id' => 7, 'status' => 'active', 'approval_status' => 'approved']);
        $this->getJson('/go-live/products/1/pincodes')->assertOk()->assertJsonPath('data.go_live_enforced', false)->assertJsonPath('data.pincodes', []);

        $this->live('395001');
        $this->live('380001');
        $this->live('400001');
        DB::table('vendor_pincodes')->insert([['vendor_id' => 7, 'pincode' => '380001'], ['vendor_id' => 7, 'pincode' => '395001']]);
        $this->getJson('/go-live/products/1/pincodes')->assertJsonPath('data.pincodes', [['pincode' => '380001', 'area' => 'Ahmedabad GPO, Ahmedabad'], ['pincode' => '395001', 'area' => 'Surat HO, Surat']]);
        $this->getJson('/go-live/vendors/7/pincodes?delivery_type=30_min')->assertJsonPath('data.pincodes', []);

        $this->postJson('/go-live/pincode', ['pincode' => '110001'])->assertJsonPath('data.standard.available', false)->assertJsonPath('data.standard.message', 'Not available at 110001 yet. Please try another pincode.');
    }

    public function test_add_to_cart_stops_with_the_reason(): void
    {
        $this->live('395001');
        $variant = $this->sold(1, 100);
        $variant->product->forceFill(['status' => 'active', 'approval_status' => 'approved']);

        $service = $this->app->make(\App\Services\CartService::class);
        try {
            $service->add(new \App\Support\CartOwner(5, null), $variant->id, 1, 'normal', ['pincode' => '380001', 'latitude' => null, 'longitude' => null]);
            $this->fail('added to the cart');
        } catch (\App\Exceptions\CartProblemException $e) {
            $data = $e->render()->getData(true);
            $this->assertSame('go_live', $data['data']['code']);
            $this->assertSame('Not available at 380001 yet. Please try another pincode.', $data['message']);
            $this->assertSame($variant->product->id, $data['data']['go_live']['product_id']);
        }
        $service->add(new \App\Support\CartOwner(5, null), $variant->id, 1, 'normal', ['pincode' => '395001', 'latitude' => null, 'longitude' => null]);
        $this->addToAssertionCount(1);
    }

    public function test_an_order_to_a_closed_pincode_is_not_placed(): void
    {
        $this->live('395001');
        $variant = $this->sold(1, 100);
        $variant->product->forceFill(['status' => 'active', 'approval_status' => 'approved']);
        $this->inCart($variant, 1);
        $address = $this->book->seed(5, ['pincode' => '380001', 'is_default' => true]);
        $this->checkoutStore->addresses[$address->id] = $address;

        $this->place(['address_id' => $address->id])->assertStatus(422)->assertJsonPath('data.code', 'go_live');
        $this->assertSame([], $this->db->orders);

        $address->pincode = '395001';
        $this->place(['address_id' => $address->id])->assertOk();
        $this->assertCount(1, $this->db->orders);
    }
}
