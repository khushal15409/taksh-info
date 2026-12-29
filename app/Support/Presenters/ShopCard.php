<?php

namespace App\Support\Presenters;

use App\Models\Vendor;
use App\Services\MediaUrlService;
use App\Support\UrlKey;

/** One shape for a shop on the home strip, the shops page and a shop's own page (the app's shop card plus its page address). */
final class ShopCard
{
    /** @param array{rating?: ?array{average: float, total: int}, categories?: list<string>, previews?: list<string>, products?: int} $extra */
    public static function from(Vendor $v, array $extra = []): array
    {
        $images = array_values(array_filter((array) $v->shop_images));
        $name = trim((string) ($v->shop_name ?: $v->vendor_name)) ?: 'Shop';
        // closed: the store is switched off, or nothing is on sale
        $open = $v->store_status !== 'closed' && (int) $v->product_count > 0;

        return [
            'id' => $v->id,
            'name' => $name,
            'initial' => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($name, 0, 1)),
            'logo_url' => isset($images[0]) ? app(MediaUrlService::class)->url($images[0]) : null,
            'is_open' => $open,
            'standard_enabled' => $open && (int) $v->standard_count > 0,
            'quick_enabled' => $open && (int) $v->quick_count > 0,
            'products' => $extra['products'] ?? 0,
            'rating' => $extra['rating'] ?? null,
            'categories' => $extra['categories'] ?? [],
            'previews' => $extra['previews'] ?? [],
            'distance_km' => $v->distance_km === null ? null : round((float) $v->distance_km, 1),
            'location' => self::address($v) ?? self::cityState($v),
            'url' => route('shop', ['id' => UrlKey::enabled() ? UrlKey::slug('shop', (int) $v->id, $name) : $v->id]),
        ];
    }

    /** The shop's own address on one line, or null when it has none. */
    public static function address(Vendor $v): ?string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $v->shop_address)) ?: null;
    }

    /** "Surat, Gujarat", or null when neither is known. */
    public static function cityState(Vendor $v): ?string
    {
        return collect([$v->loc_city, $v->loc_state])->map(fn ($x) => mb_convert_case(mb_strtolower(trim((string) $x)), MB_CASE_TITLE))->filter(fn ($x) => $x !== '')->implode(', ') ?: null;
    }
}
