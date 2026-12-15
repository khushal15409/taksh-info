{{-- Delete Account (the app's Profile > Delete Account): same rules as the app - refused while an order is open or points are in the wallet. --}}
<h2 class="text-xl font-extrabold text-gray-900">Delete Account</h2>
<div class="mt-5 space-y-5 max-w-2xl">
    <div class="rounded-2xl border border-red-100 bg-red-50/50 p-5 text-sm text-gray-700 space-y-2">
        <p class="font-bold text-red-600 flex items-center gap-2"><i data-lucide="triangle-alert" class="w-4 h-4"></i>This cannot be undone</p>
        <ul class="list-disc pl-5 space-y-1 text-xs">
            <li>Your profile, saved addresses, cart, wishlist, notifications and saved bank details are removed.</li>
            <li>Past orders, invoices and payment records are kept as the law requires, but no longer show your name or number.</li>
            <li>You are logged out everywhere - on this website and in the app.</li>
            <li>You can sign up again later with the same mobile number; it starts as a new account.</li>
        </ul>
    </div>

    @if ($deleteBlocker)
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-800 flex gap-3"><i data-lucide="info" class="w-5 h-5 shrink-0"></i><span>{{ $deleteBlocker }}</span></div>
    @else
        <form method="POST" action="{{ route('profile.delete-account') }}" data-lock class="space-y-4 text-xs">
            @csrf
            <label class="flex items-start gap-2 font-semibold text-gray-700"><input type="checkbox" name="confirm" value="1" required class="mt-0.5 accent-red-500"> I understand that my account will be deleted permanently.</label>
            <label class="block font-semibold text-gray-700">Type <b>DELETE</b> to confirm
                <input type="text" name="confirm_text" required autocomplete="off" pattern="DELETE" class="mt-1 w-full max-w-xs border border-gray-200 rounded-xl px-3 py-2.5 focus:outline-none focus:border-red-400">
            </label>
            @error('confirm_text')<p class="text-red-500">Please type DELETE in capital letters.</p>@enderror
            @error('confirm')<p class="text-red-500">Please tick the box to confirm.</p>@enderror
            <button class="bg-red-500 hover:bg-red-600 text-white font-bold px-5 py-3 rounded-xl inline-flex items-center gap-2"><i data-lucide="user-x" class="w-4 h-4"></i>Delete my account</button>
        </form>
    @endif
</div>
