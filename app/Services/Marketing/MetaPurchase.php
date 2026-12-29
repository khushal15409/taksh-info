<?php

namespace App\Services\Marketing;

use App\Models\BusinessSetting;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Meta Conversions API: the Purchase event of an order, as taksh-admin's MetaConversionsService. Off unless switched on in Settings >
 * Meta SDK; sent after the page has been answered; never throws. The event id "order_<id>" is the same as taksh-admin's, so Meta counts
 * an order once however often it is sent.
 */
class MetaPurchase
{
    private const GRAPH_VERSION = 'v24.0';

    /** @param iterable<Order> $orders */
    public static function later(iterable $orders, bool $cashOnly = false): void
    {
        try {
            $settings = self::settings();
            if (! $settings) {
                return;
            }
            $ids = collect($orders)->pluck('id')->all();
            // a payment webhook is not the customer's own browser
            $request = request();
            $browser = $request->user() ? array_filter(['client_ip_address' => $request->ip(), 'client_user_agent' => $request->userAgent()]) : [];
            dispatch(fn () => self::send($settings, $ids, $cashOnly, $browser))->afterResponse();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** @return array{dataset_id: string, token: string, test_event_code: string}|null null = off or not set up */
    public static function settings(): ?array
    {
        $saved = BusinessSetting::whereIn('key', ['meta_capi_enabled', 'meta_dataset_id', 'meta_capi_token', 'meta_test_event_code', 'meta_updated_at'])->pluck('value', 'key');
        $value = fn (string $key, string $env) => trim((string) $saved->get($key)) ?: trim((string) config('services.meta.'.$env));
        $dataset = $value('meta_dataset_id', 'dataset_id');
        $token = self::decrypt((string) $saved->get('meta_capi_token')) ?: trim((string) config('services.meta.capi_token'));

        // the admin's switch decides once that page has been saved; before that, .env
        $on = $saved->get('meta_updated_at') ? $saved->get('meta_capi_enabled') === '1' : filter_var(config('services.meta.capi_enabled') ?? true, FILTER_VALIDATE_BOOLEAN);

        return $on && $dataset !== '' && $token !== '' ? ['dataset_id' => $dataset, 'token' => $token, 'test_event_code' => $value('meta_test_event_code', 'test_event_code')] : null;
    }

    /** @param list<int> $orderIds */
    private static function send(array $settings, array $orderIds, bool $cashOnly, array $browser): void
    {
        try {
            $events = Order::with('items.productVariant')->whereIn('id', $orderIds)
                ->when($cashOnly, fn ($q) => $q->whereHas('payments', fn ($p) => $p->where('method', 'cod')))
                ->get()->map(fn (Order $order) => self::event($order, $browser))->all();
            if ($events === []) {
                return;
            }
            // the token goes in the body, never in the URL, so it cannot end up in an error log
            $response = Http::acceptJson()->asJson()->timeout(10)->post(
                'https://graph.facebook.com/'.self::GRAPH_VERSION.'/'.rawurlencode($settings['dataset_id']).'/events',
                array_filter(['data' => $events, 'access_token' => $settings['token'], 'test_event_code' => $settings['test_event_code']]),
            );
            if ($response->failed()) {
                Log::warning('Meta Conversions API error', ['status' => $response->status(), 'error' => $response->json('error.message')]);
            }
        } catch (\Throwable $e) {
            Log::warning('Meta Conversions API unreachable', ['error' => class_basename($e)]);
        }
    }

    private static function event(Order $order, array $browser): array
    {
        $user = User::find($order->user_id);
        $email = strtolower(trim((string) $user?->email));
        $mobile = preg_replace('/\D+/', '', (string) $user?->mobile);
        $contents = $order->items->map(fn ($i) => [
            'id' => (string) ($i->productVariant?->product_id ?? $i->product_variant_id), 'quantity' => (int) $i->qty, 'item_price' => round((float) $i->price, 2),
        ])->all();

        return [
            'event_name' => 'Purchase',
            'event_time' => ($order->created_at ?? now())->getTimestamp(),
            'event_id' => 'order_'.$order->id,
            'action_source' => 'website',
            'event_source_url' => route('home'),
            'user_data' => array_filter([
                'external_id' => [hash('sha256', (string) $order->user_id)],
                'ph' => strlen($mobile) >= 10 ? [hash('sha256', '91'.substr($mobile, -10))] : null,
                'em' => filter_var($email, FILTER_VALIDATE_EMAIL) ? [hash('sha256', $email)] : null,
            ]) + $browser,
            'custom_data' => [
                'currency' => 'INR',
                'value' => round((float) $order->grand_total, 2),
                'order_id' => (string) ($order->order_number ?: $order->id),
                'num_items' => array_sum(array_column($contents, 'quantity')),
                'content_type' => 'product',
                'contents' => $contents,
                'content_ids' => array_column($contents, 'id'),
            ],
        ];
    }

    private static function decrypt(string $raw): string
    {
        try {
            return $raw === '' ? '' : Crypt::decryptString($raw);
        } catch (\Throwable) {
            return '';
        }
    }
}
