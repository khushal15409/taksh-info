{{-- <x-category-tile :category="$c" /> - the app's round category picture (CategoryStrip): a gradient ring, white rim, the picture, the name. --}}
@props(['category', 'index' => 0, 'selected' => false])
@php($c = $category)
@php($pic = $c['image_url'] ?? $c['icon_url'] ?? null)
<a href="{{ route('category', $c['id']) }}" class="group snap-start flex-none w-[70px] md:w-[84px] flex flex-col items-center text-center gap-1.5" @if ($selected) aria-current="true" @endif>
    <span class="w-[58px] h-[58px] md:w-[68px] md:h-[68px] rounded-full p-[2px] shadow-[0_4px_10px_rgb(var(--b-500)/.16)] group-hover:-translate-y-0.5 transition" style="background:linear-gradient(135deg,{{ $selected ? 'rgb(var(--b-500)),rgb(var(--ac-500))' : 'rgb(var(--b-500)/.55),rgb(var(--b-500)/.12)' }})">
        <span class="block w-full h-full rounded-full bg-white p-[2px]">
            <span class="w-full h-full rounded-full overflow-hidden bg-brand-soft flex items-center justify-center">
                @if ($pic)<img src="{{ $pic }}" alt="" loading="lazy" class="w-full h-full object-cover">@else<i data-lucide="layout-grid" class="w-6 h-6 text-brand-500"></i>@endif
            </span>
        </span>
    </span>
    <span class="text-[10.5px] md:text-xs font-bold text-[#121212] leading-tight line-clamp-2">{{ $c['name'] }}</span>
</a>
