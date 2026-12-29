{{-- The festival greeting at the top of the home page (App\Helpers\FestivalLook). --}}
<section class="festival-banner mb-[22px]" style="--f1: {{ $festival['colors'][0] }}; --f2: {{ $festival['colors'][1] }}; --f3: {{ $festival['colors'][2] }}" aria-label="{{ $festival['greeting'] }}">
    <div class="min-w-0 flex-1 relative">
        <h2 class="font-festive font-extrabold text-2xl sm:text-3xl lg:text-4xl leading-tight break-words">{{ $festival['greeting'] }}</h2>
        <p class="text-sm sm:text-base font-semibold text-white/90 mt-1 break-words">{{ $festival['message'] }}</p>
        <a href="{{ route('products') }}" class="inline-flex items-center gap-1.5 mt-4 min-h-[44px] px-5 rounded-full bg-white text-gray-900 text-sm font-extrabold hover:bg-white/90 transition">Shop festive deals<i data-lucide="arrow-right" class="w-4 h-4"></i></a>
    </div>
    <img src="{{ $festival['picture'] }}" alt="" width="160" height="160" class="festival-picture">
</section>
