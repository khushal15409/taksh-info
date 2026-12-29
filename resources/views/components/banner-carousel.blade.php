{{-- The admin's banners (picture, GIF or video), one at a time with dots, sliding on their own (carousel.js). $href: where every banner
     goes; without it each banner opens its own link. --}}
@props(['banners', 'href' => null, 'first' => false])
<section {{ $attributes->merge(['class' => 'app-carousel']) }} data-carousel aria-roledescription="carousel" aria-label="Offers">
    @foreach ($banners as $b)
        <a href="{{ $href ?? \App\Support\Presenters\HomeLayout::bannerUrl($b) }}" class="hero-slide {{ $loop->first ? 'is-active' : '' }}"><span class="slide-bg"><x-banner-media :banner="$b" :lazy="! $loop->first || ! $first" /></span></a>
    @endforeach
    @if (count($banners) > 1)
        <div class="hero-dots" role="tablist">@foreach ($banners as $b)<button type="button" data-slide="{{ $loop->index }}" aria-label="Slide {{ $loop->iteration }}" class="hero-dot {{ $loop->first ? 'is-active' : '' }}"></button>@endforeach</div>
    @endif
</section>
@once
    @push('scripts')
        <script src="{{ \App\Helpers\Asset::v('assets/js/modules/carousel.js') }}"></script>
    @endpush
@endonce
