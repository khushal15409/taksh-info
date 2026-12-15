{{-- The home page, as the app's CommonHomeSections: exactly the admin's sections (App Dashboard, desktop) in their order - the category
     strip, banner carousels in their slots, category cards, product rails / 3-per-row grids / designed sections, services and shops -
     then the fixed marketing blocks. "View All" on a product section and every banner open All Products, as in the app. --}}
@php use App\Support\Presenters\HomeLayout; @endphp
<div class="space-y-[22px]">
    @unless ($home['has_content'])
        <x-empty-state emoji="🛍️" title="Our catalogue is being set up" text="Banners, categories and offers will appear here as soon as they are published. You can already explore the shop." cta-label="Browse products" :cta-href="route('products')" />
    @endunless

    @foreach ($home['flow'] as $block)
        @if ($block['type'] === 'strip')
            <section id="categories-section" aria-label="Categories">
                <div id="categories-grid" class="flex gap-3 md:gap-4 overflow-x-auto no-scrollbar snap-x scroll-smooth py-1">
                    @foreach ($block['categories'] as $c)<x-category-tile :category="$c" :index="$loop->index" />@endforeach
                </div>
            </section>
        @elseif ($block['type'] === 'carousel')
            <section @if (! empty($block['hero'])) id="home-slider" @endif data-carousel class="app-carousel" aria-roledescription="carousel" aria-label="Offers">
                @foreach ($block['banners'] as $b)
                    <a href="{{ route('products') }}" class="hero-slide {{ $loop->first ? 'is-active' : '' }}"><span class="slide-bg"><img src="{{ $b['image_url'] ?? '' }}" alt="{{ $b['title'] ?? 'Offer' }}" @if (! $loop->first || empty($block['hero'])) loading="lazy" @endif></span></a>
                @endforeach
                @if (count($block['banners']) > 1)
                    <div class="hero-dots" role="tablist">@foreach ($block['banners'] as $b)<button type="button" data-slide="{{ $loop->index }}" aria-label="Slide {{ $loop->iteration }}" class="hero-dot {{ $loop->first ? 'is-active' : '' }}"></button>@endforeach</div>
                @endif
            </section>
        @else
            @php
                $section = $block['section'];
                $layout = $block['layout'];
                $items = $section['data'] ?? [];
                $look = HomeLayout::design($section['design'] ?? null);
                $title = $section['key'] !== '' ? $section['key'] : match ($block['kind']) { 'categories' => 'Shop by Category', 'services' => 'Popular Services', 'shops' => 'Recommended Shops', default => 'Products' };
                $viewAll = match ($block['kind']) { 'services' => route('services'), 'shops' => route('shops'), 'categories' => route('categories'), default => route('products') };
                $boxed = $layout === 'designed' && $look['box'] !== '';
            @endphp
            <section class="{{ $boxed ? $look['box'] : '' }}" aria-label="{{ $title }}">
                <div class="flex items-center justify-between gap-3 mb-3">
                    <h2 class="text-lg md:text-xl font-black {{ $boxed ? $look['title'] : 'text-[#121212]' }}">{{ $title }}</h2>
                    @if ($block['kind'] !== 'banners')<a href="{{ $viewAll }}" class="shrink-0 inline-flex items-center gap-0.5 text-sm font-bold {{ $boxed && in_array($section['design'] ?? '', ['premium', 'hot_deals', 'fresh_picks'], true) ? 'text-white' : 'text-brand-500' }} hover:underline">View All <i data-lucide="chevron-right" class="w-4 h-4"></i></a>@endif
                </div>

                @switch ($layout)
                    @case('services')
                        <div class="flex gap-2.5 md:gap-3 overflow-x-auto no-scrollbar snap-x py-1">
                            @foreach ($section['services'] as $s)
                                <a href="{{ ($s['service_charge'] ?? 0) > 0 ? route('services.book', $s['id']) : route('services') }}" class="snap-start shrink-0 w-[156px] md:w-[180px] bg-white rounded-2xl border border-line shadow-card overflow-hidden flex flex-col hover:-translate-y-0.5 transition">
                                    <span class="block h-[104px] md:h-[116px] bg-[#F6F8F6] overflow-hidden">@if (! empty($s['image']))<img src="{{ $s['image'] }}" alt="" loading="lazy" class="w-full h-full object-cover">@else<span class="w-full h-full flex items-center justify-center text-brand-500"><i data-lucide="wrench" class="w-8 h-8"></i></span>@endif</span>
                                    <span class="p-2.5 flex flex-col gap-0.5 flex-1">
                                        <span class="text-[13px] font-extrabold text-[#121212] line-clamp-1">{{ $s['name'] }}</span>
                                        @if (! empty($s['short_description'] ?? $s['description'] ?? null))<span class="text-[11px] font-semibold text-ink-muted line-clamp-1">{{ $s['short_description'] ?? $s['description'] }}</span>@endif
                                        <span class="mt-auto pt-1 text-[13px] font-black text-brand-600">@if (($s['service_charge'] ?? 0) > 0) @rupee($s['service_charge']) @else Price on request @endif</span>
                                    </span>
                                </a>
                            @endforeach
                        </div>
                        @break
                    @case('shops')
                        <div class="flex gap-2.5 md:gap-3 overflow-x-auto no-scrollbar snap-x py-1">@foreach ($section['shops'] as $s)@include('shops.partials.card', ['s' => $s, 'rail' => true])@endforeach</div>
                        @break
                    @case('categories')
                        <div class="flex gap-2.5 md:gap-3 overflow-x-auto no-scrollbar snap-x py-1">
                            @foreach ($items as $i => $c)
                                @php [$top, $bottom, $accent] = \App\Helpers\AppTheme::tile($i); $pic = $c['image_url'] ?? $c['icon_url'] ?? null; @endphp
                                <a href="{{ route('category', $c['id']) }}" class="snap-start shrink-0 w-[108px] md:w-[128px] flex flex-col items-center text-center rounded-[18px] px-2 pt-3 pb-2.5 shadow-[0_5px_14px_rgba(0,0,0,.06)] hover:-translate-y-0.5 transition" style="background:linear-gradient(180deg,{{ $top }},{{ $bottom }})">
                                    <span class="w-[58px] h-[58px] rounded-full bg-white flex items-center justify-center overflow-hidden">@if ($pic)<img src="{{ $pic }}" alt="" loading="lazy" class="w-[80%] h-[80%] object-contain">@else<i data-lucide="shopping-basket" class="w-6 h-6" style="color:{{ $accent }}"></i>@endif</span>
                                    <span class="mt-2 text-xs font-extrabold text-[#121212] leading-tight line-clamp-2">{{ $c['name'] }}</span>
                                </a>
                            @endforeach
                        </div>
                        @break
                    @case('banners')
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">@foreach ($items as $b)<a href="{{ route('products') }}" class="banner-frame rounded-2xl border border-line shadow-card"><img src="{{ $b['image_url'] ?? '' }}" alt="{{ $b['title'] ?? 'Offer' }}" loading="lazy"></a>@endforeach</div>
                        @break
                    @case('grid')
                        <div class="grid grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-2.5 md:gap-3">@foreach (HomeLayout::gridItems($section) as $p)<x-product-card :product="$p" compact />@endforeach</div>
                        @break
                    @case('designed')
                        @if (($section['design'] ?? null) === 'spotlight' && count($items) > 1)
                            <div class="grid grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-2.5 md:gap-3">
                                <div class="col-span-3 md:col-span-2 md:row-span-2"><x-product-card :product="$items[0]" /></div>
                                @foreach (array_slice($items, 1, 8) as $p)<x-product-card :product="$p" compact />@endforeach
                            </div>
                        @else
                            <div class="app-rail">@foreach ($items as $p)<x-product-card :product="$p" compact />@endforeach</div>
                        @endif
                        @break
                    @default
                        <div class="app-rail">@foreach ($items as $p)<x-product-card :product="$p" compact />@endforeach</div>
                @endswitch
            </section>
        @endif
    @endforeach

    @if ($recent)
        <section aria-label="Recently Viewed">
            <h2 class="text-lg md:text-xl font-black text-[#121212] mb-3">Recently Viewed</h2>
            <div class="app-rail">
                @foreach ($recent as $r)
                    <a href="{{ route('product', ['id' => $r['id']]) }}" class="bg-white rounded-2xl border border-line shadow-card overflow-hidden">
                        <span class="block bg-[#F6F8F6] p-2">@if (! empty($r['thumbnail']))<img src="{{ $r['thumbnail'] }}" alt="" loading="lazy" class="w-full aspect-square object-contain">@else<span class="w-full aspect-square flex items-center justify-center text-ink-muted"><i data-lucide="package" class="w-8 h-8"></i></span>@endif</span>
                        <span class="block p-2.5">
                            <span class="block text-xs font-bold text-[#121212] line-clamp-2 min-h-[2.5em]">{{ $r['name'] }}</span>
                            <span class="block text-sm font-black text-[#121212] mt-1">@rupee($r['price'])</span>
                        </span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @include('catalog.home.app-newsletter')
</div>
