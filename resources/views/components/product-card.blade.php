{{-- <x-product-card :product="$card" /> - the app's compact product card (CompactProductCard): picture on a light wash, "X% OFF" ribbon,
     heart, name, price with the struck MRP, the delivery badge (bolt = Quick, truck = Standard) and the round "+" add button.
     $card is a App\Support\Presenters\ProductCard / common catalogue card. A product with several variants opens its page to pick one
     (the app opens its variant picker). The wishlist heart and add button carry the data attributes the cart / wishlist scripts listen for. --}}
@props(['product', 'compact' => false])
@php
    $p = $product;
    $href = route('product', ['id' => \App\Support\UrlKey::enabled() ? \App\Support\UrlKey::slug('product', (int) $p['id'], $p['name'] ?? null) : $p['id']]);
    $off = (int) ($p['discount'] ?? 0);
    $quick = ! empty($p['is_quick']);
    $inStock = ! empty($p['in_stock']);
    $variants = collect($p['variants'] ?? [])->filter(fn ($v) => ($v['status'] ?? 'active') === 'active');
    $several = $variants->count() > 1;
    $badge = trim((string) ($p['delivery_label'] ?? '')) ?: ($quick ? '30 mins' : 'Standard');
    $rs = $p['rating_summary'] ?? [];
    $reviews = (int) ($rs['total_reviews'] ?? 0);
@endphp
<article class="product-card group relative flex flex-col bg-white rounded-2xl border border-line shadow-card overflow-hidden transition hover:-translate-y-0.5 hover:shadow-card-hover {{ $inStock ? '' : 'is-oos' }}">
    @if ($off > 0)<span class="absolute top-2 left-2 z-10 bg-[#E12D2E] text-white text-[9.5px] md:text-[10px] font-black px-1.5 py-0.5 rounded-md leading-tight">{{ $off }}% OFF</span>@endif
    <button type="button" data-wish="{{ $p['id'] }}" aria-label="Wishlist" class="wish-btn {{ app(\App\Services\HeaderStateService::class)->isSaved((int) $p['id']) ? 'is-on' : '' }} absolute top-1.5 right-1.5 z-10 w-7 h-7 md:w-8 md:h-8 rounded-full bg-white shadow-[0_2px_6px_rgba(0,0,0,.12)] flex items-center justify-center text-ink-muted hover:text-[#E12D2E]"><i data-lucide="heart" class="w-3.5 h-3.5 md:w-4 md:h-4"></i></button>
    <a href="{{ $href }}" class="block bg-[#F6F8F6] p-2 md:p-3">
        <span class="relative block w-full aspect-square">
            @if (! empty($p['image_url']))
                <img src="{{ $p['image_url'] }}" alt="{{ $p['name'] }}" loading="lazy" class="absolute inset-0 w-full h-full object-contain group-hover:scale-105 transition duration-300 {{ $inStock ? '' : 'grayscale opacity-60' }}">
            @else
                <span class="absolute inset-0 flex items-center justify-center text-ink-muted"><i data-lucide="package" class="w-8 h-8"></i></span>
            @endif
            @unless ($inStock)<span class="absolute left-1/2 bottom-1 -translate-x-1/2 whitespace-nowrap bg-[#121212]/75 text-white text-[9.5px] font-extrabold px-2 py-0.5 rounded-full">{{ $p['out_of_stock_message'] ?? 'Out of stock' }}</span>@endunless
        </span>
    </a>
    <div class="flex-1 flex flex-col gap-1 p-2 md:p-2.5">
        <a href="{{ $href }}" class="text-[12px] md:text-[13px] font-bold text-[#121212] leading-snug line-clamp-2 min-h-[2.5em] hover:text-brand-600">{{ $p['name'] }}</a>
        @if (! $compact && $reviews)<span class="flex items-center gap-1 text-[11px] font-bold text-ink-soft"><i data-lucide="star" class="w-3 h-3 fill-[#F7A600] text-[#F7A600]"></i>{{ $rs['average_rating'] ?? '' }} <span class="text-ink-muted font-semibold">({{ $reviews }})</span></span>@endif
        <div class="flex items-baseline flex-wrap gap-x-1.5">
            <span class="text-[13.5px] md:text-[15px] font-black text-[#121212]">@rupee($p['price'])</span>
            @if ($off > 0 && ! empty($p['original_price']))<span class="text-[10.5px] md:text-xs font-semibold text-ink-muted line-through">@rupee($p['original_price'])</span>@endif
        </div>
        <div class="mt-auto flex items-center gap-1.5 pt-0.5">
            <span class="min-w-0 inline-flex items-center gap-0.5 rounded-full px-1.5 py-0.5 text-[9.5px] md:text-[10.5px] font-extrabold {{ $quick ? 'bg-quick-bg text-quick-ink' : 'bg-[#F1F3F5] text-[#52585E]' }}" title="{{ $quick ? 'Quick delivery' : 'Standard delivery' }}">
                <i data-lucide="{{ $quick ? 'zap' : 'truck' }}" class="w-3 h-3 shrink-0"></i><span class="truncate">{{ $badge }}</span>
            </span>
            @if ($inStock && ! $several && ! empty($p['variant_id']))
                <button type="button" data-add="{{ $p['variant_id'] }}" data-delivery="{{ $quick ? '30_min' : 'normal' }}" aria-label="Add to Cart" title="Add to Cart" class="pcard-plus ml-auto shrink-0 w-7 h-7 md:w-8 md:h-8 rounded-full bg-accent-500 hover:bg-accent-600 text-white flex items-center justify-center shadow-[0_4px_10px_rgb(var(--ac-500)/.35)] active:scale-95 transition disabled:opacity-60"><i data-lucide="plus" class="w-4 h-4"></i></button>
            @elseif ($inStock)
                <a href="{{ $href }}" aria-label="Choose an option" title="Choose an option" class="pcard-plus ml-auto shrink-0 w-7 h-7 md:w-8 md:h-8 rounded-full bg-accent-500 hover:bg-accent-600 text-white flex items-center justify-center shadow-[0_4px_10px_rgb(var(--ac-500)/.35)]"><i data-lucide="plus" class="w-4 h-4"></i></a>
            @else
                <span class="ml-auto shrink-0 w-7 h-7 md:w-8 md:h-8 rounded-full bg-gray-200 text-gray-400 flex items-center justify-center" aria-label="Out of stock"><i data-lucide="plus" class="w-4 h-4"></i></span>
            @endif
        </div>
        @if (isset($slot) && trim((string) $slot) !== '')<div class="mt-1">{{ $slot }}</div>@endif
    </div>
</article>
