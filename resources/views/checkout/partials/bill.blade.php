{{-- The checkout bill for the chosen address; modules/checkout.js swaps it when another address is picked. --}}
<div id="checkout-bill" data-address="{{ $selectedAddress }}" @isset($cart['delivery_by_address']) data-bill-url="{{ route('checkout.bill') }}" @endisset aria-live="polite" class="space-y-3 text-xs border-t pt-4 border-gray-100 transition">
    <input type="hidden" name="shown_total" value="{{ number_format($cart['total_with_delivery'], 2, '.', '') }}" autocomplete="off">
    <div class="flex justify-between text-gray-600"><span>Item Total</span><span class="font-bold text-gray-900">@rupee2($cart['total'])</span></div>
    <x-free-delivery-row :bill="$cart" label="Delivery Fee" free="FREE" pending="Choose an address" />
    @foreach ($cart['charges'] as $c)
        <div class="flex justify-between {{ $c['is_discount'] ? 'text-emerald-600 font-bold' : 'text-gray-600' }}"><span>{{ $c['label'] }}</span><span>{{ $c['is_discount'] ? '−' : '' }}@rupee2(abs($c['amount']))</span></div>
    @endforeach
    <div class="border-t pt-3 flex justify-between text-base font-extrabold text-gray-900"><span>Grand Total</span><span class="text-brand-600">@rupee2($cart['total_with_delivery'])</span></div>
    @if ($unavailable)<p class="text-[11px] text-red-500 font-semibold">Some items are no longer available. Remove them from your cart to continue.</p>@endif
</div>
