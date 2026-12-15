<?php

namespace App\Support\Presenters;

/**
 * Arranges the dashboard sections (GET /common/dashboard shape) into what the home page draws, exactly as the app's CommonHomeSections:
 * every section in the admin's order - the category strip where "Categories" is, the top banners as a carousel where "Banners" is -
 * a "home_middle" banner carousel under the section it names (middle banners naming no known section after all sections), and the
 * "home_bottom" banners at the end. `flow` is that order; `hero` / `categories` / `blocks` are the same content split up.
 */
final class HomeLayout
{
    private const FIXED = ['Logo', 'Banners', 'Categories'];

    /** Section designs the app draws in their own look (SectionDesign.all). */
    public const DESIGNS = ['premium', 'hot_deals', 'fresh_picks', 'spotlight', 'minimal'];

    /** Products shown in one row of a product grid (HomeDesign.productsPerRow). */
    public const PER_ROW = 3;

    /** @return array{has_content: bool, hero: list<array>, categories: list<array>, blocks: list<array>, flow: list<array>} */
    public static function from(array $sections): array
    {
        $sections = array_values($sections);
        $by = fn (string $key) => collect($sections)->firstWhere('key', $key)['data'] ?? [];
        $banners = collect($by('Banners'));
        $categories = $by('Categories');
        $dynamic = collect($sections)->reject(fn ($s) => in_array($s['key'] ?? null, self::FIXED, true))->values();

        $hasContent = $banners->isNotEmpty() || $categories !== [] || $dynamic->contains(fn ($s) => self::filled($s));

        $slot = fn (array $b) => match ($b['position'] ?? null) { 'home_middle' => 'middle', 'home_bottom' => 'bottom', default => 'top' };
        $top = $banners->filter(fn ($b) => $slot($b) === 'top')->values()->all();
        $middle = $banners->filter(fn ($b) => $slot($b) === 'middle')->values();
        $bottom = $banners->filter(fn ($b) => $slot($b) === 'bottom')->values()->all();

        $placed = [];
        $flow = [];
        $blocks = [];
        foreach ($sections as $section) {
            $key = $section['key'] ?? '';
            if ($key === 'Categories') {
                if ($categories !== []) {
                    $flow[] = ['type' => 'strip', 'categories' => $categories];
                }
            } elseif ($key === 'Banners') {
                if ($top !== []) {
                    $flow[] = ['type' => 'carousel', 'banners' => $top, 'hero' => true];
                }
            } elseif ($key !== 'Logo' && self::filled($section)) {
                $kind = $section['content_type'] ?? self::kind($section['data'] ?? []);
                $block = ['type' => 'section', 'section' => $section, 'kind' => $kind, 'layout' => self::layout($section, $kind)];
                $flow[] = $block;
                $blocks[] = $block;
            }

            $here = $middle->filter(fn ($b) => ($b['after_section_name'] ?? null) === $key && $key !== '' && ! in_array($b['id'] ?? null, $placed, true))->values();
            if ($here->isNotEmpty()) {
                $flow[] = ['type' => 'carousel', 'banners' => $here->all()];
                foreach ($here as $b) {
                    $blocks[] = ['type' => 'banner', 'banner' => $b];
                    $placed[] = $b['id'] ?? null;
                }
            }
        }

        $unplaced = $middle->reject(fn ($b) => in_array($b['id'] ?? null, $placed, true))->values();
        if ($unplaced->isNotEmpty()) {
            $flow[] = ['type' => 'carousel', 'banners' => $unplaced->all()];
            foreach ($unplaced as $b) {
                $blocks[] = ['type' => 'banner', 'banner' => $b];
            }
        }
        if ($bottom !== []) {
            $flow[] = ['type' => 'carousel', 'banners' => $bottom];
            foreach ($bottom as $b) {
                $blocks[] = ['type' => 'banner', 'banner' => $b];
            }
        }

        return [
            'has_content' => $hasContent,
            'hero' => $top,
            'categories' => $categories,
            'blocks' => $blocks,
            'flow' => $flow,
        ];
    }

    /** How a product section is drawn (homeSectionKindOf): its design's look, a grid when it has several rows, else one sliding row. */
    public static function layout(array $section, string $kind): string
    {
        if ($kind !== 'products') {
            return $kind;
        }
        if (in_array($section['design'] ?? null, self::DESIGNS, true)) {
            return 'designed';
        }

        return (int) ($section['rows'] ?? 1) > 1 ? 'grid' : 'rail';
    }

    /** The products a grid section shows: max(one row, rows x per row). */
    public static function gridItems(array $section): array
    {
        $rows = (int) ($section['rows'] ?? 2);

        return array_slice($section['data'] ?? [], 0, max(self::PER_ROW, $rows * self::PER_ROW));
    }

    /** Has the section anything to draw? (services / shops sections carry their items in their own key, `data` stays empty.) */
    public static function filled(array $section): bool
    {
        return ! empty($section['data']) || ! empty($section['services']) || ! empty($section['shops']);
    }

    /** products | categories | banners, from the first item (older payloads without content_type). */
    public static function kind(array $items): string
    {
        $first = $items[0] ?? [];

        return array_key_exists('price', $first) ? 'products' : (array_key_exists('slug', $first) || array_key_exists('name', $first) ? 'categories' : 'banners');
    }

    /** Where a banner leads: its product, its sale, or the shop. */
    public static function bannerUrl(array $b): string
    {
        return match (true) {
            ($b['redirect_type'] ?? null) === 'product' && ! empty($b['redirect_id']) => route('product', ['id' => $b['redirect_id']]),
            ($b['redirect_type'] ?? null) === 'sale' && ! empty($b['redirect_id']) => route('sales.detail', $b['redirect_id']),
            ($b['redirect_type'] ?? null) === 'category' && ! empty($b['redirect_id']) => route('category', $b['redirect_id']),
            ($b['redirect_type'] ?? null) === 'external' && filter_var($b['redirect_url'] ?? null, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $b['redirect_url']) => $b['redirect_url'],
            default => route('listing'),
        };
    }

    /** The look of a section, by the design the admin chose. */
    public static function design(?string $design): array
    {
        return [
            'premium' => ['box' => 'bg-gray-900 rounded-3xl p-5 lg:p-6 border border-yellow-500/30', 'title' => 'text-yellow-400'],
            'hot_deals' => ['box' => 'bg-gradient-to-r from-red-600 to-orange-500 rounded-3xl p-5 lg:p-6', 'title' => 'text-white'],
            'fresh_picks' => ['box' => 'bg-gradient-to-r from-emerald-700 to-lime-500 rounded-3xl p-5 lg:p-6', 'title' => 'text-white'],
            'spotlight' => ['box' => 'bg-orange-50/70 rounded-3xl p-5 lg:p-6 border border-orange-200/60', 'title' => 'text-gray-900'],
            'minimal' => ['box' => 'bg-white rounded-3xl p-5 lg:p-6 border border-gray-100', 'title' => 'text-gray-900'],
        ][$design] ?? ['box' => '', 'title' => 'text-gray-900'];
    }
}
