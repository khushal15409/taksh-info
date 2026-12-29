<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full" data-theme="{{ \App\Helpers\AppTheme::current() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @if (app()->getLocale() !== 'en')<script nonce="{{ request()->attributes->get('csp_nonce') }}">window.TAKSH_I18N = @json(app(\App\Services\HindiPage::class)->dictionary());</script>@endif
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'TakshAllInOne')</title>
    <meta name="description" content="TakshAllInOne - groceries, 15-minute delivery, festive decor, electronics and verified home services in one app.">
    <link rel="icon" type="image/png" href="{{ asset('assets/img/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('assets/img/favicon.png') }}">

    <!-- Tailwind CSS: compiled locally (npm run build:css), no CDN -->
    <link rel="stylesheet" href="{{ \App\Helpers\Asset::v('assets/css/tailwind.css') }}?v={{ @filemtime(public_path('assets/css/tailwind.css')) }}">
    <!-- Lucide Icons (self-hosted) -->
    <script src="{{ \App\Helpers\Asset::v('assets/vendor/lucide.min.js') }}"></script>
    <!-- Google Fonts: Nunito (same font as the app) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <!-- Custom styles -->
    <link rel="stylesheet" href="{{ \App\Helpers\Asset::v('assets/css/style.css') }}">
    {{-- the colour scheme picked in taksh-admin for the app, as CSS variables (App\Helpers\AppTheme) --}}
    <style>{!! \App\Helpers\AppTheme::css() !!}[hidden]{display:none!important}</style>
</head>
<body class="font-sans antialiased text-[#121212] min-h-screen flex flex-col selection:bg-brand-500 selection:text-white pb-[68px] md:pb-0" data-root="{{ url('/') }}/" data-page="@yield('page', 'home')" data-quick="{{ request()->routeIs('listing') && request()->query('quick') === '1' ? 1 : 0 }}" data-version="{{ config('taksh.version') }}" data-cart-count="{{ $headerState['cart_count'] }}" data-cart-total="{{ $headerState['cart_total'] }}" data-wish-ids="{{ json_encode($headerState['wish_ids']) }}" data-otp-length="{{ \App\Helpers\Otp::length() }}" data-user="{{ $authUser ? json_encode(\Illuminate\Support\Arr::only($authUser, ['name', 'mobile'])) : '' }}">

    @include('layouts.partials.header')
    @if ($festival)<x-festival-toran :festival="$festival" :home="request()->routeIs('home')" />@endif

    <main class="flex-1 max-w-7xl w-full mx-auto px-4 lg:px-8 pt-5 pb-8">
@yield('content')
    </main>

    <div id="site-footer" class="hidden md:block">@include('layouts.partials.footer')</div>

    @include('layouts.partials.bottom-nav')

    <!-- Scripts: shared client code (preferences, auth, API calls, the header counters and hearts), then the page's own -->
    <script src="{{ \App\Helpers\Asset::v('assets/js/prefs.js') }}"></script>
    <script src="{{ \App\Helpers\Asset::v('assets/js/auth.js') }}"></script>
    <script src="{{ \App\Helpers\Asset::v('assets/js/api.js') }}"></script>
    <script src="{{ \App\Helpers\Asset::v('assets/js/header-state.js') }}"></script>
    <script src="{{ \App\Helpers\Asset::v('assets/js/addresses.js') }}"></script>
    <script src="{{ \App\Helpers\Asset::v('assets/js/i18n-hi.js') }}"></script>
    <script src="{{ \App\Helpers\Asset::v('assets/js/ui.js') }}"></script>
    <script src="{{ \App\Helpers\Asset::v('assets/js/go-live.js') }}"></script>
    <script src="{{ \App\Helpers\Asset::v('assets/js/modules/components.js') }}"></script>
    @stack('scripts')
    <x-flash />
</body>
</html>
