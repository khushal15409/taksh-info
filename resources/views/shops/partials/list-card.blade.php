{{-- One shop on the Shops page, as the app's card: logo, name with a verified tick, rating, products, distance and address, its product pictures.
     $s is an App\Support\Presenters\ShopCard shape. --}}
<a href="{{ $s['url'] }}" class="shop-list-card group relative bg-white rounded-3xl border border-line shadow-sm hover:shadow-card-hover transition p-4 flex flex-col gap-3 min-w-0">
    <div class="flex gap-3.5 items-start min-w-0">
        <div class="w-16 h-16 sm:w-20 sm:h-20 shrink-0 rounded-2xl overflow-hidden bg-brand-50 border border-line flex items-center justify-center {{ $s['is_open'] ? '' : 'grayscale' }}">
            @if ($s['logo_url'])<img src="{{ $s['logo_url'] }}" alt="" loading="lazy" class="w-full h-full object-cover">@else<span class="text-2xl font-extrabold text-brand-600">{{ $s['initial'] }}</span>@endif
        </div>
        <div class="min-w-0 flex-1 space-y-1">
            <h3 class="flex items-center gap-1.5 font-extrabold text-[15px] sm:text-base text-gray-900 leading-tight"><span class="truncate">{{ $s['name'] }}</span><i data-lucide="badge-check" class="w-4 h-4 text-sky-500 shrink-0"></i></h3>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-600">
                @if ($s['rating'])<span class="inline-flex items-center gap-1"><i data-lucide="star" class="w-3.5 h-3.5 text-amber-400 fill-current"></i><b class="text-gray-800">{{ number_format($s['rating']['average'], 1) }}</b>({{ number_format($s['rating']['total']) }})</span>@endif
                <span class="inline-flex items-center gap-1"><i data-lucide="package" class="w-3.5 h-3.5 text-brand-500"></i>{{ number_format($s['products']) }} {{ $s['products'] === 1 ? 'Product' : 'Products' }}</span>
            </div>
            @if ($s['location'] || $s['distance_km'] !== null)<div class="flex items-start gap-1.5 text-xs text-gray-500"><i data-lucide="map-pin" class="w-3.5 h-3.5 mt-0.5 text-brand-500 shrink-0"></i><span class="line-clamp-2">@if ($s['distance_km'] !== null)<b class="text-gray-800">{{ $s['distance_km'] }} km</b>{{ $s['location'] ? ' · ' : '' }}@endif{{ $s['location'] }}</span></div>@endif
        </div>
        @if (! $s['is_open'])<span class="shrink-0 text-[11px] font-extrabold text-red-600 bg-red-50 border border-red-100 rounded-full px-2.5 py-1 leading-none">Closed</span>@endif
    </div>
    @if ($s['previews'])
        <div class="grid grid-cols-4 gap-2" aria-hidden="true">@foreach ($s['previews'] as $img)<span class="aspect-square rounded-xl bg-[#F6F8F6] border border-line overflow-hidden"><img src="{{ $img }}" alt="" loading="lazy" class="w-full h-full object-contain group-hover:scale-105 transition"></span>@endforeach</div>
    @endif
    <div class="mt-auto flex flex-wrap items-center gap-1.5 text-[11px] font-bold">
        @if ($s['quick_enabled'])<span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 text-emerald-700 px-2.5 py-1 leading-none"><i data-lucide="zap" class="w-3 h-3"></i>30-Min</span>@endif
        @if ($s['standard_enabled'])<span class="inline-flex items-center gap-1 rounded-full bg-brand-50 text-brand-700 px-2.5 py-1 leading-none"><i data-lucide="truck" class="w-3 h-3"></i>Standard</span>@endif
        @foreach (array_slice($s['categories'], 0, 2) as $c)<span class="rounded-full bg-gray-100 text-gray-600 px-2.5 py-1 leading-none truncate max-w-[45%]">{{ $c }}</span>@endforeach
        <span class="ml-auto inline-flex items-center gap-1 text-brand-600">View Shop<i data-lucide="arrow-right" class="w-3.5 h-3.5"></i></span>
    </div>
</a>
