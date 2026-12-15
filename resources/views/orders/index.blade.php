{{-- My Orders (/orders): the app's Orders tab - header with the order count, delivery type / status / date filters, and one card per order
     (number, date, status, items, address, delivery type, total, "Pay now" on an unpaid online order). --}}
@extends('layouts.app')
@section('title', 'My Orders | TakshAllInOne')
@section('page', 'orders')

@php
    use App\Http\Controllers\Web\Orders\OrdersListPageController;
    use Illuminate\Support\Carbon;

    $modes = ['' => 'All Delivery Types', 'standard' => 'Standard Delivery', 'quick' => 'Quick Delivery'];
    $statuses = ['' => 'All Statuses', 'ready_for_dispatch' => 'Processing', 'pending' => 'Pending'];
    $day = $filters->from !== '' && $filters->from === $filters->to ? $filters->from : '';
@endphp

@section('content')
{{-- opened from the profile menu: a signed-in customer sees it next to the account sidebar (My Orders picked) --}}
<div class="{{ $guest ? '' : 'grid grid-cols-1 lg:grid-cols-4 gap-8' }}">
@unless ($guest)
    <div class="hidden lg:block">@include('account.partials.sidebar', ['user' => auth()->user(), 'tab' => 'orders'])</div>
@endunless
<div class="{{ $guest ? 'max-w-3xl mx-auto' : 'lg:col-span-3 max-w-3xl w-full' }}">
    <div class="flex items-center gap-3 mb-4">
        <div class="flex-1 min-w-0">
            <h1 class="text-[22px] font-black text-[#121212] leading-tight">My Orders</h1>
            <p class="text-sm font-semibold text-ink-muted">Track and manage your orders</p>
        </div>
        @if ($orders)
            <span class="shrink-0 bg-brand-soft text-brand-600 text-xs font-extrabold px-3 py-1.5 rounded-full">{{ $orders->total() }} {{ $orders->total() === 1 ? 'order' : 'orders' }}</span>
        @endif
    </div>

    @if ($guest)
        <x-empty-state emoji="🔐" title="Login to see your orders" text="Track, pay and manage all your orders in one place." cta-label="Login / Sign up" :cta-href="route('login', ['next' => '/orders'])" />
    @else
        <form method="POST" action="{{ route('orders') }}" data-change-submit class="flex items-center gap-2 mb-4">
            @csrf
            <select name="mode" aria-label="Delivery type" class="field !rounded-full !py-2.5 !text-[13px] !font-bold !bg-white flex-1 min-w-0">
                @foreach ($modes as $v => $l)<option value="{{ $v }}" @selected($filters->mode === $v)>{{ $l }}</option>@endforeach
            </select>
            <select name="status" aria-label="Status" class="field !rounded-full !py-2.5 !text-[13px] !font-bold !bg-white flex-1 min-w-0">
                @foreach ($statuses as $v => $l)<option value="{{ $v }}" @selected($filters->status === $v)>{{ $l }}</option>@endforeach
            </select>
            <label class="relative shrink-0 w-11 h-11 rounded-full border {{ $day ? 'bg-brand-500 border-brand-500 text-white' : 'bg-white border-line text-brand-500' }} flex items-center justify-center cursor-pointer" title="Filter by date">
                <i data-lucide="calendar-days" class="w-5 h-5 pointer-events-none"></i>
                <input type="date" name="date" value="{{ $day }}" max="{{ now()->toDateString() }}" class="absolute inset-0 opacity-0 cursor-pointer" aria-label="Order date">
            </label>
            <noscript><button class="bg-brand-500 text-white font-bold px-4 py-2.5 rounded-full text-sm">Filter</button></noscript>
        </form>
        @if ($filters->any())
            <div class="flex items-center gap-2 -mt-2 mb-3 text-xs font-bold">
                @if ($day)<span class="bg-brand-soft text-brand-600 px-3 py-1 rounded-full">{{ Carbon::parse($day)->format('M j, Y') }}</span>@endif
                <a href="{{ route('orders') }}" class="text-brand-600 hover:underline">Clear filters</a>
            </div>
        @endif

        <div class="space-y-2.5">
            @forelse ($orders as $o)
                @php
                    $items = $o['items'] ?? [];
                    $addr = $o['address'] ?? null;
                    $addrText = $addr ? collect([$addr['address_line_1'] ?? null, $addr['address_line_2'] ?? null, $addr['landmark'] ?? null, $addr['pincode'] ?? null])->filter()->implode(', ') : '';
                    $quick = (bool) $o['is_quick'];
                @endphp
                <article class="bg-white rounded-2xl border border-line overflow-hidden shadow-[0_6px_18px_rgba(0,0,0,.08),0_1px_6px_rgb(var(--b-500)/.04)]">
                    <a href="{{ route('tracking', ['id' => $o['id']]) }}" class="block">
                        <div class="flex items-center gap-3 p-3">
                            <span class="w-10 h-10 rounded-xl bg-brand-soft text-brand-500 flex items-center justify-center shrink-0"><i data-lucide="receipt-text" class="w-5 h-5"></i></span>
                            <div class="flex-1 min-w-0">
                                <div class="text-[15px] font-black text-[#121212] truncate">#ORD-{{ $o['order_number'] }}</div>
                                <div class="flex items-center gap-1 text-xs font-semibold text-ink-muted"><i data-lucide="calendar" class="w-3 h-3"></i> Placed on {{ $o['created_at'] ? Carbon::parse($o['created_at'])->format('M j, Y') : '' }}</div>
                            </div>
                            <x-status-badge :status="$o['order_status']" :label="$o['order_status'] === 'ready_for_dispatch' ? 'Processing' : null" class="!text-[10.5px] !px-2.5 !py-1" />
                        </div>
                        <div class="border-t border-line px-3 py-2.5 space-y-2">
                            @if (count($items) === 1)
                                @php $it = $items[0]; @endphp
                                <div class="flex items-center gap-3">
                                    <span class="w-[58px] h-[58px] p-1 rounded-[14px] bg-[#F6F8F6] border border-line shrink-0 flex items-center justify-center overflow-hidden">
                                        @if (! empty($it['image_url']))<img src="{{ $it['image_url'] }}" alt="" loading="lazy" class="w-full h-full object-contain rounded-lg">@else<i data-lucide="package" class="w-6 h-6 text-ink-muted"></i>@endif
                                    </span>
                                    <div class="flex-1 min-w-0">
                                        <div class="text-sm font-extrabold text-[#121212] line-clamp-2">{{ $it['product_name'] ?? 'Item' }}</div>
                                        <div class="text-xs font-semibold text-ink-muted">Qty: {{ $it['qty'] }}</div>
                                    </div>
                                    <div class="text-sm font-extrabold text-ink-soft whitespace-nowrap">₹{{ rtrim(rtrim(number_format((float) $it['price'], 2, '.', ''), '0'), '.') }} × {{ $it['qty'] }}</div>
                                </div>
                            @elseif (count($items) > 1)
                                <div class="flex items-center gap-2">
                                    @foreach (array_slice($items, 0, 3) as $it)
                                        <span class="w-[52px] h-[52px] p-1 rounded-[14px] bg-[#F6F8F6] border border-line shrink-0 flex items-center justify-center overflow-hidden">
                                            @if (! empty($it['image_url']))<img src="{{ $it['image_url'] }}" alt="" loading="lazy" class="w-full h-full object-contain rounded-lg">@else<i data-lucide="package" class="w-5 h-5 text-ink-muted"></i>@endif
                                        </span>
                                    @endforeach
                                    @if (count($items) > 3)<span class="w-[52px] h-[52px] rounded-[14px] bg-brand-soft text-brand-600 font-black text-sm flex items-center justify-center">+{{ count($items) - 3 }}</span>@endif
                                    <span class="ml-1 text-sm font-bold text-ink-soft">{{ count($items) }} items</span>
                                </div>
                            @endif
                            @if ($addrText !== '')
                                <div class="flex items-start gap-2 rounded-xl bg-[#F7FAF7] border border-line px-2 py-1.5">
                                    <span class="w-6 h-6 rounded-lg bg-brand-soft text-brand-500 flex items-center justify-center shrink-0"><i data-lucide="map-pin" class="w-3.5 h-3.5"></i></span>
                                    <span class="text-xs font-semibold text-ink-soft line-clamp-2 pt-0.5">{{ $addrText }}</span>
                                </div>
                            @endif
                        </div>
                        <div class="flex items-center gap-2 px-3 py-2.5 bg-[#F9FBF9] border-t border-line">
                            <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[11px] font-extrabold {{ $quick ? 'bg-quick-bg text-quick-ink' : 'bg-[#F1F3F5] text-[#52585E]' }}">
                                <i data-lucide="{{ $quick ? 'zap' : 'truck' }}" class="w-3.5 h-3.5"></i>{{ $quick ? 'Quick Delivery' : 'Standard Delivery' }}
                            </span>
                            <span class="ml-auto text-base font-black text-brand-600">@rupee2($o['grand_total'])</span>
                            <span class="w-7 h-7 rounded-full bg-white border border-line flex items-center justify-center text-brand-500"><i data-lucide="chevron-right" class="w-4 h-4"></i></span>
                        </div>
                    </a>
                    @if (OrdersListPageController::canPayNow($o))
                        <div class="px-3 pb-3 bg-[#F9FBF9]">
                            <a href="{{ route('order.pay', ['order_id' => $o['id']]) }}" class="flex items-center justify-center gap-2 w-full h-10 rounded-xl border-[1.4px] border-brand-500 bg-white text-brand-500 font-extrabold text-[14.5px] hover:bg-brand-50"><i data-lucide="credit-card" class="w-4 h-4"></i> Pay now</a>
                        </div>
                    @endif
                </article>
            @empty
                <x-empty-state emoji="📦" title="No orders found" :text="$filters->any() ? 'Try changing the filters.' : 'Your placed orders will show up here.'" cta-label="Start Shopping" :cta-href="route('products')" />
            @endforelse
        </div>
        <x-pagination :paginator="$orders" class="pt-5" />
    @endif
</div>
</div>
@endsection
