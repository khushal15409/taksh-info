<?php

namespace App\Http\Controllers\Ajax\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Vendor;
use App\Services\GoLiveService;
use App\Services\Quick\QuickLocation;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Is it available at this pincode, and where else is it (the "Try another pincode" sheet)? */
class GoLiveController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly GoLiveService $goLive, private readonly QuickLocation $location) {}

    /** POST /go-live/pincode {pincode} */
    public function pincode(Request $request): JsonResponse
    {
        $v = $request->validate(['pincode' => ['required', 'string', 'max:10']]);

        return $this->success($this->goLive->ready() ? $this->goLive->pincode($v['pincode']) : ['standard' => ['available' => true], 'quick' => ['available' => true]], 'api.go_live.checked');
    }

    /** POST /go-live/variant {product_variant_id}: at the customer's place, before Buy Now */
    public function variant(Request $request): JsonResponse
    {
        $v = $request->validate(['product_variant_id' => ['required', 'integer']]);
        $variant = ProductVariant::query()->with('product')->find((int) $v['product_variant_id']);
        $problem = $this->goLive->problem($variant?->status === 'active' ? $variant->product : null, $this->location->for($request));

        return $this->success(['product_id' => $variant?->product_id] + ($problem ?? ['available' => true, 'code' => null]), 'api.go_live.checked');
    }

    /** GET /go-live/products/{id}/pincodes */
    public function productPincodes(int $id): JsonResponse
    {
        $product = Product::query()->where('status', 'active')->where('approval_status', 'approved')->find($id);

        return $this->pincodes($product ? Vendor::query()->find($product->vendor_id) : null, (bool) $product?->is_express_30);
    }

    /** GET /go-live/vendors/{id}/pincodes?delivery_type= */
    public function vendorPincodes(Request $request, int $id): JsonResponse
    {
        return $this->pincodes(Vendor::query()->find($id), $request->query('delivery_type') === '30_min');
    }

    private function pincodes(?Vendor $vendor, bool $isQuick): JsonResponse
    {
        return $this->success([
            'go_live_enforced' => $this->goLive->enforced($isQuick),
            'delivery_type' => $isQuick ? '30_min' : 'normal',
            'pincodes' => $this->goLive->livePincodes($vendor, $isQuick),
        ], 'api.go_live.pincodes_fetched');
    }
}
