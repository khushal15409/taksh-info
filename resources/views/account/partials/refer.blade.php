{{-- Refer & Earn (the app's Profile > Refer & Earn): my code, the share message, what I and my friend get, my referrals. --}}
<h2 class="text-xl font-extrabold text-gray-900">Refer &amp; Earn</h2>
@if (empty($referral['enabled']))
    <x-empty-state emoji="🎁" title="Refer & Earn is not running right now" text="Check back soon - you'll be able to invite friends and earn rewards here." />
@else
    @php($r = $referral)
    <div class="rounded-3xl p-6 bg-gradient-to-r from-brand-500 to-orange-400 text-white mt-5 space-y-4">
        <div>
            <p class="text-sm font-bold opacity-90">Invite friends to Taksh</p>
            <p class="text-2xl font-extrabold">@if ($r['reward_text'])Get a {{ $r['reward_text'] }}@else Share the love @endif</p>
            <p class="text-xs opacity-90 mt-1">for every friend who joins with your code{{ $r['friend_reward_text'] ? ' - your friend gets a '.$r['friend_reward_text'].' too' : '' }}.</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <span class="bg-white/20 border border-white/40 border-dashed rounded-2xl px-5 py-3 font-mono text-xl font-extrabold tracking-widest">{{ $r['code'] }}</span>
            <button type="button" data-copy="{{ $r['code'] }}" class="bg-white text-brand-600 font-bold text-xs px-4 py-3 rounded-xl inline-flex items-center gap-1.5"><i data-lucide="copy" class="w-4 h-4"></i>Copy code</button>
            <button type="button" data-share-text="{{ $r['share_text'] }}" class="bg-gray-900/80 hover:bg-gray-900 text-white font-bold text-xs px-4 py-3 rounded-xl inline-flex items-center gap-1.5"><i data-lucide="share-2" class="w-4 h-4"></i>Invite friends</button>
            <a href="https://wa.me/?text={{ rawurlencode($r['share_text']) }}" target="_blank" rel="noopener" class="bg-emerald-500 hover:bg-emerald-600 text-white font-bold text-xs px-4 py-3 rounded-xl inline-flex items-center gap-1.5"><i data-lucide="message-circle" class="w-4 h-4"></i>WhatsApp</a>
        </div>
    </div>

    @if ($r['can_apply_code'])
        <form method="POST" action="{{ route('profile.referral-code') }}" data-lock class="rounded-3xl border border-dashed border-orange-300 bg-orange-50/50 p-5 mt-5 text-xs">
            @csrf
            <label for="ref-code" class="block text-sm font-extrabold text-gray-900">Have a referral code?</label>
            <p id="ref-code-hint" class="text-gray-500 mt-0.5">Got a code from a friend? Enter it before your first order.</p>
            <div class="flex flex-col sm:flex-row gap-2 mt-3">
                <input id="ref-code" name="code" value="{{ old('code') }}" required maxlength="20" autocomplete="off" autocapitalize="characters" aria-describedby="ref-code-hint" class="field uppercase">
                <button class="shrink-0 bg-brand-500 hover:bg-brand-600 text-white font-bold px-6 py-3 rounded-xl transition disabled:opacity-60">Apply code</button>
            </div>
            @error('code')<p class="text-red-500 mt-1">{{ $message }}</p>@enderror
        </form>
    @endif

    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mt-5">
        @foreach ([['Invited', $r['stats']['invited'], 'users'], ['Rewarded', $r['stats']['rewarded'], 'badge-check'], ['In review', $r['stats']['in_review'], 'hourglass'], [$r['reward_kind'] === 'points' ? 'Points earned' : 'Coupons earned', $r['reward_kind'] === 'points' ? rtrim(rtrim(number_format($r['stats']['points_earned'], 2, '.', ''), '0'), '.') : $r['stats']['coupons_earned'], 'gift']] as [$label, $value, $icon])
            <div class="rounded-2xl border border-gray-100 p-4"><i data-lucide="{{ $icon }}" class="w-5 h-5 text-brand-500"></i><div class="text-xl font-extrabold text-gray-900 mt-1">{{ $value }}</div><div class="text-[11px] text-gray-400 font-semibold">{{ $label }}</div></div>
        @endforeach
    </div>

    <div class="mt-6">
        <h3 class="font-extrabold text-gray-900 mb-3">How it works</h3>
        <ol class="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs text-gray-600">
            <li class="rounded-2xl bg-orange-50/60 p-4"><b class="block text-gray-900 mb-1">1. Share your code</b>Send your invite to friends who are new to Taksh.</li>
            <li class="rounded-2xl bg-orange-50/60 p-4"><b class="block text-gray-900 mb-1">2. Friend signs up</b>They enter your code when they log in to Taksh for the first time.</li>
            <li class="rounded-2xl bg-orange-50/60 p-4"><b class="block text-gray-900 mb-1">3. You both earn</b>Your reward is added once the referral is approved.</li>
        </ol>
    </div>

    <div class="mt-6">
        <h3 class="font-extrabold text-gray-900 mb-3">My referrals</h3>
        <div class="space-y-2">
            @forelse ($r['referrals'] as $f)
                <div class="flex flex-wrap items-center gap-3 p-3 rounded-2xl border border-gray-100">
                    <span class="w-10 h-10 rounded-full bg-orange-100 text-brand-600 font-extrabold flex items-center justify-center">{{ mb_substr($f['name'], 0, 1) }}</span>
                    <div class="flex-1 min-w-[140px]"><div class="text-sm font-bold text-gray-800">{{ $f['name'] }}</div><div class="text-[11px] text-gray-400">{{ $f['mobile'] }}@if ($f['date']) • {{ \Illuminate\Support\Carbon::parse($f['date'])->format('j M Y') }}@endif</div></div>
                    @if ($f['reward_text'])<span class="text-xs font-bold text-emerald-600">+ {{ $f['reward_text'] }}</span>@endif
                    <span class="text-[10px] font-extrabold px-2 py-0.5 rounded-full {{ ['rewarded' => 'bg-emerald-100 text-emerald-700', 'review' => 'bg-amber-100 text-amber-700', 'rejected' => 'bg-red-50 text-red-500'][$f['status']] ?? 'bg-gray-100 text-gray-500' }}">{{ ucfirst($f['status'] === 'review' ? 'in review' : $f['status']) }}</span>
                </div>
            @empty
                <p class="text-sm text-gray-400 py-6 text-center">No referrals yet - share your code to get started.</p>
            @endforelse
        </div>
    </div>
@endif
