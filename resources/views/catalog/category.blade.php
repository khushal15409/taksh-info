{{-- The app's category products screen, also "All products" (/products, $category null): a strip of every parent category (the open one
     highlighted), the open parent's sub-category chips ("All in <parent>" + children), then the products 3 per row on a phone. --}}
@extends('layouts.app')

@section('title', ($category?->name ?? 'All Products').' | TakshAllInOne')
@section('page', $category ? 'category' : 'products')

@section('content')
<div class="space-y-4">
    <div class="flex items-center gap-3">
        <a href="{{ $category ? route('categories') : route('home') }}" class="w-10 h-10 rounded-full bg-white border border-line flex items-center justify-center shrink-0" aria-label="Back"><i data-lucide="arrow-left" class="w-5 h-5"></i></a>
        <div class="min-w-0">
            <h1 class="text-xl md:text-[22px] font-black text-[#121212] truncate">{{ $category?->name ?? 'All Products' }}</h1>
            <p class="text-xs font-semibold text-ink-muted truncate">
                {{ $products->total() }} {{ $products->total() === 1 ? 'item' : 'items' }}@if ($place) · Delivering to <b class="text-ink-soft">{{ $place }}</b>@endif
            </p>
        </div>
        @if ($quickServiceable)<span class="ml-auto hidden sm:inline-flex items-center gap-1 text-[11px] font-extrabold bg-quick-bg text-quick-ink px-2.5 py-1 rounded-full shrink-0"><i data-lucide="zap" class="w-3.5 h-3.5"></i>30-min delivery available</span>@endif
    </div>

    @if (count($strip))
        <div class="rounded-[18px] p-2.5 md:p-3" style="background:linear-gradient(180deg,var(--wash-top),#fff)">
            <div class="flex gap-2.5 md:gap-3 overflow-x-auto no-scrollbar snap-x" role="tablist" aria-label="Categories">
                @foreach ($strip as $i => $c)
                    @php
                        $on = $parent && $parent->id === $c['id'];
                        [$top, $bottom, $accent] = \App\Helpers\AppTheme::tile($i);
                        $pic = $c['image_url'] ?? $c['icon_url'] ?? null;
                    @endphp
                    <a href="{{ route('category', $c['id']) }}" @if ($on) aria-current="page" @endif class="snap-start shrink-0 w-[74px] md:w-[86px] flex flex-col items-center text-center gap-1.5">
                        <span class="w-[58px] h-[58px] md:w-[66px] md:h-[66px] rounded-full flex items-center justify-center overflow-hidden {{ $on ? 'ring-[2.5px] ring-brand-500 ring-offset-2' : '' }}" style="background:linear-gradient(180deg,{{ $top }},{{ $bottom }})">
                            @if ($pic)<img src="{{ $pic }}" alt="" loading="lazy" class="w-[72%] h-[72%] object-contain">@else<i data-lucide="shopping-basket" class="w-6 h-6" style="color:{{ $accent }}"></i>@endif
                        </span>
                        <span class="text-[11px] md:text-xs leading-tight line-clamp-2 {{ $on ? 'font-black text-brand-600' : 'font-bold text-ink-soft' }}">{{ $c['name'] }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    @if ($parent && $chips->isNotEmpty())
        <div class="flex gap-2 overflow-x-auto no-scrollbar py-0.5" role="tablist" aria-label="Sub-categories">
            @php $chip = fn ($on) => 'whitespace-nowrap px-4 py-2 rounded-full text-xs font-extrabold border transition '.($on ? 'bg-brand-500 text-white border-brand-500' : 'bg-white text-ink-soft border-line hover:border-brand-300'); @endphp
            <a href="{{ route('category', $parent->id) }}" class="{{ $chip($category->id === $parent->id) }}">All in {{ $parent->name }}</a>
            @foreach ($chips as $c)
                <a href="{{ route('category', $c->id) }}" class="{{ $chip($category->id === $c->id) }}">{{ $c->name }}</a>
            @endforeach
        </div>
    @endif

    @if ($products->count())
        <div class="grid grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-2.5 md:gap-3">
            @foreach ($products->items() as $p)<x-product-card :product="$p" compact />@endforeach
        </div>
        <x-pagination :paginator="$products" class="pt-6" />
    @else
        <x-empty-state emoji="📦" title="Nothing here delivers to you yet" text="Try another delivery location from the header, or look at the other categories." cta-label="All categories" :cta-href="route('categories')" />
    @endif
</div>
@endsection
