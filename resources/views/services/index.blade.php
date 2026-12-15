@extends('layouts.app')

@section('title', 'Home Services, Courier & Help | TakshAllInOne')
@section('page', 'services')

@section('content')

    @php
        $tints = ['bg-purple-100', 'bg-blue-100', 'bg-emerald-100', 'bg-orange-100', 'bg-pink-100', 'bg-sky-100'];
        $tabs = ['' => 'All', 'pending' => 'Pending', 'upcoming' => 'Upcoming', 'active' => 'Active', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
        $phone = config('taksh.support_phone');
        $email = config('taksh.support_email');
        // the app's ServiceCardStyle.forSlug: colours and icon by a part of the service's slug
        $serviceStyle = function (string $slug): array {
            $styles = [
                'courier' => ['icon' => 'truck', 'g1' => '#F97316', 'g2' => '#FFA45C', 'surface' => '#FFF4EB', 'deep' => '#FFE3CC'],
                'electric' => ['icon' => 'plug-zap', 'g1' => '#1976D2', 'g2' => '#4FC3F7', 'surface' => '#EFF7FF', 'deep' => '#D6EAFD'],
                'plumb' => ['icon' => 'wrench', 'g1' => '#0F9D8A', 'g2' => '#4DD0C1', 'surface' => '#EBFAF7', 'deep' => '#CFF1EA'],
                'salon' => ['icon' => 'scissors', 'g1' => '#C2185B', 'g2' => '#F06292', 'surface' => '#FFF0F6', 'deep' => '#FCD9E8'],
                'clean' => ['icon' => 'sparkles', 'g1' => '#2E7D4F', 'g2' => '#66BB6A', 'surface' => '#EFF9F1', 'deep' => '#D5EFDB'],
            ];
            $slug = strtolower($slug);
            $style = str_contains($slug, 'parlor') || str_contains($slug, 'beauty') ? $styles['salon'] : null;
            foreach ($styles as $key => $st) {
                if (! $style && str_contains($slug, $key)) {
                    $style = $st;
                }
            }
            $style ??= ['icon' => 'briefcase-business', 'g1' => '#6D28D9', 'g2' => '#A78BFA', 'surface' => '#F5F1FF', 'deep' => '#E6DCFD'];

            return $style + ['accent' => $style['g1']];
        };
        // the courier form is hidden while the admin has the courier service switched off (the app does not open it either)
        $courierOff = collect($services)->contains(fn ($s) => str_contains(strtolower((string) ($s['slug'] ?? '')), 'courier') && ! ($s['is_active'] ?? true));
    @endphp
    <div class="space-y-8">
        <h1 class="text-[22px] md:text-2xl font-black text-[#121212] text-center">Services</h1>

        @if ($banners)
            <div class="space-y-4">
                @foreach ($banners as $b)<a href="{{ route('services') }}" class="banner-frame rounded-[20px] shadow-card"><img src="{{ $b['image_url'] }}" alt="{{ $b['title'] ?? 'Service offer' }}" loading="lazy"></a>@endforeach
            </div>
        @endif

        {{-- every service, as the app lists them: a switched-off one is greyed out, says "Currently unavailable" and does not open --}}
        <section id="services">
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3.5">
                @forelse ($services as $s)
                    @php
                        $st = $serviceStyle($s['slug'] ?? '');
                        $active = $s['is_active'] ?? true;
                        $courier = str_contains(strtolower((string) ($s['slug'] ?? '')), 'courier');
                        $ready = $active && ($courier || $s['service_charge'] > 0);
                        $href = $courier ? '#courier' : route('services.book', $s['id']);
                    @endphp
                    <div class="relative">
                        @unless ($active)<span class="absolute top-1.5 left-1.5 z-10 bg-[#333333]/90 text-white text-[10px] md:text-[11px] font-extrabold px-2.5 py-1 rounded-full">Currently unavailable</span>@endunless
                        <{{ $ready ? 'a' : 'div' }} @if ($ready) href="{{ $href }}" @endif @unless ($active) aria-disabled="true" @endunless class="group flex flex-col h-full bg-white rounded-[22px] overflow-hidden border transition {{ $active ? 'hover:-translate-y-0.5' : 'grayscale opacity-[.55] pointer-events-none select-none' }}" style="border-color:{{ $st['deep'] }};box-shadow:0 10px 22px {{ $st['accent'] }}24">
                            <span class="relative block h-[128px] md:h-[140px] overflow-hidden" style="background:linear-gradient(135deg,{{ $st['surface'] }},{{ $st['deep'] }})">
                                <span class="absolute -top-6 -right-6 w-[86px] h-[86px] rounded-full" style="background:{{ $st['accent'] }}1A"></span>
                                <span class="absolute bottom-3 -left-4 w-[54px] h-[54px] rounded-full bg-white/60"></span>
                                @if (! empty($s['image']))
                                    <img src="{{ $s['image'] }}" alt="" loading="lazy" class="absolute inset-0 w-full h-full object-cover">
                                @else
                                    <span class="absolute left-1/2 top-[42%] -translate-x-1/2 -translate-y-1/2 w-[58px] h-[58px] md:w-[64px] md:h-[64px] rounded-full flex items-center justify-center text-white" style="background:linear-gradient(135deg,{{ $st['g1'] }},{{ $st['g2'] }});box-shadow:0 8px 16px {{ $st['accent'] }}4D"><i data-lucide="{{ $st['icon'] }}" class="w-7 h-7"></i></span>
                                @endif
                                @if (! empty($s['duration']))<span class="absolute left-2.5 bottom-2.5 inline-flex items-center gap-1 bg-white/90 rounded-full px-2 py-0.5 text-[10.5px] font-extrabold text-[#121212]"><i data-lucide="clock-3" class="w-3 h-3" style="color:{{ $st['accent'] }}"></i>{{ $s['duration'] }}</span>@endif
                            </span>
                            <span class="flex-1 flex flex-col p-3">
                                <span class="text-[14.5px] md:text-base font-black text-[#121212] line-clamp-1">{{ $s['name'] }}</span>
                                <span class="mt-0.5 text-[11px] md:text-xs font-semibold text-ink-muted leading-snug line-clamp-2 min-h-[2.6em]">{{ $s['short_description'] }}</span>
                                <span class="mt-auto pt-2 flex items-end justify-between gap-2">
                                    <span class="leading-tight">
                                        @if ($s['service_charge'] > 0)
                                            <span class="block text-[10px] font-bold text-ink-muted">Starts at</span>
                                            <span class="block text-[15.5px] font-black text-[#121212]">@rupee($s['service_charge'])</span>
                                        @else
                                            <span class="block text-xs font-black text-ink-soft">Price on request</span>
                                        @endif
                                    </span>
                                    <span class="shrink-0 w-9 h-9 rounded-full text-white flex items-center justify-center {{ $ready ? '' : 'opacity-60' }}" style="background:linear-gradient(135deg,{{ $st['g1'] }},{{ $st['g2'] }})" @if ($ready) aria-label="Book Now" @endif><i data-lucide="arrow-right" class="w-4 h-4"></i></span>
                                </span>
                            </span>
                        </{{ $ready ? 'a' : 'div' }}>
                    </div>
                @empty
                    <p class="col-span-full text-center text-sm text-gray-400 py-10">No services are available right now.</p>
                @endforelse
            </div>
        </section>

        @if ($bookings)
            <section id="bookings" class="space-y-3 max-w-3xl mx-auto w-full">
                <h2 class="text-lg font-extrabold text-gray-900">My Service Bookings</h2>
                <div class="flex gap-4 border-b border-gray-100 pb-2 text-xs font-bold overflow-x-auto no-scrollbar">
                    @foreach ($tabs as $k => $l)<a href="{{ route('services', array_filter(['category' => $k])) }}#bookings" class="pb-1 border-b-2 whitespace-nowrap {{ ($category ?? '') === $k ? 'text-brand-600 border-brand-500' : 'text-gray-400 border-transparent hover:text-gray-600' }}">{{ $l }}</a>@endforeach
                </div>
                <div class="space-y-2">
                    @forelse ($bookings as $b)
                        <a href="{{ route('services.bookings.show', $b['id']) }}" class="w-full flex items-center gap-3 p-3 rounded-2xl bg-white border border-gray-100 hover:border-purple-300 text-xs">
                            <span class="text-2xl">🛠️</span>
                            <div class="flex-1 min-w-0"><div class="font-bold text-gray-800 truncate">{{ $b['service']['name'] ?? 'Service' }}</div><div class="text-gray-400">{{ \Illuminate\Support\Carbon::parse($b['scheduled_for'] ?? $b['created_at'])->format('j M Y, h:i A') }} • @rupee($b['service_charge'])</div></div>
                            <span class="font-bold text-gray-400 hidden sm:inline">#{{ $b['booking_number'] }}</span>
                            <x-status-badge :status="$b['status']" />
                        </a>
                    @empty
                        <p class="text-center text-sm text-gray-400 py-6">No bookings here yet.</p>
                    @endforelse
                </div>
                <x-pagination :paginator="$bookings" class="pt-2" />
            </section>
        @endif

        @unless ($courierOff)
        <section id="courier" class="scroll-mt-40 bg-gradient-to-br from-blue-50 to-white rounded-3xl border border-blue-100 p-6 lg:p-10 grid lg:grid-cols-2 gap-10 items-start">
            <div class="space-y-3">
                <span class="bg-blue-100 text-blue-700 text-xs font-extrabold px-3 py-1 rounded-full">Courier Booking</span>
                <h2 class="text-2xl lg:text-3xl font-extrabold text-gray-900">Send parcels anywhere, pick-up from your door 📮</h2>
                <p class="text-sm text-gray-500">Documents, parcels and fragile items - see live rates from our courier partners and book a pickup in seconds.</p>
                @if ($courierBookings)
                    <div class="space-y-2 pt-3">
                        <h3 class="text-sm font-extrabold text-gray-900">My Courier Bookings</h3>
                        @foreach ($courierBookings as $c)
                            <a href="{{ route('services.courier.show', $c['id']) }}" class="flex items-center gap-3 p-3 rounded-2xl bg-white border border-gray-100 hover:border-blue-300 text-xs">
                                <span class="text-2xl">📮</span>
                                <div class="flex-1 min-w-0"><div class="font-bold text-gray-800 truncate">{{ $c['pickup_pincode'] }} → {{ $c['delivery_pincode'] }}@if ($c['courier_name']) • {{ $c['courier_name'] }}@endif</div><div class="text-gray-400">{{ \Illuminate\Support\Carbon::parse($c['created_at'])->format('j M, h:i A') }} • @rupee($c['total_amount'])@if ($c['awb_code']) • AWB {{ $c['awb_code'] }}@endif</div></div>
                                <x-status-badge :status="$c['status'] === 'cancelled' ? 'cancelled' : ($c['shipment_status'] ?: ($c['payment_status'] ?: $c['status']))" :label="$c['status'] === 'cancelled' ? 'Cancelled' : ($c['shipment_status_label'] ?: ($c['payment_status'] === 'paid' ? 'Paid' : 'Payment pending'))" />
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
            @include('courier.partials.form')
        </section>
        @endunless

        <section id="help" class="scroll-mt-40 space-y-6">
            <div class="text-center"><h2 class="text-2xl font-extrabold text-gray-900">Help Centre &amp; Customer Care</h2><p class="text-sm text-gray-500 mt-1">We're here 24x7 for you</p></div>
            <div class="grid md:grid-cols-3 gap-5 max-w-4xl mx-auto w-full">
                <div class="bg-white rounded-2xl border border-gray-100 p-5 text-center"><div class="text-3xl mb-2">📞</div><div class="font-bold text-sm">Call us</div><div class="text-xs text-gray-500 mt-1">{{ $phone }}</div></div>
                <div class="bg-white rounded-2xl border border-gray-100 p-5 text-center"><div class="text-3xl mb-2">✉️</div><div class="font-bold text-sm">Email</div><div class="text-xs text-gray-500 mt-1">{{ $email }}</div></div>
                <div class="bg-white rounded-2xl border border-gray-100 p-5 text-center"><div class="text-3xl mb-2">📍</div><div class="font-bold text-sm">Visit</div><div class="text-xs text-gray-500 mt-1">{{ config('taksh.support_address') }}</div></div>
            </div>
            <div class="max-w-3xl mx-auto w-full space-y-3">
                @foreach ($faqs as $f)
                    <details class="bg-white rounded-2xl border border-gray-100 p-4"><summary class="flex items-center justify-between font-bold text-sm text-gray-800">{{ $f['q'] }}<i data-lucide="chevron-down" class="w-4 h-4 text-gray-400"></i></summary><p class="text-xs text-gray-500 mt-3 leading-relaxed">{{ $f['a'] }}</p></details>
                @endforeach
            </div>
        </section>
    </div>

@endsection

@push('scripts')

    <script src="{{ \App\Helpers\Asset::v('assets/js/modules/courier.js') }}"></script>

@endpush
