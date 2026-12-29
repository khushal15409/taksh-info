<?php

namespace App\Http\Controllers\Web\Account;

use App\Exceptions\AddressProblemException;
use App\Http\Controllers\Web\WebController;
use App\Http\Requests\Web\Account\UpdateProfilePageRequest;
use App\Http\Requests\Web\Orders\OrderFilters;
use App\Models\AppReview;
use App\Services\Account\AccountDeletionService;
use App\Services\Account\MyCouponService;
use App\Services\Account\ReferralCodeService;
use App\Services\Account\ReferralService;
use App\Services\AddressService;
use App\Services\Orders\OrderPageService;
use App\Services\Returns\ReturnService;
use App\Services\ProfileService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The account hub: profile details, saved addresses, orders and returns as tabs (?tab=). Profile and addresses are rendered here;
 * the order and return lists are still drawn by their own module scripts until those modules are moved (see the orders phase).
 */
class ProfilePageController extends WebController
{
    public const TABS = ['profile', 'addresses', 'orders', 'returns', 'coupons', 'refer', 'rate', 'delete'];

    public function __construct(
        private readonly ProfileService $profile,
        private readonly AddressService $addresses,
        private readonly OrderPageService $orders,
        private readonly ReturnService $returns,
        private readonly MyCouponService $coupons,
        private readonly ReferralService $referrals,
        private readonly ReferralCodeService $referralCodes,
        private readonly AccountDeletionService $deletion,
    ) {}

    public function show(Request $request): View
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'profile';
        $user = $request->user();

        $filters = OrderFilters::from($request);

        return $this->page('account.profile', [
            'tab' => $tab,
            'user' => $user,
            'addressBook' => $user && $tab === 'addresses' ? $this->addresses->list($user->id) : null,
            'filters' => $filters,
            'orders' => $user && $tab === 'orders' ? $this->orders->list($user, $filters->toService())->withPath(route('profile'))->appends(\App\Support\FilterToken::pageQuery('orders', $request, ['tab' => 'orders'])) : null,
            'returns' => $user && $tab === 'returns' ? $this->returnsPage($user, $request) : null,
            'myCoupons' => $user && $tab === 'coupons' ? $this->safely(fn () => $this->coupons->forUser($user), ['coupons' => [], 'active_count' => 0]) : null,
            'referral' => $user && $tab === 'refer' ? $this->safely(fn () => $this->referrals->show($user) + ['can_apply_code' => $this->referralCodes->canApply($user)], ['enabled' => false]) : null,
            'appReview' => $user && $tab === 'rate' ? AppReview::where('user_id', $user->id)->first() : null,
            'deleteBlocker' => $user && $tab === 'delete' ? $this->deleteBlocker($user) : null,
        ]);
    }

    /** POST /profile/delete-account: the signed-in customer deletes their own account (same rules as the app). */
    public function destroyAccount(Request $request): RedirectResponse
    {
        $request->validate(['confirm' => 'required|accepted', 'confirm_text' => 'required|in:DELETE']);
        $user = $request->user();

        if ($blocked = $this->deleteBlocker($user)) {
            return $this->redirectWith('profile', 'error', $blocked, ['tab' => 'delete']);
        }

        try {
            $this->deletion->delete($user);
        } catch (\Throwable $e) {
            report($e);

            return $this->redirectWith('profile', 'error', 'Your account could not be deleted right now. Please try again or contact support.', ['tab' => 'delete']);
        }

        \Illuminate\Support\Facades\Log::info('Customer account deleted (website)', ['user_id' => $user->id]);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->redirectWith('home', 'success', 'Your account has been deleted.');
    }

    /** Why the account cannot be deleted now (null: it can). If that cannot be checked, deletion is not offered. */
    private function deleteBlocker(\App\Models\User $user): ?string
    {
        try {
            return $this->deletion->blocker($user);
        } catch (\Throwable $e) {
            report($e);

            return 'We could not check your account right now. Please try again in a few minutes.';
        }
    }

    /** A tab's data; the tab still opens (empty) if it cannot be read. */
    private function safely(\Closure $read, array $fallback): array
    {
        try {
            return $read();
        } catch (\Throwable $e) {
            report($e);

            return $fallback;
        }
    }

    /** One page of the customer's returns (?page=), newest first. */
    private function returnsPage(\App\Models\User $user, Request $request): \Illuminate\Pagination\LengthAwarePaginator
    {
        $d = $this->returns->list($user, null);

        return (new \Illuminate\Pagination\LengthAwarePaginator($d['data'], $d['total'], $d['per_page'], $d['current_page'], ['path' => route('profile')]))->appends(['tab' => 'returns']);
    }

    public function update(UpdateProfilePageRequest $request): RedirectResponse
    {
        $this->profile->update($request->user(), $request->validated());

        return $this->redirectWith('profile', 'success', 'Profile Updated Successfully', ['tab' => 'profile']);
    }

    public function setDefaultAddress(Request $request, int $id): RedirectResponse
    {
        return $this->addressAction(fn () => $this->addresses->setDefault($request->user()->id, $id), 'Default address updated');
    }

    public function destroyAddress(Request $request, int $id): RedirectResponse
    {
        return $this->addressAction(fn () => $this->addresses->delete($request->user()->id, $id), 'Address removed');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $this->flash('success', 'Logged out');

        return redirect()->route('home');
    }

    /** Run an address change and come back to the list with the outcome. */
    private function addressAction(callable $change, string $done): RedirectResponse
    {
        try {
            $change();
        } catch (AddressProblemException $e) {
            return $this->redirectWith('profile', 'error', $this->message($e), ['tab' => 'addresses']);
        }

        return $this->redirectWith('profile', 'success', $done, ['tab' => 'addresses']);
    }

    private function message(\Throwable $e): string
    {
        return __($e->getMessage()) ?: $e->getMessage();
    }
}
