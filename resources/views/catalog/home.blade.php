@extends('layouts.app')

@section('title', 'TakshAllInOne - Premium Festive E-Commerce | Groceries, Quick Delivery & Services')
@section('page', 'home')

@section('content')

    @if ($festival)@include('catalog.home.festival')@endif
    @include('catalog.home.sections')
    @if ($offerPopups)<script type="application/json" id="offer-popups">@json($offerPopups)</script>@endif

@endsection

@push('scripts')

    <script src="{{ \App\Helpers\Asset::v('assets/js/modules/home.js') }}"></script>
    @if ($offerPopups)<script src="{{ \App\Helpers\Asset::v('assets/js/modules/offer-popup.js') }}"></script>@endif

@endpush
