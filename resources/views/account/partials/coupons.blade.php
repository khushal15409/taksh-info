{{-- My Coupons (the app's Profile > My Coupons): the customer's coupons with their state; a code is used by entering it in the cart. --}}
@php
    $badge = ['active' => 'bg-emerald-100 text-emerald-700', 'upcoming' => 'bg-sky-100 text-sky-700', 'used' => 'bg-gray-100 text-gray-500', 'expired' => 'bg-red-50 text-red-500'];
    $labels = ['active' => 'Active', 'upcoming' => 'Upcoming', 'used' => 'Used', 'expired' => 'Expired'];
@endphp
<div class="flex flex-wrap items-end justify-between gap-3">
    <div><h2 class="text-xl font-extrabold text-gray-900">My Coupons</h2><p class="text-xs text-gray-500 mt-1">{{ $myCoupons['active_count'] }} coupon(s) ready to use. Enter a code in your cart to apply it.</p></div>
    <a href="{{ route('cart') }}" class="sec-link">Go to Cart <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i></a>
</div>
<div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-5">
    @forelse ($myCoupons['coupons'] as $c)
        @php($live = $c['status'] === 'active')
        <div class="relative flex rounded-2xl border {{ $live ? 'border-orange-200 bg-orange-50/40' : 'border-gray-200 bg-gray-50/50 opacity-80' }} overflow-hidden">
            <div class="w-24 shrink-0 flex flex-col items-center justify-center text-center p-3 {{ $live ? 'bg-brand-500 text-white' : 'bg-gray-300 text-white' }}">
                <i data-lucide="ticket-percent" class="w-6 h-6 mb-1"></i>
                <span class="text-sm font-extrabold leading-tight">{{ $c['discount_label'] }}</span>
            </div>
            <div class="flex-1 p-4 space-y-1.5 min-w-0">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-mono font-extrabold text-gray-900 tracking-wider truncate">{{ $c['code'] }}</span>
                    <span class="text-[10px] font-extrabold px-2 py-0.5 rounded-full {{ $badge[$c['status']] }}">{{ $labels[$c['status']] }}</span>
                </div>
                @if ($c['description'])<p class="text-xs text-gray-500 line-clamp-2">{{ $c['description'] }}</p>@endif
                <ul class="text-[11px] text-gray-400 space-y-0.5">
                    @if ($c['min_cart_value'] > 0)<li>Min. cart value @rupee($c['min_cart_value'])</li>@endif
                    @if ($c['max_discount_amount'])<li>Max. discount @rupee($c['max_discount_amount'])</li>@endif
                    @if ($c['status'] === 'upcoming' && $c['start_at'])<li>Starts {{ \Illuminate\Support\Carbon::parse($c['start_at'])->timezone('Asia/Kolkata')->format('j M Y, h:i A') }}</li>@endif
                    @if ($c['end_at'] && in_array($c['status'], ['active', 'upcoming'], true))<li>Valid till {{ \Illuminate\Support\Carbon::parse($c['end_at'])->timezone('Asia/Kolkata')->format('j M Y, h:i A') }}</li>@endif
                    @if ($c['uses_left'] !== null && $live)<li>{{ $c['uses_left'] }} use(s) left</li>@endif
                    @if ($c['is_personal'])<li class="text-brand-600 font-bold">Just for you</li>@endif
                </ul>
                @if ($live)<button type="button" data-copy="{{ $c['code'] }}" class="mt-1 inline-flex items-center gap-1 text-xs font-bold text-brand-600 hover:text-brand-700"><i data-lucide="copy" class="w-3.5 h-3.5"></i>Copy code</button>@endif
            </div>
        </div>
    @empty
        <div class="md:col-span-2"><x-empty-state emoji="🎟️" title="No coupons yet" text="Coupons made for you, and offers for everybody, will appear here." cta-label="Explore Products" :cta-href="route('listing')" /></div>
    @endforelse
</div>
