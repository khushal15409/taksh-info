<?php

namespace App\Http\Controllers\Web\Account;

use App\Http\Controllers\Web\WebController;
use App\Services\Account\ReferralCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** "Have a referral code?" on Refer & Earn: a new customer enters a friend's code before their first order. */
class ReferralCodeController extends WebController
{
    public function store(Request $request, ReferralCodeService $codes): RedirectResponse
    {
        $request->validate(['code' => 'required|string|max:20'], ['code.*' => 'Enter a valid referral code.']);

        try {
            $result = $codes->apply($request->user(), $request->input('code'), $request->ip(), false);
        } catch (\Throwable $e) {
            report($e);
            $result = ['ok' => false, 'message' => 'The referral code could not be applied right now.'];
        }

        return $this->redirectWith('profile', $result['ok'] ? 'success' : 'error', $result['message'], ['tab' => 'refer']);
    }
}
