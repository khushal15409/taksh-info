<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Services\Location\PlaceLookup;
use App\Services\Marketing\MetaPurchase;
use App\Services\Orders\ShopOrderWhatsApp;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\CatalogTestCase;

/** Photo search, Google address search, the shop's WhatsApp and the Meta purchase event: off without their keys, and the app's requests with them. */
class OutsideServicesTest extends CatalogTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.openai.key' => null, 'services.google_places.key' => null, 'services.whatsapp.project_ref_id' => null, 'services.whatsapp.copy_numbers' => []]);
    }

    private function photo(): array
    {
        return ['image' => UploadedFile::fake()->createWithContent('p.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='))];
    }

    private function answer(array $seen): void
    {
        config(['services.openai.key' => 'k']);
        Http::fake(['api.openai.com/*' => Http::response(['output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($seen)]]]]])]);
    }

    public function test_photo_search_is_off_without_a_key(): void
    {
        $this->get('/help')->assertDontSee('data-photo-search', false);
        $this->postJson('/common/image-search', $this->photo())->assertStatus(503)->assertJsonPath('message', 'Image search is not available right now. Please type to search.');
    }

    public function test_a_photo_without_a_product_and_a_failed_answer(): void
    {
        $this->answer(['is_product' => false, 'query' => '', 'label' => '', 'alternatives' => []]);
        $this->get('/help')->assertSee('data-photo-search', false);
        $this->postJson('/common/image-search', $this->photo())->assertOk()->assertJsonPath('data.keyword', '')->assertJsonPath('message', 'We could not find a product in this photo. Try a clearer photo of the product.');
        $this->postJson('/common/image-search', ['image' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')])->assertStatus(422);
    }

    public function test_openai_refusing_is_a_plain_message(): void
    {
        config(['services.openai.key' => 'k']);
        Http::fake(['api.openai.com/*' => Http::response(['error' => 'x'], 429)]);
        $this->postJson('/common/image-search', $this->photo())->assertStatus(502)->assertJsonPath('message', 'We could not read this photo. Please try again or type to search.');
    }

    public function test_google_address_search_gives_suggestions_then_the_place(): void
    {
        config(['services.google_places.key' => 'k']);
        Http::fake([
            '*/autocomplete/json*' => Http::response(['status' => 'OK', 'predictions' => [['place_id' => 'abc', 'description' => 'Rajwada, Indore']]]),
            '*/details/json*' => Http::response(['status' => 'OK', 'result' => ['formatted_address' => 'Rajwada, Indore 452002', 'geometry' => ['location' => ['lat' => 22.71, 'lng' => 75.85]], 'address_components' => [
                ['long_name' => 'Indore', 'types' => ['locality', 'political']], ['long_name' => 'Madhya Pradesh', 'types' => ['administrative_area_level_1']], ['long_name' => '452002', 'types' => ['postal_code']],
            ]]]),
        ]);

        $this->postJson('/location/search', ['q' => 'rajwada'])->assertOk()->assertJsonPath('data.places', [['place_id' => 'abc', 'display_name' => 'Rajwada, Indore']]);
        $this->postJson('/location/details', ['place_id' => 'abc'])->assertOk()->assertJsonPath('data.place.latitude', 22.71)->assertJsonPath('data.place.address.pincode', '452002')->assertJsonPath('data.place.address.city', 'Indore');
    }

    public function test_a_refused_google_key_is_a_plain_message(): void
    {
        config(['services.google_places.key' => 'secret-key']);
        Http::fake(['*' => Http::response(['status' => 'REQUEST_DENIED', 'error_message' => 'secret-key is wrong'])]);

        $this->assertStringNotContainsString('secret-key', $this->postJson('/location/search', ['q' => 'rajwada'])->assertStatus(503)->getContent());
    }

    private function orderTables(): void
    {
        Schema::create('orders', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('user_id'), $t->unsignedBigInteger('vendor_id')->nullable(), $t->string('order_number'), $t->decimal('grand_total'), $t->timestamps()]);
        Schema::create('vendors', fn (Blueprint $t) => [$t->id(), $t->string('vendor_name')->nullable(), $t->string('owner_name')->nullable(), $t->string('shop_name')->nullable(), $t->string('mobile_number')->nullable(), $t->softDeletes(), $t->timestamps()]);
        DB::table('vendors')->insert(['id' => 3, 'shop_name' => 'Asha Stores', 'mobile_number' => '98765 43210']);
        DB::table('orders')->insert(['id' => 7, 'user_id' => 5, 'vendor_id' => 3, 'order_number' => 'ORD7', 'grand_total' => 1250, 'created_at' => '2026-12-29 10:00:00']);
    }

    public function test_the_shop_gets_the_order_whatsapp_once_and_the_fallback_when_refused(): void
    {
        $this->orderTables();
        config(['services.apitxt.authkey' => 'k', 'services.whatsapp.project_ref_id' => 'P', 'services.whatsapp.copy_numbers' => ['9876543210', '9000000001']]);
        Http::fake(['*' => fn ($r) => Http::response(['status' => $r['mobiles'] === '919000000001' && $r['template_name'] !== 'order_notification' ? 'error' : 'success'])]);

        app(ShopOrderWhatsApp::class)->send(7);
        app(ShopOrderWhatsApp::class)->send(7);

        $sent = Http::recorded()->map(fn ($pair) => [$pair[0]['mobiles'], $pair[0]['template_name']])->all();
        $this->assertSame([['919876543210', 'vendor_order_receive_notification'], ['919000000001', 'vendor_order_receive_notification'], ['919000000001', 'order_notification']], $sent);
        $this->assertSame(['ORD7', '1,250.00', '29 Dec 2026, 03:30 PM', 'Asha Stores'], Http::recorded()->first()[0]['body_params']);
    }

    public function test_nothing_goes_out_until_whatsapp_and_meta_are_set_up(): void
    {
        Schema::create('business_settings', fn (Blueprint $t) => [$t->id(), $t->string('key'), $t->text('value')->nullable()]);
        config(['services.meta' => ['capi_enabled' => null, 'dataset_id' => null, 'capi_token' => null, 'test_event_code' => null]]);
        $order = (new Order)->forceFill(['id' => 7]);
        ShopOrderWhatsApp::later([$order]);
        MetaPurchase::later([$order]);
        $this->app->terminate();
        Http::assertNothingSent();

        config(['services.meta.dataset_id' => '1', 'services.meta.capi_token' => 't']);
        $this->assertSame('t', MetaPurchase::settings()['token']);
        DB::table('business_settings')->insert([['key' => 'meta_updated_at', 'value' => '2026-12-01'], ['key' => 'meta_capi_enabled', 'value' => '0']]);
        $this->assertNull(MetaPurchase::settings());   // the admin's switch decides
    }

    public function test_the_purchase_event_of_a_cash_order(): void
    {
        $this->orderTables();
        Schema::create('business_settings', fn (Blueprint $t) => [$t->id(), $t->string('key'), $t->text('value')->nullable()]);
        Schema::create('users', fn (Blueprint $t) => [$t->id(), $t->string('email')->nullable(), $t->string('mobile')->nullable(), $t->softDeletes()]);
        Schema::create('payments', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('order_id'), $t->string('method')]);
        Schema::create('order_items', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('order_id'), $t->unsignedBigInteger('product_variant_id'), $t->integer('qty'), $t->decimal('price')]);
        Schema::create('product_variants', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('product_id'), $t->softDeletes()]);
        DB::table('users')->insert(['id' => 5, 'mobile' => '9876543210', 'email' => 'A@x.in']);
        DB::table('product_variants')->insert(['id' => 11, 'product_id' => 4]);
        DB::table('order_items')->insert(['order_id' => 7, 'product_variant_id' => 11, 'qty' => 2, 'price' => 625]);
        config(['services.meta' => ['capi_enabled' => null, 'dataset_id' => '99', 'capi_token' => 't', 'test_event_code' => null]]);
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);

        DB::table('payments')->insert(['order_id' => 7, 'method' => 'online']);
        MetaPurchase::later(Order::all(), cashOnly: true);
        $this->app->terminate();
        Http::assertNothingSent();

        DB::table('payments')->update(['method' => 'cod']);
        MetaPurchase::later(Order::all(), cashOnly: true);
        $this->app->terminate();
        $event = Http::recorded()->first()[0]['data'][0];
        $this->assertSame(['Purchase', 'order_7', 1250.0, 2, ['4']], [$event['event_name'], $event['event_id'], (float) $event['custom_data']['value'], $event['custom_data']['num_items'], $event['custom_data']['content_ids']]);
        $this->assertSame([hash('sha256', '919876543210')], $event['user_data']['ph']);
        $this->assertSame([hash('sha256', 'a@x.in')], $event['user_data']['em']);
    }
}
