<?php

namespace App\Http\Controllers\Web\Account;

use App\Http\Controllers\Web\WebController;
use App\Models\AppReview;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Rate & Review Taksh (the app's Profile > Rate & Review Taksh): once per customer. */
class AppReviewController extends WebController
{
    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate(
            ['rating' => 'required|integer|between:1,5', 'review' => 'nullable|string|max:1000'],
            ['rating.*' => 'Please choose a rating from 1 to 5 stars.'],
        );
        $userId = $request->user()->id;

        try {
            $new = ! AppReview::where('user_id', $userId)->exists() && AppReview::create([
                'user_id' => $userId, 'rating' => (int) $v['rating'], 'review' => trim((string) ($v['review'] ?? '')) ?: null,
                'platform' => 'web', 'is_visible' => true,
            ]);
        } catch (UniqueConstraintViolationException) {   // two taps at once
            $new = false;
        }

        return $this->redirectWith('profile', $new ? 'success' : 'error', __($new ? 'api.app_review_submitted' : 'api.app_review_already_submitted'), ['tab' => 'rate']);
    }
}
