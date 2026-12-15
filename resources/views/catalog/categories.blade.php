{{-- The app's Categories tab: Services / Shops hero tiles, "Shop by Category" with a search box (matches a parent or a sub-category name;
     a matching sub-category opens its parent with that sub-category picked), and the category grid - colour-rotated tiles with the item count. --}}
@extends('layouts.app')

@section('title', 'Categories | TakshAllInOne')
@section('page', 'categories')

@section('content')
<div class="space-y-5">
    <div class="flex items-center justify-between gap-3">
        <h1 class="text-[22px] font-black text-[#121212]">Categories</h1>
        <button type="button" data-focus="#cat-search" class="w-10 h-10 rounded-full bg-white border border-line flex items-center justify-center text-[#121212]" aria-label="Search categories"><i data-lucide="search" class="w-5 h-5"></i></button>
    </div>

    {{-- hero tiles: Services and Shops --}}
    <div class="grid grid-cols-2 gap-3 md:gap-4">
        <a href="{{ route('services') }}" class="relative overflow-hidden rounded-[18px] p-3.5 md:p-5 min-h-[150px] md:min-h-[190px] flex flex-col" style="background:linear-gradient(135deg,var(--svc-a),var(--svc-b))">
            <span class="relative z-10 text-lg md:text-2xl font-black text-brand-900">Services</span>
            <span class="relative z-10 text-[11px] md:text-sm font-bold text-ink-soft mt-1 max-w-[60%] md:max-w-[55%] leading-snug">Book trusted professionals at your home</span>
            <span class="relative z-10 mt-auto w-8 h-8 md:w-9 md:h-9 rounded-full bg-brand-600 text-white flex items-center justify-center"><i data-lucide="arrow-right" class="w-4 h-4"></i></span>
            <img src="{{ asset('assets/img/app/services_hero.png') }}" alt="" class="absolute right-0 bottom-0 h-[58%] md:h-[80%] max-w-[46%] md:max-w-[50%] object-contain object-right-bottom pointer-events-none">
        </a>
        <a href="{{ route('shops') }}" class="relative overflow-hidden rounded-[18px] p-3.5 md:p-5 min-h-[150px] md:min-h-[190px] flex flex-col" style="background:linear-gradient(135deg,var(--shop-a),var(--shop-b))">
            <span class="relative z-10 text-lg md:text-2xl font-black text-accent-600">Shops</span>
            <span class="relative z-10 text-[11px] md:text-sm font-bold text-ink-soft mt-1 max-w-[60%] md:max-w-[55%] leading-snug">Groceries, daily essentials &amp; more at great prices</span>
            <span class="relative z-10 mt-auto w-8 h-8 md:w-9 md:h-9 rounded-full bg-accent-500 text-white flex items-center justify-center"><i data-lucide="arrow-right" class="w-4 h-4"></i></span>
            <img src="{{ asset('assets/img/app/shop_hero.png') }}" alt="" class="absolute right-0 bottom-0 h-[58%] md:h-[80%] max-w-[46%] md:max-w-[50%] object-contain object-right-bottom pointer-events-none">
        </a>
    </div>

    <div class="flex items-center justify-between gap-3">
        <h2 class="text-xl font-black text-[#121212]">Shop by Category</h2>
        @if ($quickServiceable)<span class="inline-flex items-center gap-1 text-[11px] font-extrabold bg-quick-bg text-quick-ink px-2.5 py-1 rounded-full"><i data-lucide="zap" class="w-3.5 h-3.5"></i>30-min delivery available</span>@endif
    </div>

    <label class="flex items-center gap-2 bg-white rounded-full border-[1.6px] border-[rgb(var(--sb))] px-4 h-12">
        <i data-lucide="search" class="w-5 h-5 text-ink-muted shrink-0"></i>
        <input id="cat-search" type="search" placeholder="Search categories..." autocomplete="off" class="flex-1 bg-transparent text-sm font-semibold focus:outline-none placeholder-ink-muted">
    </label>

    @if (count($categories))
        <div id="cat-grid" class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-5 lg:grid-cols-6 gap-2.5 md:gap-3.5">
            @foreach ($categories as $i => $c)
                @php
                    [$top, $bottom, $accent] = \App\Helpers\AppTheme::tile($i);
                    $pic = $c['image_url'] ?? $c['icon_url'] ?? null;
                    $children = collect($c['children'] ?? []);
                    $terms = \Illuminate\Support\Str::lower($c['name'].'|'.$children->pluck('name')->implode('|'));
                @endphp
                <a href="{{ route('category', $c['id']) }}" data-cat-tile data-terms="{{ $terms }}" data-children='@json($children->map(fn ($ch) => ['n' => \Illuminate\Support\Str::lower($ch['name']), 'u' => route('category', $ch['id'])])->values())' class="group flex flex-col items-center text-center rounded-[18px] px-2 pt-3 pb-2.5 border border-white/70 shadow-[0_5px_14px_rgba(0,0,0,.06)] hover:-translate-y-0.5 transition" style="background:linear-gradient(180deg,{{ $top }},{{ $bottom }})">
                    <span class="w-[62px] h-[62px] md:w-[74px] md:h-[74px] rounded-full bg-white flex items-center justify-center overflow-hidden shadow-sm">
                        @if ($pic)<img src="{{ $pic }}" alt="" loading="lazy" class="w-[80%] h-[80%] object-contain">@else<i data-lucide="shopping-basket" class="w-7 h-7" style="color:{{ $accent }}"></i>@endif
                    </span>
                    <span class="mt-2 text-[12.5px] md:text-sm font-extrabold text-[#121212] leading-tight line-clamp-2 min-h-[2.4em]">{{ $c['name'] }}</span>
                    <span class="mt-1.5 text-[10.5px] font-extrabold px-2 py-0.5 rounded-full bg-white/80" style="color:{{ $accent }}">{{ $c['products_count'] }} {{ $c['products_count'] === 1 ? 'item' : 'items' }}</span>
                </a>
            @endforeach
        </div>
        <p id="cat-none" hidden class="text-center text-sm font-semibold text-ink-muted py-8">No categories match your search.</p>
    @else
        <x-empty-state emoji="📦" title="No categories deliver here yet" text="Try another delivery location from the header." cta-label="All products" :cta-href="route('products')" />
    @endif
</div>
@endsection

@push('scripts')
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
/* Same search as the app: a parent's name or one of its sub-categories' names; a sub-category match opens that sub-category. */
ready(() => {
    const input = qs("#cat-search"), tiles = [...document.querySelectorAll("[data-cat-tile]")], none = qs("#cat-none");
    document.querySelector("[data-focus]")?.addEventListener("click", () => input?.focus());
    if (!input) return;
    tiles.forEach(t => t.dataset.href = t.getAttribute("href"));
    input.addEventListener("input", () => {
        const q = input.value.trim().toLowerCase();
        let shown = 0;
        tiles.forEach(t => {
            const children = JSON.parse(t.dataset.children || "[]");
            const parentHit = !q || t.dataset.terms.split("|")[0].includes(q);
            const child = q && !parentHit ? children.find(c => c.n.includes(q)) : null;
            const show = parentHit || !!child;
            t.hidden = !show;
            t.setAttribute("href", child ? child.u : t.dataset.href);
            if (show) shown++;
        });
        if (none) none.hidden = shown > 0;
    });
});
</script>
@endpush
