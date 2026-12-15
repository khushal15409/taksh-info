<?php

namespace App\Support\Presenters;

/**
 * The website's main menu: Home, Categories, Shops, Services. Orders and Profile are not in it - they are in the profile menu (the
 * header's account button and the account sidebar). The cart is in the header. The header shows the menu as a tab row on bigger
 * screens, layouts.partials.bottom-nav as the phone's bottom bar.
 */
final class AppMenu
{
    /** Which menu entry a page (its @section('page')) belongs to. */
    private const OWNER = [
        'home' => 'home', 'products' => 'home', 'listing' => 'home', 'sales' => 'home', 'product-details' => 'home',
        'categories' => 'categories', 'category' => 'categories',
        'shops' => 'shops',
        'services' => 'services',
    ];

    /** @return list<array{key: string, label: string, icon: string, href: string, active: bool}> */
    public static function items(string $page): array
    {
        $open = self::OWNER[$page] ?? null;

        return array_map(fn (array $i) => $i + ['active' => $i['key'] === $open], [
            ['key' => 'home', 'label' => 'Home', 'icon' => 'house', 'href' => route('home')],
            ['key' => 'categories', 'label' => 'Categories', 'icon' => 'layout-grid', 'href' => route('categories')],
            ['key' => 'shops', 'label' => 'Shops', 'icon' => 'store', 'href' => route('shops')],
            ['key' => 'services', 'label' => 'Services', 'icon' => 'briefcase-business', 'href' => route('services')],
        ]);
    }
}
