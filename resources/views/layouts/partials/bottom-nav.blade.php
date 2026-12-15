{{-- Phones: the bottom menu (Home, Categories, Shops, Services; Orders and Profile are in the header's profile menu) with the raised bubble behind the open tab. --}}
@php $menu = \App\Support\Presenters\AppMenu::items(trim($__env->yieldContent('page', 'home'))); @endphp
<nav id="bottom-nav" class="md:hidden fixed inset-x-0 bottom-0 z-40 bg-white border-t border-line shadow-[0_-4px_16px_rgba(0,0,0,.06)] pb-[env(safe-area-inset-bottom)]" aria-label="Main menu">
    <div class="grid grid-cols-4 h-[64px]">
        @foreach ($menu as $item)
            <a href="{{ $item['href'] }}" @if ($item['active']) aria-current="page" @endif class="relative flex flex-col items-center justify-center gap-0.5 min-w-0 {{ $item['active'] ? 'text-brand-500' : 'text-ink-muted' }}">
                @if ($item['active'])<span class="absolute top-0 left-1/2 -translate-x-1/2 w-[26px] h-1 rounded-full bg-gradient-to-r from-[rgb(var(--cta))] to-brand-500 shadow-[0_0_8px_rgb(var(--b-500)/.5)]"></span>@endif
                <span class="w-[42px] h-[34px] rounded-[14px] flex items-center justify-center {{ $item['active'] ? 'bg-gradient-to-br from-[rgb(var(--cta))] to-brand-500 text-white shadow-[0_6px_12px_-4px_rgb(var(--b-500)/.6)]' : '' }}">
                    <i data-lucide="{{ $item['icon'] }}" class="w-[22px] h-[22px]"></i>
                </span>
                <span class="text-[10.5px] leading-none truncate max-w-full px-0.5 {{ $item['active'] ? 'font-black' : 'font-bold' }}">{{ $item['label'] }}</span>
            </a>
        @endforeach
    </div>
</nav>
