<?php

namespace Tests\Feature;

use App\Helpers\FestivalLook;
use Illuminate\Support\Facades\Cache;
use Tests\CatalogTestCase;

/** The admin's festival look for the app is shown on the website too. */
class FestivalLookTest extends CatalogTestCase
{
    private function set(?array $value): void
    {
        Cache::put(FestivalLook::CACHE_KEY, $value === null ? '' : json_encode($value), 60);
    }

    public function test_no_festival_an_unknown_one_or_one_that_is_over_shows_nothing(): void
    {
        foreach ([null, ['festival' => null], ['festival' => 'nope'], ['festival' => 'diwali', 'until' => '2020-01-01']] as $value) {
            $this->set($value);
            $this->assertNull(FestivalLook::current());
        }
        $this->get('/')->assertOk()->assertDontSee('festival-toran', false);
    }

    public function test_the_festival_shows_its_own_texts_until_the_admin_writes_others(): void
    {
        $this->set(['festival' => 'diwali', 'greeting' => '', 'message' => 'Big <b>sale</b>', 'animation' => 'home', 'until' => now('Asia/Kolkata')->toDateString()]);

        $this->get('/')->assertOk()->assertSee('Happy Diwali!')->assertSee('Big <b>sale</b>')->assertSee('festival-toran', false)->assertSee('data-effect="sparks"', false);
        $this->get('/help')->assertOk()->assertSee('festival-toran', false)->assertDontSee('festival.js', false);   // the animation is for the home only
    }

    public function test_every_festival_has_its_picture(): void
    {
        foreach (FestivalLook::FESTIVALS as $key => $f) {
            $this->assertFileExists(public_path("assets/img/festival/{$f[2]}.svg"), $key);
        }
    }
}
