<?php

namespace App\Services\Common;

use App\Models\BusinessSetting;
use Carbon\Carbon;

/**
 * The delivery tag on a product card ("15 min", "1 day", "3 days"), from the distance between the customer and the seller's shop.
 * Same rules as taksh-admin's App\Helpers\DeliveryEstimate + the tag settings of App\Helpers\HomeMode (Admin > App Dashboard).
 * Distance unknown: the admin's tags.
 */
class DeliveryEstimate
{
    public const LABEL_DEFAULTS = [
        'home_quick_delivery_label' => '30 min',
        'home_standard_before_cutoff_label' => '1 day',
        'home_standard_after_cutoff_label' => '2 days',
    ];

    public const CUTOFF_KEY = 'home_standard_cutoff_hour';

    public const CUTOFF_DEFAULT = 18;

    public const TIMEZONE = 'Asia/Kolkata';

    public const QUICK_PREP_MINUTES = 10;

    public const QUICK_MINUTES_PER_KM = 2;

    public const QUICK_MIN_MINUTES = 10;

    public const QUICK_MAX_MINUTES_DEFAULT = 30;

    /** Standard: [up to km, days before the cut-off]. Farther than the last row: STANDARD_LAST_DAYS. */
    public const STANDARD_DAY_BANDS = [[25, 1], [100, 2], [300, 3], [700, 4], [1500, 5]];

    public const STANDARD_LAST_DAYS = 6;

    private static ?array $settings = null;

    /** @return array{quick:string, standard_before_cutoff:string, standard_after_cutoff:string, cutoff_hour:int} */
    public static function labelSettings(): array
    {
        if (self::$settings !== null) {
            return self::$settings;
        }

        try {
            $saved = BusinessSetting::query()->whereIn('key', [...array_keys(self::LABEL_DEFAULTS), self::CUTOFF_KEY])->pluck('value', 'key')->all();
        } catch (\Throwable) {
            $saved = [];
        }
        $pick = fn (string $key) => trim((string) ($saved[$key] ?? '')) ?: self::LABEL_DEFAULTS[$key];
        $hour = $saved[self::CUTOFF_KEY] ?? null;
        $hour = is_numeric($hour) && (int) $hour >= 0 && (int) $hour <= 23 ? (int) $hour : self::CUTOFF_DEFAULT;

        return self::$settings = [
            'quick' => $pick('home_quick_delivery_label'),
            'standard_before_cutoff' => $pick('home_standard_before_cutoff_label'),
            'standard_after_cutoff' => $pick('home_standard_after_cutoff_label'),
            'cutoff_hour' => $hour,
        ];
    }

    /** Forget the remembered settings (tests). */
    public static function flush(): void
    {
        self::$settings = null;
    }

    /** @return array{quick:string, standard:string} the tags shown right now */
    public static function deliveryLabels(?\DateTimeInterface $now = null): array
    {
        $s = self::labelSettings();

        return [
            'quick' => self::badgeText($s['quick'], 'home_quick_delivery_label'),
            'standard' => self::isBeforeCutoff($now)
                ? self::badgeText($s['standard_before_cutoff'], 'home_standard_before_cutoff_label')
                : self::badgeText($s['standard_after_cutoff'], 'home_standard_after_cutoff_label'),
        ];
    }

    /** Only the time ("30 min", "1 day"): "Delivery in 1 day" -> "1 day"; a text without a number -> the default. */
    public static function badgeText(?string $text, string $defaultKey): string
    {
        $short = preg_replace('/\b(delivery|delivered|deliver|in|within|by|quick|express|standard)\b/iu', ' ', (string) $text);
        $short = trim(preg_replace('/\s+/u', ' ', (string) $short), " \t\n\r\0\x0B:-–,.");

        return $short === '' || ! preg_match('/\d/u', $short) ? self::LABEL_DEFAULTS[$defaultKey] : $short;
    }

    public static function isBeforeCutoff(?\DateTimeInterface $now = null): bool
    {
        $now = Carbon::instance($now ?? new \DateTimeImmutable)->setTimezone(self::TIMEZONE);

        return $now->hour < self::labelSettings()['cutoff_hour'];
    }

    /** @param  float|null  $km  customer to shop, null when not known */
    public static function label(bool $isQuick, ?float $km, ?\DateTimeInterface $now = null): string
    {
        $fallback = self::deliveryLabels($now)[$isQuick ? 'quick' : 'standard'];

        if ($km === null || ! is_finite($km) || $km < 0) {
            return $fallback;
        }
        if ($isQuick) {
            return self::quickMinutes($km).' min';
        }

        $days = self::standardDays($km, self::isBeforeCutoff($now));

        return $days === 1 ? '1 day' : $days.' days';
    }

    public static function quickMinutes(float $km, ?int $maxMinutes = null): int
    {
        $max = $maxMinutes ?? self::quickMaxMinutes();
        $minutes = (int) (ceil((self::QUICK_PREP_MINUTES + $km * self::QUICK_MINUTES_PER_KM) / 5) * 5);

        return max(self::QUICK_MIN_MINUTES, min($max, $minutes));
    }

    public static function standardDays(float $km, bool $beforeCutoff = true): int
    {
        $days = self::STANDARD_LAST_DAYS;
        foreach (self::STANDARD_DAY_BANDS as [$upTo, $bandDays]) {
            if ($km <= $upTo) {
                $days = $bandDays;
                break;
            }
        }

        return $beforeCutoff ? $days : $days + 1;
    }

    public static function quickMaxMinutes(): int
    {
        $tag = self::deliveryLabels()['quick'];

        if (preg_match('/(\d+)\s*(min|mins|minute|minutes)\b/iu', $tag, $m) && (int) $m[1] >= self::QUICK_MIN_MINUTES) {
            return (int) $m[1];
        }
        if (preg_match('/(\d+)\s*(h|hr|hrs|hour|hours)\b/iu', $tag, $m) && (int) $m[1] > 0) {
            return (int) $m[1] * 60;
        }

        return self::QUICK_MAX_MINUTES_DEFAULT;
    }
}
