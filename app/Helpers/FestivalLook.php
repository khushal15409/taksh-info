<?php

namespace App\Helpers;

use App\Models\BusinessSetting;
use App\Services\Common\DeliveryEstimate;
use Illuminate\Support\Facades\Cache;

/**
 * The festival look the admin picks for the app (business_settings.app_festival, Settings > App Theme in taksh-admin): a greeting banner
 * on the home page, a hanging toran under the header and falling or floating animation. Texts, colours and effects are those of
 * taksh-admin's AppFestival; the pictures are the app's. Anything unknown, past its end date or unreadable means no festival look.
 */
class FestivalLook
{
    public const KEY = 'app_festival';

    public const CACHE_KEY = 'app_festival:value';

    /** key => [greeting, message, picture, effect (festival.js), three colours] */
    public const FESTIVALS = [
        'new_year' => ['Happy New Year!', 'Start the year with fresh deals', 'fireworks', 'confetti', ['#312E81', '#7C3AED', '#FBBF24']],
        'lohri' => ['Happy Lohri!', 'Warm wishes and warmer deals', 'bonfire', 'sparks', ['#9A3412', '#EA580C', '#FDE68A']],
        'makar_sankranti' => ['Happy Uttarayan!', 'Kai po che! Fly high with festive offers', 'kites', 'kites', ['#0369A1', '#0EA5E9', '#FACC15']],
        'pongal' => ['Happy Pongal!', 'A sweet harvest of savings', 'pot', 'petals', ['#166534', '#65A30D', '#F59E0B']],
        'republic_day' => ['Happy Republic Day!', 'Celebrate the spirit of India', 'flag', 'tricolour', ['#EA580C', '#1E3A8A', '#15803D']],
        'valentines' => ["Happy Valentine's Day!", 'Gifts for the ones you love', 'hearts', 'hearts', ['#9F1239', '#E11D48', '#FBCFE8']],
        'maha_shivratri' => ['Happy Maha Shivratri!', 'Har Har Mahadev', 'diya', 'stars', ['#1E3A8A', '#3B82F6', '#E0E7FF']],
        'holi' => ['Happy Holi!', 'Colours of joy, deals of the season', 'holi', 'powder', ['#BE185D', '#F59E0B', '#16A34A']],
        'gudi_padwa' => ['Happy Gudi Padwa!', 'A new year, new beginnings', 'marigold', 'petals', ['#C2410C', '#F97316', '#FEF3C7']],
        'baisakhi' => ['Happy Baisakhi!', 'Harvest joy and golden offers', 'wheat', 'confetti', ['#A16207', '#EAB308', '#FEF9C3']],
        'eid' => ['Eid Mubarak!', 'Blessings, joy and festive treats', 'lantern_moon', 'stars', ['#064E3B', '#059669', '#FDE68A']],
        'raksha_bandhan' => ['Happy Raksha Bandhan!', 'Celebrate the bond with perfect gifts', 'rakhi', 'petals', ['#9D174D', '#DB2777', '#FDE68A']],
        'independence_day' => ['Happy Independence Day!', 'Freedom to shop more, save more', 'flag', 'tricolour', ['#EA580C', '#1E3A8A', '#15803D']],
        'janmashtami' => ['Happy Janmashtami!', 'Celebrate with makhan-sweet deals', 'flute', 'stars', ['#1E40AF', '#0EA5E9', '#FACC15']],
        'ganesh_chaturthi' => ['Ganpati Bappa Morya!', 'Festive offers for every celebration', 'marigold', 'petals', ['#C2410C', '#F97316', '#FDE047']],
        'onam' => ['Happy Onam!', 'A feast of offers this Onam', 'marigold', 'petals', ['#166534', '#CA8A04', '#FB923C']],
        'navratri' => ['Happy Navratri!', 'Garba nights, festive deals', 'dandiya', 'confetti', ['#831843', '#DB2777', '#F59E0B']],
        'durga_puja' => ['Shubho Durga Puja!', 'Celebrate with festive offers', 'marigold', 'petals', ['#991B1B', '#DC2626', '#FCD34D']],
        'dussehra' => ['Happy Dussehra!', 'Victory of good, and of great deals', 'fireworks', 'sparks', ['#9A3412', '#F97316', '#FDE68A']],
        'diwali' => ['Happy Diwali!', 'Light up your home with festive offers', 'diya', 'sparks', ['#7C2D12', '#EA580C', '#FCD34D']],
        'guru_nanak_jayanti' => ['Happy Gurpurab!', 'Wishing you peace and happiness', 'diya', 'stars', ['#1E3A8A', '#D97706', '#FEF3C7']],
        'christmas' => ['Merry Christmas!', 'Gifts, joy and jingle deals', 'tree', 'snow', ['#14532D', '#B91C1C', '#F8FAFC']],
    ];

    /** @return array{key: string, greeting: string, message: string, picture: string, effect: string, colors: list<string>, animation: string}|null */
    public static function current(): ?array
    {
        try {
            $saved = json_decode((string) Cache::remember(self::CACHE_KEY, 300, fn () => (string) BusinessSetting::where('key', self::KEY)->value('value')), true);
        } catch (\Throwable) {
            return null;
        }
        $key = is_array($saved) ? (string) ($saved['festival'] ?? '') : '';
        if (! isset(self::FESTIVALS[$key]) || self::isOver($saved['until'] ?? null)) {
            return null;
        }
        [$greeting, $message, $picture, $effect, $colors] = self::FESTIVALS[$key];

        return [
            'key' => $key,
            'greeting' => trim((string) ($saved['greeting'] ?? '')) ?: $greeting,
            'message' => trim((string) ($saved['message'] ?? '')) ?: $message,
            'picture' => asset("assets/img/festival/{$picture}.svg"),
            'effect' => $effect,
            'colors' => $colors,
            'animation' => in_array($saved['animation'] ?? null, ['home', 'off'], true) ? $saved['animation'] : 'everywhere',
        ];
    }

    /** The end date itself is still a festival day (India time). */
    private static function isOver(mixed $until): bool
    {
        return is_string($until) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $until) && now(DeliveryEstimate::TIMEZONE)->toDateString() > $until;
    }
}
