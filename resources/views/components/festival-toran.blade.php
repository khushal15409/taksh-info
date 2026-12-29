{{-- The festival strip hanging under the header, and the animation over the page (festival.js), as in the app. --}}
@props(['festival', 'home' => false])
<div class="festival-toran" aria-hidden="true" style="--f1: {{ $festival['colors'][0] }}; --f2: {{ $festival['colors'][1] }}; --f3: {{ $festival['colors'][2] }}"></div>
@if ($festival['animation'] === 'everywhere' || ($festival['animation'] === 'home' && $home))
    @push('scripts')
        <script src="{{ \App\Helpers\Asset::v('assets/js/festival.js') }}" data-effect="{{ $festival['effect'] }}" data-colors="{{ implode(',', $festival['colors']) }}"></script>
    @endpush
@endif
