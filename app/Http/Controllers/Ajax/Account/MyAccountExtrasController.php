<?php

namespace App\Http\Controllers\Ajax\Account;

use App\Http\Controllers\Controller;
use App\Services\Account\MyCouponService;
use App\Services\Account\ReferralService;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /coupons/mine and GET /referral - same paths and payloads as the Taksh API (My Coupons, Refer & Earn). */
class MyAccountExtrasController extends Controller
{
    use ApiResponseTrait;

    public function coupons(Request $request, MyCouponService $coupons): JsonResponse
    {
        return $this->success($coupons->forUser($request->user()), 'Coupons fetched successfully');
    }

    public function referral(Request $request, ReferralService $referrals): JsonResponse
    {
        return $this->success($referrals->show($request->user()), 'Referral details fetched');
    }
}
