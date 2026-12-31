<?php

namespace App\Helpers;

use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;

/**
 * Sends the right email for something that happened. Pass the template key and
 * the id; the address and the wording are looked up here.
 *
 *   AppMail::order('order_delivered', $orderId);
 *   AppMail::vendor('vendor_approved', $vendorId);
 *   AppMail::withdrawal('withdrawal_paid', $requestId);
 *
 * An email goes out after the database change is saved and the page has been
 * answered, so nobody waits for it. Someone without an email is skipped, and a
 * problem is only logged. Admin switches each email on or off in Email Templates.
 *
 * The same file is in taksh-admin, taksh-vendor, taksh-logistic and taksh-info -
 * only the two connection names below differ. What triggers an email in an app
 * is listed in its MailEvents.
 */
class AppMail
{
    /** Connection of the admin database in this app (null = the default connection). */
    private const ADMIN_DB = null;

    /** Connection of the logistic database in this app (null = the default connection). */
    private const LOGISTIC_DB = 'logistic';

    /** Products waiting to share one email: key => product ids. */
    private static array $products = [];

    /* ----- Orders ----- */

    /** A checkout is done. Online orders wait for the payment, see orderPaid(). */
    public static function orderPlaced(int $orderId): void
    {
        self::order('order_placed', $orderId);
        self::order('vendor_new_order', $orderId);
    }

    public static function orderPaid(int $orderId): void
    {
        self::order('payment_received', $orderId);
        self::order('vendor_new_order', $orderId);
    }

    /** The shop is not told about an order it turned down itself. */
    public static function orderCancelled(int $orderId, bool $byShop = false): void
    {
        self::order('order_cancelled', $orderId);
        if (! $byShop) {
            self::order('vendor_order_cancelled', $orderId);
        }
    }

    /** Keys starting with vendor_ go to the shop, the others to the customer. Once per order. */
    public static function order(string $key, int $orderId): void
    {
        self::later(function () use ($key, $orderId) {
            $order = self::admin('orders as o')
                ->leftJoin('users as u', 'u.id', '=', 'o.user_id')
                ->leftJoin('vendors as v', 'v.id', '=', 'o.vendor_id')
                ->where('o.id', $orderId)
                ->first(['o.*', 'u.name as customer_name', 'u.email as customer_email', 'v.email as vendor_email', 'v.shop_name', 'v.vendor_name']);

            // An online order nobody paid for is not an order yet.
            $real = $order && self::admin('payments')->where('order_id', $orderId)
                ->where(fn ($q) => $q->where('gateway', 'cod')->orWhereIn('status', ['paid', 'success', 'refunded']))->exists();
            if (! $real) {
                return;
            }

            $toShop = str_starts_with($key, 'vendor_');
            $items = self::admin('order_items')->where('order_id', $orderId)->get();
            $total = $toShop ? $items->sum(fn ($i) => $i->price * $i->qty) : $order->grand_total;

            EmailTemplate::send($key, $toShop ? $order->vendor_email : $order->customer_email, [
                'name' => self::name($order->customer_name),
                'shop' => $order->shop_name ?: ($order->vendor_name ?: 'Taksh'),
                'order_number' => $order->order_number,
                'order_date' => \Carbon\Carbon::parse($order->created_at)->format('d M Y, h:i A'),
                'total' => self::money($total),
                'items' => self::itemsTable($items, $order, $toShop, (float) $total),
            ], 'order:'.$orderId);
        });
    }

    /* ----- Customers and returns ----- */

    public static function customer(string $key, int $userId): void
    {
        self::later(function () use ($key, $userId) {
            $user = self::admin('users')->where('id', $userId)->first(['name', 'email']);
            if ($user) {
                EmailTemplate::send($key, $user->email, ['name' => self::name($user->name)], 'customer:'.$userId);
            }
        });
    }

    /** Keys starting with vendor_ go to the shop, the others to the customer. */
    public static function productReturn(string $key, int $returnId): void
    {
        self::later(function () use ($key, $returnId) {
            $return = self::admin('returns as r')
                ->leftJoin('users as u', 'u.id', '=', 'r.customer_id')
                ->leftJoin('vendors as v', 'v.id', '=', 'r.vendor_id')
                ->leftJoin('orders as o', 'o.id', '=', 'r.order_id')
                ->leftJoin('products as p', 'p.id', '=', 'r.product_id')
                ->where('r.id', $returnId)
                ->first(['r.reason', 'r.rejection_reason', 'u.name', 'u.email', 'v.email as vendor_email', 'v.shop_name', 'o.order_number', 'p.name as product']);
            if (! $return) {
                return;
            }

            EmailTemplate::send($key, str_starts_with($key, 'vendor_') ? $return->vendor_email : $return->email, [
                'name' => self::name($return->name),
                'shop' => $return->shop_name ?: 'there',
                'product' => $return->product ?: 'your item',
                'order_number' => $return->order_number,
                'reason' => str_replace('_', ' ', (string) $return->reason) ?: 'not given',
                'rejection_reason' => $return->rejection_reason ?: 'not given',
            ], 'return:'.$returnId);
        });
    }

    /** A home service booking. */
    public static function booking(string $key, int $bookingId): void
    {
        self::later(function () use ($key, $bookingId) {
            $booking = self::admin('service_marketplace_bookings as b')->join('users as u', 'u.id', '=', 'b.user_id')
                ->where('b.id', $bookingId)->first(['b.booking_number', 'b.service_charge', 'u.name', 'u.email']);
            if ($booking) {
                EmailTemplate::send($key, $booking->email, [
                    'name' => self::name($booking->name),
                    'booking_number' => $booking->booking_number,
                    'total' => self::money($booking->service_charge),
                ], 'booking:'.$bookingId);
            }
        });
    }

    /* ----- Vendors ----- */

    public static function vendor(string $key, int $vendorId): void
    {
        self::later(function () use ($key, $vendorId) {
            if ($vendor = self::shop($vendorId)) {
                EmailTemplate::send($key, $vendor->email, [
                    'name' => self::name($vendor->owner_name ?: $vendor->vendor_name),
                    'shop' => $vendor->shop,
                    'mobile' => $vendor->mobile_number,
                ]);
            }
        });
    }

    /** Products approved or rejected together share one email per shop. */
    public static function product(string $key, int $productId): void
    {
        self::$products[$key][] = $productId;
        if (count(self::$products[$key]) > 1) {
            return;   // the first one already has the email waiting
        }

        self::later(function () use ($key) {
            $ids = self::$products[$key] ?? [];
            self::$products[$key] = [];
            $reasons = self::admin('product_rejections')->whereIn('product_id', $ids)->orderBy('id')->pluck('rejection_reason', 'product_id');

            foreach (self::admin('products')->whereIn('id', $ids)->get(['id', 'name', 'vendor_id'])->groupBy('vendor_id') as $vendorId => $products) {
                if (! $vendor = self::shop((int) $vendorId)) {
                    continue;
                }
                $lines = $products->map(fn ($p) => '<li style="margin:0 0 6px;"><strong>'.e($p->name).'</strong>'
                    .($key === 'product_rejected' && isset($reasons[$p->id]) ? '<br>Reason: '.e($reasons[$p->id]) : '').'</li>');

                EmailTemplate::send($key, $vendor->email, [
                    'shop' => $vendor->shop,
                    'products' => new HtmlString('<ul style="margin:0 0 14px;padding-left:20px;">'.$lines->implode('').'</ul>'),
                ]);
            }
        });
    }

    public static function ticket(string $key, int $ticketId, string $message = ''): void
    {
        self::later(function () use ($key, $ticketId, $message) {
            $ticket = self::admin('support_tickets')->where('id', $ticketId)->first(['id', 'vendor_id', 'subject']);
            if ($ticket && $vendor = self::shop((int) $ticket->vendor_id)) {
                EmailTemplate::send($key, $vendor->email, [
                    'shop' => $vendor->shop, 'ticket_id' => $ticket->id, 'ticket_subject' => $ticket->subject, 'message' => $message,
                ]);
            }
        });
    }

    /* ----- Withdrawals: a vendor or a logistic user ----- */

    public static function withdrawal(string $key, int $requestId): void
    {
        self::later(function () use ($key, $requestId) {
            $request = self::admin('vendor_logistic_wallet_requests')->where('id', $requestId)->first();
            if (! $request) {
                return;
            }

            $payout = self::admin('withdrawal_payouts')->where('wallet_request_id', $requestId)->orderByDesc('id')->first();
            // Paid or failed straight away: that email says it all.
            if ($key === 'withdrawal_accepted' && $payout?->status !== 'processing') {
                return;
            }

            $email = $request->is_vendor
                ? self::admin('vendors')->where('user_id', $request->user_id)->value('email')
                : DB::connection(self::LOGISTIC_DB)->table('users')->where('id', $request->user_id)->value('email');
            $account = $payout?->upi ?: ($payout?->account_number ? trim($payout->bank_name.' account ending '.substr($payout->account_number, -4)) : 'your account');

            EmailTemplate::send($key, $email, [
                'name' => self::name($request->user_name),
                'request_id' => $request->id,
                'amount' => self::money($request->amount),
                'account' => $account,
                'transaction_id' => $payout?->transaction_id ?: 'not available yet',
                'payment_details' => self::paymentTable($payout),
                'rejection_reason' => $request->rejection_reason ?: 'not given',
            ]);
        });
    }

    /* ----- Logistic, delivery partners and service providers ----- */

    /** $userId is users.id in the logistic database. */
    public static function logisticUser(string $key, int $userId): void
    {
        self::later(function () use ($key, $userId) {
            self::person($key, DB::connection(self::LOGISTIC_DB)->table('users')->where('id', $userId)->first(['name', 'email', 'mobile']), 'logistic:'.$userId);
        });
    }

    public static function deliveryMan(string $key, int $deliveryManId): void
    {
        self::later(function () use ($key, $deliveryManId) {
            self::person($key, self::admin('delivery_men')->where('id', $deliveryManId)->first(['name', 'email', 'mobile_number as mobile']));
        });
    }

    public static function serviceProvider(string $key, int $providerId): void
    {
        self::later(function () use ($key, $providerId) {
            self::person($key, self::admin('service_providers as s')->join('users as u', 'u.id', '=', 's.user_id')
                ->where('s.id', $providerId)->first(['u.name', 'u.email', 'u.mobile', 's.rejection_reason']));
        });
    }

    /* ----- Shared parts ----- */

    /** Run after the change is saved and the page is answered (straight away in a command). Never throws. */
    private static function later(Closure $work): void
    {
        $run = function () use ($work) {
            try {
                $work();
            } catch (\Throwable $e) {
                Log::error('Email could not be prepared', ['error' => $e->getMessage()]);
            }
        };

        DB::connection(self::ADMIN_DB)->afterCommit(
            fn () => app()->runningInConsole() ? $run() : app()->terminating($run)
        );
    }

    private static function person(string $key, ?object $person, ?string $reference = null): void
    {
        if ($person) {
            EmailTemplate::send($key, $person->email, [
                'name' => self::name($person->name),
                'mobile' => $person->mobile,
                'rejection_reason' => $person->rejection_reason ?? 'not given',
            ], $reference);
        }
    }

    private static function shop(int $vendorId): ?object
    {
        $vendor = self::admin('vendors')->where('id', $vendorId)->first(['email', 'shop_name', 'vendor_name', 'owner_name', 'mobile_number']);
        if ($vendor) {
            $vendor->shop = $vendor->shop_name ?: ($vendor->vendor_name ?: 'there');
        }

        return $vendor;
    }

    /** The {items} table: products, then fees and discount for a customer, then the total. */
    private static function itemsTable(Collection $items, object $order, bool $toShop, float $total): HtmlString
    {
        $rows = $items->map(fn ($i) => self::tableRow(e($i->product_name ?: 'Item').' &times; '.(int) $i->qty,
            ($toShop ? $i->price : ($i->customer_price ?: $i->price)) * $i->qty))->implode('');

        if (! $toShop) {
            $fees = (float) $order->platform_fee + (float) $order->quick_delivery_fee;
            $rows .= $fees > 0 ? self::tableRow('Fees', $fees) : '';
            $rows .= $order->discount_total > 0 ? self::tableRow('Discount', -(float) $order->discount_total) : '';
        }

        return self::table($rows, 'Total', $total);
    }

    /** The {payment_details} table: what was asked, what was held back and what reached the bank. Empty when all of it was sent. */
    private static function paymentTable(?object $payout): HtmlString
    {
        $tds = (float) ($payout->tds_amount ?? 0);
        $adjustment = (float) ($payout->adjustment ?? 0);
        if ($tds == 0 && $adjustment == 0) {
            return new HtmlString('');
        }

        $rows = self::tableRow('Amount asked', (float) $payout->requested_amount);
        $rows .= $tds > 0 ? self::tableRow('TDS ('.(float) $payout->tds_percent.'%)', -$tds) : '';
        $rows .= $adjustment != 0 ? self::tableRow(e($payout->adjustment_reason ?: 'Adjustment'), $adjustment) : '';

        return self::table($rows, 'Amount sent to you', (float) $payout->paid_amount);
    }

    private static function table(string $rows, string $totalLabel, float $total): HtmlString
    {
        return new HtmlString('<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:6px 0 18px;">'
            .$rows.self::tableRow($totalLabel, $total, 'font-weight:700;border-bottom:0;').'</table>');
    }

    private static function tableRow(string $label, float $amount, string $style = ''): string
    {
        $cell = 'padding:10px 0;border-bottom:1px solid #eceff4;font-size:14px;'.$style;

        return '<tr><td style="'.$cell.'">'.$label.'</td><td align="right" style="'.$cell.'white-space:nowrap;">'.self::money($amount).'</td></tr>';
    }

    private static function money($amount): string
    {
        return ((float) $amount < 0 ? '-' : '').'₹'.number_format(abs((float) $amount), 2);
    }

    /** "User 98..." is the name an account starts with, not somebody's name. */
    private static function name(?string $name): string
    {
        $name = trim((string) $name);

        return $name === '' || preg_match('/^User \d+$/', $name) ? 'there' : $name;
    }

    private static function admin(string $table)
    {
        return DB::connection(self::ADMIN_DB)->table($table);
    }
}
