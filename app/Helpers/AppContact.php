<?php

namespace App\Helpers;

use App\Models\BusinessSetting;
use Illuminate\Support\Facades\Cache;

/**
 * Where customers reach Taksh: what the admin saved on System > App Contact & Support (the app shows the same), else config/taksh.php.
 * Kept for 5 minutes; a database problem gives the config values.
 */
class AppContact
{
    /** name => [business_settings key, config/taksh.php key (null = nothing is shown until the admin fills it in)] */
    private const FIELDS = [
        'email' => ['app_contact_email', 'support_email'],
        'phone' => ['app_contact_phone', 'support_phone'],
        'chat' => ['app_contact_chat_number', 'live_chat_whatsapp'],
        'address' => ['app_contact_address', 'support_address'],
        'hours' => ['app_contact_hours', null],
        'facebook' => ['app_contact_facebook', null],
        'instagram' => ['app_contact_instagram', null],
    ];

    public static function get(string $name): string
    {
        [$key, $fallback] = self::FIELDS[$name];
        $value = trim((string) (self::saved()[$key] ?? ''));
        if ($value === '') {
            return $fallback ? (string) config("taksh.$fallback") : '';
        }

        return match ($name) {
            'phone' => self::readable($value),
            'chat' => strlen($digits = ltrim(preg_replace('/\D+/', '', $value), '0')) === 10 ? '91'.$digits : $digits,
            'facebook', 'instagram' => preg_match('#^https?://#i', $value) ? $value : '',
            default => $value,
        };
    }

    /** 8982893690 -> +91 89828 93690 */
    private static function readable(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);

        return preg_match('/^(?:91|0)?(\d{5})(\d{5})$/', $digits, $m) ? "+91 {$m[1]} {$m[2]}" : $phone;
    }

    private static function saved(): array
    {
        try {
            return Cache::remember('app_contact:values', 300, fn () => BusinessSetting::whereIn('key', array_column(self::FIELDS, 0))->pluck('value', 'key')->all());
        } catch (\Throwable) {
            return [];
        }
    }
}
