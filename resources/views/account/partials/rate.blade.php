{{-- Rate & Review Taksh (the app's Profile > Rate & Review Taksh): once per customer. --}}
<h2 class="text-xl font-extrabold text-gray-900">Rate &amp; Review Taksh</h2>
@if ($appReview)
    <div class="max-w-xl rounded-3xl bg-gradient-to-br from-amber-50 to-orange-50 border border-orange-100 p-6 sm:p-8 text-center space-y-3">
        <div class="flex justify-center gap-1"><x-stars :rating="$appReview->rating" size="w-8 h-8" /></div>
        <p class="text-lg font-extrabold text-gray-900">Thank you for rating Taksh!</p>
        @if ($appReview->review)<p class="text-sm text-gray-600 break-words">“{{ $appReview->review }}”</p>@endif
        <p class="text-xs text-gray-500">Rated on {{ $appReview->created_at?->format('j M Y') }}</p>
    </div>
@else
    <form method="POST" action="{{ route('profile.rate') }}" data-lock class="max-w-xl space-y-5">
        @csrf
        <fieldset class="rounded-3xl bg-gradient-to-br from-amber-50 to-orange-50 border border-orange-100 p-5 sm:p-8 text-center">
            <legend class="sr-only">Your rating</legend>
            <p class="text-lg font-extrabold text-gray-900">How do you like Taksh?</p>
            <p class="text-xs text-gray-500 mt-1">You can rate Taksh only once.</p>
            <div class="star-input mt-4">
                @for ($i = 5; $i >= 1; $i--)
                    <input type="radio" id="rate-{{ $i }}" name="rating" value="{{ $i }}" required @checked((int) old('rating') === $i)>
                    <label for="rate-{{ $i }}" aria-label="{{ $i }} out of 5 stars"><i data-lucide="star" class="w-9 h-9"></i></label>
                @endfor
            </div>
            @error('rating')<p class="text-xs text-red-500 mt-2">{{ $message }}</p>@enderror
        </fieldset>
        <div class="text-xs">
            <label for="rate-review" class="font-bold text-gray-500">Write your review (optional)</label>
            <textarea id="rate-review" name="review" rows="4" maxlength="1000" class="field mt-1" placeholder="What do you like, and what can we do better?">{{ old('review') }}</textarea>
            @error('review')<p class="text-red-500 mt-1">{{ $message }}</p>@enderror
        </div>
        <button class="w-full sm:w-auto bg-brand-500 hover:bg-brand-600 text-white font-bold text-sm px-8 py-3 rounded-2xl transition disabled:opacity-60">Submit Review</button>
    </form>
@endif
