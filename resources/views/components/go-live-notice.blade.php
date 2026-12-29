{{-- Not sold at the customer's pincode: why, and "Try another pincode". :problem is a GoLiveService answer plus product_id or vendor_id. --}}
@props(['problem'])
<div {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-x-4 gap-y-3 rounded-2xl bg-amber-50 border border-amber-200 px-4 py-3']) }} role="status">
    <p class="flex items-start gap-2.5 flex-1 basis-60 text-sm font-semibold text-amber-900"><i data-lucide="map-pin-off" class="w-5 h-5 shrink-0 text-amber-600"></i><span>{{ $problem['message'] }}</span></p>
    <button type="button" data-go-live='@json($problem)' class="min-h-[44px] px-4 rounded-xl bg-white border border-amber-300 hover:bg-amber-100 text-amber-900 text-xs font-extrabold transition">Try another pincode</button>
</div>
