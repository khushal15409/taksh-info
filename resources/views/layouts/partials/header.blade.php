{{-- Site header, laid out like the app's home header: logo, "Deliver to" place, bell and cart (count badge), the rounded search pill with
     a mic, and - on bigger screens - the app's menu (Home, Categories, Orders, Shops, Services, Profile). Phones get the same menu as a
     bottom bar (layouts.partials.bottom-nav). Counts come from the server with the page ($headerState); the bell dot and the
     delivery-location chip are filled in by ui.js. --}}
@php
    $menu = \App\Support\Presenters\AppMenu::items(trim($__env->yieldContent('page', 'home')));
    $name = trim((string) ($authUser['name'] ?? ''));
    $cartCount = (int) $headerState['cart_count'];
    $wishCount = count($headerState['wish_ids']);
@endphp
<div class="header-gradient text-white text-xs py-1.5 px-4 relative z-40 hidden md:block">
    <div class="max-w-7xl mx-auto flex items-center justify-end gap-4">
        <div class="hidden md:flex items-center gap-5 text-white/85 font-semibold shrink-0">
            <a href="{{ route('help') }}" class="hover:text-white">24x7 Customer Care</a>
            <a href="{{ route('tracking') }}" class="hover:text-white">Track Order</a>
            <button type="button" data-open-prefs class="flex items-center gap-1 hover:text-white" aria-label="Language and theme"><i data-lucide="globe" class="w-3.5 h-3.5"></i>{{ app()->getLocale() === 'hi' ? 'हिं' : 'EN' }} / ₹ INR</button>
        </div>
    </div>
</div>

<header class="site-header sticky top-0 z-40">
    <div class="max-w-7xl mx-auto px-4 lg:px-8 pt-3 pb-3 flex flex-wrap lg:flex-nowrap items-center gap-x-2 sm:gap-x-3 lg:gap-x-4 gap-y-3">
        <a href="{{ route('home') }}" class="flex items-center shrink-0" aria-label="TakshAllInOne - Home">
            <img src="{{ asset('assets/img/logo.png') }}" alt="Taksh - All in one Ecommerce, Logistics & Services" class="h-8 min-[380px]:h-9 sm:h-11 lg:h-12 w-auto">
        </a>

        <button type="button" data-open-location class="flex items-center gap-1.5 text-left min-w-0 max-w-[28vw] min-[380px]:max-w-[34vw] sm:max-w-[240px] shrink lg:shrink-0 rounded-2xl px-1.5 py-1 hover:bg-white/70 transition">
            <i data-lucide="map-pin" class="w-5 h-5 text-brand-500 shrink-0"></i>
            <span class="min-w-0">
                <span class="block text-[11px] text-ink-muted font-bold leading-tight">Deliver to</span>
                <span class="flex items-center gap-0.5 min-w-0">
                    <span id="hdr-location" data-server="1" data-pincode="{{ $deliverTo['pincode'] }}" data-address-id="{{ $deliverTo['address_id'] ?? '' }}" class="text-[13px] font-black text-[#121212] truncate">{{ $deliverTo['label'] ?: 'Set location' }}</span>
                    <i data-lucide="chevron-down" class="w-4 h-4 text-[#121212] shrink-0"></i>
                </span>
            </span>
        </button>

        <form id="search-form" action="{{ route('listing') }}" method="POST" class="order-last lg:order-none w-full lg:w-auto lg:flex-1 relative" role="search" autocomplete="off">
            @csrf
            <div class="search-shell flex items-center h-12">
                <i data-lucide="search" class="w-5 h-5 text-ink-muted ml-4 mr-2 shrink-0"></i>
                <input id="search-input" name="q" type="search" value="{{ request()->routeIs('listing') ? request()->query('q') : '' }}" placeholder="Search for products, services and more..." class="w-full py-2.5 text-sm bg-transparent focus:outline-none text-[#121212] placeholder-ink-muted font-semibold">
                <button type="button" data-voice-search hidden class="shrink-0 w-10 h-10 mr-1 rounded-full flex items-center justify-center text-brand-500 hover:bg-brand-50" aria-label="Search by voice"><i data-lucide="mic" class="w-5 h-5"></i></button>
                @if (\App\Services\ImageSearch\ImageProductRecognizer::configured())
                    <button type="button" data-photo-search class="shrink-0 w-10 h-10 mr-1 rounded-full flex items-center justify-center text-brand-500 hover:bg-brand-50 disabled:opacity-60" aria-label="Search by photo"><i data-lucide="camera" class="w-5 h-5"></i></button>
                    <input type="file" id="photo-search-file" accept="image/*" hidden>
                @endif
                <button type="submit" class="hidden sm:flex shrink-0 h-9 mr-1.5 px-5 rounded-full btn-saffron font-extrabold text-sm items-center">Search</button>
            </div>
            <div id="search-popup" class="hidden absolute left-0 right-0 top-full mt-2 bg-white rounded-2xl shadow-2xl border border-gray-100 z-50 p-2 max-h-96 overflow-y-auto"></div>
        </form>

        <div class="flex items-center gap-1 sm:gap-2 ml-auto lg:ml-0 shrink-0">
            <a href="{{ route('notifications') }}" class="icon-btn relative w-9 h-9 sm:w-10 sm:h-10 flex items-center justify-center text-[#121212] hover:text-brand-600 transition" aria-label="Notifications">
                <i data-lucide="bell" class="w-[22px] h-[22px]"></i>
                <span id="hdr-notif-dot" class="hidden absolute top-2 right-2.5 w-2.5 h-2.5 bg-[#E12D2E] rounded-full ring-2 ring-white"></span>
            </a>
            <a href="{{ route('wishlist') }}" class="icon-btn relative w-10 h-10 hidden md:flex items-center justify-center text-[#121212] hover:text-brand-600 transition" aria-label="Wishlist">
                <i data-lucide="heart" class="w-[22px] h-[22px]"></i>
                <span id="hdr-wish-count" class="{{ $wishCount ? '' : 'hidden' }} absolute -top-1 -right-1 bg-[#121212] text-white text-[10px] font-bold min-w-[18px] h-[18px] px-1 rounded-full flex items-center justify-center border-2 border-white">{{ $wishCount }}</span>
            </a>
            <a href="{{ route('cart') }}" class="icon-btn relative w-9 h-9 sm:w-10 sm:h-10 flex items-center justify-center text-[#121212] hover:text-brand-600 transition" aria-label="My cart">
                <i data-lucide="shopping-cart" class="w-[22px] h-[22px]"></i>
                <span id="hdr-cart-count" class="{{ $cartCount ? '' : 'hidden' }} absolute -top-1 -right-1 bg-accent-500 text-white text-[10px] font-extrabold min-w-[18px] h-[18px] px-1 rounded-full flex items-center justify-center border-2 border-white">{{ $cartCount }}</span>
                <span id="hdr-cart-total" class="sr-only">@rupee($headerState['cart_total'])</span>
            </a>
            @if ($authUser)
                {{-- the profile menu: My Orders and the rest of the account (Orders and Profile are not in the main menu) --}}
                <details class="relative" data-profile-menu>
                    <summary class="flex items-center gap-2 md:pl-2 cursor-pointer select-none hover:opacity-80 transition" aria-label="My Account">
                        <span class="w-9 h-9 shrink-0 rounded-full bg-brand-soft border-2 border-brand-500/30 text-brand-600 font-black flex items-center justify-center">@if ($name !== ''){{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($name, 0, 1)) }}@else<i data-lucide="user" class="w-4 h-4"></i>@endif</span>
                        <span class="hidden xl:block text-left leading-tight">
                            <span class="block text-xs font-extrabold text-[#121212] max-w-[120px] truncate">{{ $name !== '' ? $name : 'My Account' }}</span>
                            <span class="block text-[10px] text-ink-muted font-semibold">My Account</span>
                        </span>
                    </summary>
                    <div class="absolute right-0 top-full mt-2 w-60 bg-white rounded-2xl border border-line shadow-2xl p-2 z-50 text-sm font-bold text-ink-soft">
                        @foreach ([[route('profile'), 'user', 'My Profile'], [route('orders'), 'receipt-text', 'My Orders'], [route('profile', ['tab' => 'addresses']), 'map-pin', 'Addresses'], [route('profile', ['tab' => 'returns']), 'undo-2', 'My Returns'], [route('wishlist'), 'heart', 'Wishlist'], [route('wallet'), 'wallet', 'Wallet'], [route('profile', ['tab' => 'coupons']), 'ticket-percent', 'My Coupons'], [route('profile', ['tab' => 'refer']), 'gift', 'Refer &amp; Earn']] as [$href, $icon, $label])
                            <a href="{{ $href }}" class="flex items-center gap-2.5 px-3 py-2 rounded-xl hover:bg-brand-50 hover:text-brand-600"><i data-lucide="{{ $icon }}" class="w-4 h-4"></i>{!! $label !!}</a>
                        @endforeach
                        <div class="border-t border-line my-1.5"></div>
                        <form method="POST" action="{{ route('logout') }}">@csrf<button class="w-full flex items-center gap-2.5 px-3 py-2 rounded-xl text-red-500 hover:bg-red-50"><i data-lucide="log-out" class="w-4 h-4"></i>Logout</button></form>
                    </div>
                </details>
            @else
                <a href="{{ route('login') }}" class="flex items-center gap-2 md:pl-2 hover:opacity-80 transition" aria-label="My Account">
                    <span class="w-9 h-9 shrink-0 rounded-full bg-brand-soft border-2 border-brand-500/30 text-brand-600 flex items-center justify-center"><i data-lucide="user" class="w-4 h-4"></i></span>
                    <span class="hidden xl:block text-left leading-tight">
                        <span class="block text-xs font-extrabold text-[#121212]">Login / Sign up</span>
                        <span class="block text-[10px] text-ink-muted font-semibold">My Account</span>
                    </span>
                </a>
            @endif
        </div>
    </div>

    <nav id="main-nav" class="nav-tab-row hidden md:block border-t border-line/80" aria-label="Main">
        <div id="main-nav-row" class="max-w-7xl mx-auto px-4 lg:px-8 py-2 grid grid-cols-4 gap-2 lg:gap-3">
            @foreach ($menu as $item)
                <a href="{{ $item['href'] }}" @if ($item['active']) aria-current="page" @endif class="nav-tab flex items-center justify-center gap-2 whitespace-nowrap px-2 lg:px-4 py-2 rounded-full text-[13px] lg:text-sm transition {{ $item['active'] ? 'font-black' : 'text-ink-soft hover:bg-white/80 font-bold' }}">
                    <i data-lucide="{{ $item['icon'] }}" class="w-[18px] h-[18px] shrink-0"></i>
                    <span>{{ $item['label'] }}</span>
                </a>
            @endforeach
        </div>
    </nav>
</header>
