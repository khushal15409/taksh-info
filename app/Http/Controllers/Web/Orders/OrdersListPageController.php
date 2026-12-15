<?php

namespace App\Http\Controllers\Web\Orders;

use App\Http\Controllers\Web\WebController;
use App\Http\Requests\Web\Orders\OrderFilters;
use App\Services\Orders\OrderPageService;
use App\Support\FilterToken;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * "My Orders" (/orders) - the app's Orders tab: delivery type, status and date filters, one card per order
 * (items, address, delivery type, total) and "Pay now" on an unpaid online order. Guests get a login prompt.
 */
class OrdersListPageController extends WebController
{
    public function __construct(private readonly OrderPageService $orders) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = OrderFilters::from($request);

        $orders = null;
        if ($user) {
            $orders = $this->orders->list($user, $filters->toService())
                ->withPath(route('orders'))
                ->appends(FilterToken::pageQuery('orders', $request, []));
        }

        return $this->page('orders.index', ['orders' => $orders, 'filters' => $filters, 'guest' => ! $user]);
    }

    /** Same rule as the app (orders_page.dart _canPayNow): still pending, paid online, and the payment is not settled. */
    public static function canPayNow(array $order): bool
    {
        return strtolower((string) ($order['order_status'] ?? '')) === 'pending'
            && strtolower((string) ($order['payment_method'] ?? '')) === 'online'
            && ! in_array(strtolower((string) ($order['payment_status'] ?? '')), ['paid', 'success', 'refunded'], true);
    }
}
