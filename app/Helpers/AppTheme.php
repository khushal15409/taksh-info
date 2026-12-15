<?php

namespace App\Helpers;

use App\Models\BusinessSetting;
use Illuminate\Support\Facades\Cache;

/**
 * Colour theme of the website: the same one the admin picks for the customer app
 * (business_settings.app_theme, Settings > App Theme in taksh-admin), with the same
 * palettes the app carries (taksh_e_commerce lib/core/theme/app_palette.dart).
 *
 * Only the key comes from the database; an unknown value or a database problem means
 * "green", the original look, so a bad setting can never give customers unreadable colours.
 *
 * The page gets the palette as CSS variables (vars()): Tailwind's brand / orange / accent
 * scales and style.css read them, so every page follows the theme.
 */
class AppTheme
{
    public const KEY = 'app_theme';

    public const DEFAULT = 'green';

    /** Same values as AppPalette in the app. */
    public const PALETTES = [
        'green' => [
            'primary' => '#0E7A32', 'primaryDark' => '#075A22', 'primarySoft' => '#E4F8E5',
            'accent' => '#FB7208', 'accentDark' => '#D82900', 'heroInk' => '#0F2A17',
            'searchBorder' => '#CDE8D3', 'quickTagBg' => '#E3F6E8', 'quickTagInk' => '#0B6B38',
            'servicesTile' => ['#EAF9E5', '#D9F2CF'], 'shopTile' => ['#FEF2E1', '#FFE0B5'],
            'promoBanner' => ['#F3FBEA', '#DDF2C9'], 'ctaLight' => '#43A047', 'pageWash' => ['#F3F9F5', '#FFFFFF'],
        ],
        'orange' => [
            'primary' => '#F4511E', 'primaryDark' => '#C62F0B', 'primarySoft' => '#FFEADF',
            'accent' => '#E53935', 'accentDark' => '#B71C1C', 'heroInk' => '#3A1608',
            'searchBorder' => '#FFD3BF', 'quickTagBg' => '#FFEDE3', 'quickTagInk' => '#C2410C',
            'servicesTile' => ['#FFF1E8', '#FFDCC7'], 'shopTile' => ['#FFF3E0', '#FFE0B2'],
            'promoBanner' => ['#FFF4EC', '#FFE0CC'], 'ctaLight' => '#FF7043', 'pageWash' => ['#FFF3EC', '#FFFBF8'],
        ],
        'blue' => [
            'primary' => '#2563EB', 'primaryDark' => '#1D4ED8', 'primarySoft' => '#E6EFFE',
            'accent' => '#F97316', 'accentDark' => '#EA580C', 'heroInk' => '#0B1B3F',
            'searchBorder' => '#C7D8FB', 'quickTagBg' => '#E6EEFE', 'quickTagInk' => '#1D4ED8',
            'servicesTile' => ['#EAF2FF', '#D4E4FF'], 'shopTile' => ['#FFF2E6', '#FFDDBF'],
            'promoBanner' => ['#EEF5FF', '#D9E8FF'], 'ctaLight' => '#3B82F6', 'pageWash' => ['#EFF5FF', '#FAFCFF'],
        ],
        'purple' => [
            'primary' => '#7C3AED', 'primaryDark' => '#5B21B6', 'primarySoft' => '#F1EAFE',
            'accent' => '#EC4899', 'accentDark' => '#BE185D', 'heroInk' => '#2E1065',
            'searchBorder' => '#DDD0FB', 'quickTagBg' => '#F1EAFE', 'quickTagInk' => '#6D28D9',
            'servicesTile' => ['#F5F0FF', '#E6DAFE'], 'shopTile' => ['#FDEEF6', '#FBD5E8'],
            'promoBanner' => ['#F7F2FF', '#E9DEFF'], 'ctaLight' => '#8B5CF6', 'pageWash' => ['#F6F1FF', '#FDFBFF'],
        ],
    ];

    /** Category tile colours, rotated by position (top, bottom, accent) - same as the app. */
    public const TILE_PALETTES = [
        ['#F1FAEC', '#D6F0C8', '#0E7A32'],
        ['#FFF6EA', '#FFDDB5', '#D35F00'],
        ['#EEF6FE', '#CFE4FA', '#1565C0'],
        ['#F6F1FE', '#E2D6FA', '#6A3FB5'],
        ['#FEF1F4', '#FAD4DE', '#C2185B'],
        ['#EDF9F7', '#C9EEE7', '#00796B'],
    ];

    private static ?string $current = null;

    public static function current(): string
    {
        if (self::$current !== null) {
            return self::$current;
        }

        try {
            $value = (string) Cache::remember('app_theme:key', 300, fn () => (string) BusinessSetting::where('key', self::KEY)->value('value'));
        } catch (\Throwable) {
            $value = '';
        }

        return self::$current = array_key_exists($value, self::PALETTES) ? $value : self::DEFAULT;
    }

    /** For tests / after the admin changes the theme. */
    public static function flush(): void
    {
        self::$current = null;
        try {
            Cache::forget('app_theme:key');
        } catch (\Throwable) {
        }
    }

    public static function palette(?string $key = null): array
    {
        return self::PALETTES[$key ?? self::current()] ?? self::PALETTES[self::DEFAULT];
    }

    public static function tile(int $index): array
    {
        return self::TILE_PALETTES[$index % count(self::TILE_PALETTES)];
    }

    /** ":root{...}" with the palette as "r g b" triplets (for rgb(var(--x) / alpha)) plus a few plain colours. */
    public static function css(?string $key = null): string
    {
        $p = self::palette($key);
        $primary = $p['primary'];
        $vars = [
            // brand scale: tints of the primary towards white, the primary, its dark shade
            '--b-50' => self::mix($primary, '#FFFFFF', 0.95),
            '--b-100' => self::mix($primary, '#FFFFFF', 0.89),
            '--b-200' => self::mix($primary, '#FFFFFF', 0.76),
            '--b-300' => self::mix($primary, '#FFFFFF', 0.55),
            '--b-400' => self::mix($primary, '#FFFFFF', 0.25),
            '--b-500' => $primary,
            '--b-600' => $p['primaryDark'],
            '--b-700' => self::mix($p['primaryDark'], '#000000', 0.2),
            '--b-800' => self::mix($p['primaryDark'], '#000000', 0.4),
            '--b-900' => $p['heroInk'],
            '--b-soft' => $p['primarySoft'],
            '--ac-50' => self::mix($p['accent'], '#FFFFFF', 0.92),
            '--ac-100' => self::mix($p['accent'], '#FFFFFF', 0.82),
            '--ac-500' => $p['accent'],
            '--ac-600' => $p['accentDark'],
            '--sb' => $p['searchBorder'],
            '--qb' => $p['quickTagBg'],
            '--qi' => $p['quickTagInk'],
            '--cta' => $p['ctaLight'],
        ];

        $out = [];
        foreach ($vars as $name => $hex) {
            $out[] = $name.':'.self::triplet($hex);
        }
        $out[] = '--wash-top:'.$p['pageWash'][0];
        $out[] = '--wash-bottom:'.$p['pageWash'][1];
        $out[] = '--svc-a:'.$p['servicesTile'][0];
        $out[] = '--svc-b:'.$p['servicesTile'][1];
        $out[] = '--shop-a:'.$p['shopTile'][0];
        $out[] = '--shop-b:'.$p['shopTile'][1];
        $out[] = '--promo-a:'.$p['promoBanner'][0];
        $out[] = '--promo-b:'.$p['promoBanner'][1];

        return ':root{'.implode(';', $out).'}';
    }

    /** $a moved $t of the way towards $b, as #RRGGBB. */
    public static function mix(string $a, string $b, float $t): string
    {
        [$r1, $g1, $b1] = self::rgb($a);
        [$r2, $g2, $b2] = self::rgb($b);

        return sprintf('#%02X%02X%02X',
            (int) round($r1 + ($r2 - $r1) * $t),
            (int) round($g1 + ($g2 - $g1) * $t),
            (int) round($b1 + ($b2 - $b1) * $t));
    }

    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    private static function triplet(string $hex): string
    {
        return implode(' ', self::rgb($hex));
    }
}
