{{-- What a banner shows: its video (no sound; played by carousel.js while on screen) or its picture. --}}
@props(['banner', 'lazy' => true])
@if (($banner['media_type'] ?? '') === 'video')<video src="{{ $banner['video_url'] }}" @if (! empty($banner['image_url'])) poster="{{ $banner['image_url'] }}" @endif aria-label="{{ ($banner['title'] ?? '') ?: 'Offer' }}" muted loop playsinline preload="metadata" data-banner-video></video>@else<img src="{{ $banner['image_url'] ?? '' }}" alt="{{ $banner['title'] ?? 'Offer' }}" @if ($lazy) loading="lazy" @endif>@endif
