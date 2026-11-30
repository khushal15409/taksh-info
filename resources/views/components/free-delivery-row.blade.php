{{-- "Delivery: FREE", unless the bill has a delivery charge of its own or delivery still needs an address. --}}
@props(['bill', 'label', 'free', 'pending' => ''])
@if (($bill['delivery_by_address'] ?? null) === 'needs_address')
    <div class="flex justify-between gap-3 text-gray-600"><span>{{ $label }}</span><span class="font-bold text-gray-700 text-right">{{ $pending }}</span></div>
@elseif (! collect($bill['charges'] ?? [])->contains('type', \App\Helpers\DeliveryCharge::TYPE))
    <div class="flex justify-between text-gray-600"><span>{{ $label }}</span><span class="font-bold text-emerald-600 uppercase">{{ $free }}</span></div>
@endif
