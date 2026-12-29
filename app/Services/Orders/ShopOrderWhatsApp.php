<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Services\Common\DeliveryEstimate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The new order WhatsApp to the shop that got the order and to the copy numbers, as taksh-admin's SendVendorOrderWhatsApp: the approved
 * template with order id, amount, date and shop name, else the fallback template. Sent after the page has been answered, once per order
 * and number, and never in the way of the order. Nothing is sent until APITXT_AUTHKEY and APITXT_PROJECT_REF_ID are set.
 */
class ShopOrderWhatsApp
{
    /** @param iterable<Order> $orders */
    public static function later(iterable $orders): void
    {
        if (! config('services.apitxt.authkey') || ! config('services.whatsapp.project_ref_id')) {
            return;
        }
        $ids = collect($orders)->pluck('id')->all();
        dispatch(function () use ($ids) {
            foreach ($ids as $id) {
                try {
                    app(self::class)->send($id);
                } catch (\Throwable $e) {
                    Log::warning('Shop order WhatsApp failed', ['order_id' => $id, 'error' => $e->getMessage()]);
                }
            }
        })->afterResponse();
    }

    public function send(int $orderId): void
    {
        $order = Order::with('vendor')->find($orderId);
        if (! $order?->vendor) {
            return;   // no shop on this order
        }

        $numbers = collect([$order->vendor->mobile_number, ...config('services.whatsapp.copy_numbers')])->map(self::normalize(...))->filter()->unique();
        if ($numbers->isEmpty()) {
            Log::warning('Shop order WhatsApp skipped: no valid mobile', ['order_id' => $order->id]);
        }

        foreach ($numbers as $to) {
            $once = "vendor.whatsapp.once.{$order->id}.{$to}";   // the same key as taksh-admin
            if (! Cache::add($once, 1, now()->addDays(7))) {
                continue;
            }
            $sent = $this->post($to, (string) config('services.whatsapp.template'), self::params($order))
                || $this->post($to, (string) config('services.whatsapp.fallback_template'), []);
            if (! $sent) {
                Cache::forget($once);
                Log::warning('Shop order WhatsApp was not accepted', ['order_id' => $order->id]);
            }
        }
    }

    /** Digits with the country code, or null when it is not a mobile number. */
    public static function normalize(?string $raw): ?string
    {
        $digits = ltrim(preg_replace('/\D+/', '', (string) $raw), '0');
        if (strlen($digits) === 10) {
            $digits = config('services.apitxt.country_code').$digits;
        }

        return preg_match('/^\d{11,15}$/', $digits) ? $digits : null;
    }

    /** The template's variables in its order: order id, amount, date, shop name (WhatsApp refuses an empty one). @return list<string> */
    private static function params(Order $order): array
    {
        $vendor = $order->vendor;

        return array_map(fn ($v) => mb_substr(trim(preg_replace('/\s+/', ' ', (string) $v)) ?: '-', 0, 60), [
            $order->order_number ?: $order->id,
            number_format((float) $order->grand_total, 2),
            ($order->created_at ?? now())->copy()->timezone(DeliveryEstimate::TIMEZONE)->format('d M Y, h:i A'),
            trim((string) $vendor->vendor_name) ?: trim((string) $vendor->owner_name) ?: trim((string) $vendor->shop_name) ?: 'Partner',
        ]);
    }

    /** @param list<string> $params */
    private function post(string $to, string $template, array $params): bool
    {
        if ($template === '') {
            return false;
        }
        try {
            $response = Http::acceptJson()->asJson()->timeout(20)->post(config('services.whatsapp.endpoint'), [
                'authkey' => config('services.apitxt.authkey'),
                'template_name' => $template,
                'project_ref_id' => config('services.whatsapp.project_ref_id'),
                'mobiles' => $to,
            ] + ($params ? ['body_params' => $params] : []));
        } catch (\Throwable) {
            return false;
        }

        // apitxt can answer 200 and still refuse
        $json = (array) $response->json();
        $refused = collect(['status', 'success'])->contains(fn ($k) => array_key_exists($k, $json)
            && in_array(is_string($json[$k]) ? strtolower(trim($json[$k])) : $json[$k], [false, 0, '0', 'false', 'error', 'failed', 'fail', 'failure'], true));

        return $response->successful() && ! $refused && empty($json['error']) && empty($json['errors']);
    }
}
