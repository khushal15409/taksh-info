<?php

namespace App\Http\Controllers\Ajax\Common;

use App\Http\Controllers\Controller;
use App\Services\Common\CommonCatalogService;
use App\Services\Common\LocationContext;
use App\Services\ImageSearch\ImageProductRecognizer;
use App\Services\Quick\QuickLocation;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The common screens' JSON - same paths and payloads as taksh-admin's Api\CommonCatalogController (the app's home, categories,
 * listing and search). Without latitude / longitude / pincode the place this browser picked (or the default address) is used.
 */
class CommonCatalogController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly CommonCatalogService $catalog,
        private readonly QuickLocation $location,
    ) {}

    /** GET /app/home-config */
    public function homeConfig(): JsonResponse
    {
        return $this->success($this->catalog->homeConfig(), 'OK');
    }

    /** GET /common/dashboard?latitude=&longitude=&pincode=&device_type= */
    public function dashboard(Request $request): JsonResponse
    {
        $request->validate(['device_type' => 'nullable|in:mobile,desktop']);

        return $this->success($this->catalog->dashboard($this->locationFrom($request), $request->input('device_type', CommonCatalogService::WEB_DEVICE)), 'api.dashboard.loaded');
    }

    /** GET /common/categories */
    public function categories(Request $request): JsonResponse
    {
        $ctx = $this->locationFrom($request);

        return $this->success(['quick_serviceable' => $ctx->quickServiceable(), 'categories' => $this->catalog->categories($ctx)], 'api.categories_fetched');
    }

    /** GET /common/products?category_id=&vendor_id=&search=&page=&limit= */
    public function products(Request $request): JsonResponse
    {
        $request->validate([
            'category_id' => 'nullable|integer|min:1',
            'vendor_id' => 'nullable|integer|min:1',
            'search' => 'nullable|string|max:100',
            'limit' => 'nullable|integer|min:1',
        ]);
        $ctx = $this->locationFrom($request);
        $page = $this->catalog->products(
            $ctx,
            $request->filled('category_id') ? (int) $request->input('category_id') : null,
            $request->filled('vendor_id') ? (int) $request->input('vendor_id') : null,
            $request->input('search'),
            (int) $request->input('limit', 20),
        );

        return $this->success(array_merge($page->toArray(), ['quick_serviceable' => $ctx->quickServiceable()]), 'api.products_fetched');
    }

    /** GET /common/search?keyword=&limit=&vendor_id= */
    public function search(Request $request): JsonResponse
    {
        $request->validate([
            'keyword' => 'required|string|min:1|max:100',
            'limit' => 'nullable|integer|min:1',
            'vendor_id' => 'nullable|integer|min:1',
        ]);
        $ctx = $this->locationFrom($request);
        $cards = $this->catalog->search(
            $ctx,
            (string) $request->input('keyword'),
            $request->filled('vendor_id') ? (int) $request->input('vendor_id') : null,
            (int) $request->input('limit', 20),
        );

        return $this->success([
            'keyword' => (string) $request->input('keyword'),
            'count' => count($cards),
            'quick_serviceable' => $ctx->quickServiceable(),
            'data' => $cards,
        ], 'api.products_fetched');
    }

    /**
     * POST /common/image-search (multipart: image, limit, vendor_id): what the photo shows is searched like typed words; when that finds
     * nothing, broader words are tried in turn. The photo is not stored.
     */
    public function imageSearch(Request $request, ImageProductRecognizer $recognizer): JsonResponse
    {
        $request->validate([
            'image' => 'required|file|mimes:jpeg,jpg,png,webp|max:8192',
            'limit' => 'nullable|integer|min:1',
            'vendor_id' => 'nullable|integer|min:1',
        ]);
        if (! ImageProductRecognizer::configured()) {
            return $this->error('api.image_search_unavailable', 503);
        }
        $ctx = $this->locationFrom($request);
        $seen = $recognizer->recognize($request->file('image'));
        if (! $seen['ok']) {
            return $this->error('api.image_search_failed', 502);
        }
        if (! $seen['is_product']) {
            return $this->success(['keyword' => '', 'detected' => null, 'count' => 0, 'quick_serviceable' => $ctx->quickServiceable(), 'data' => []], 'api.image_search_no_product');
        }

        $keyword = $seen['query'];
        $cards = [];
        foreach ([$seen['query'], ...$seen['alternatives']] as $phrase) {
            $cards = $this->catalog->search($ctx, $phrase, $request->filled('vendor_id') ? (int) $request->input('vendor_id') : null, (int) $request->input('limit', 20));
            if ($cards !== []) {
                $keyword = $phrase;
                break;
            }
        }

        return $this->success([
            'keyword' => $keyword,
            'detected' => ['label' => $seen['label'], 'query' => $seen['query'], 'alternatives' => $seen['alternatives']],
            'count' => count($cards),
            'quick_serviceable' => $ctx->quickServiceable(),
            'data' => $cards,
        ], 'api.products_fetched');
    }

    /** GET /common/products/{id}/resolve */
    public function resolve(Request $request, int $id): JsonResponse
    {
        return $this->success($this->catalog->resolve($id, $this->locationFrom($request)), 'OK');
    }

    private function locationFrom(Request $request): LocationContext
    {
        $request->validate([
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'pincode' => 'nullable|string|max:10',
        ]);

        if ($request->filled('latitude') || $request->filled('pincode')) {
            return $this->catalog->context($request->input('latitude'), $request->input('longitude'), $request->input('pincode'));
        }

        $where = $this->location->for($request);

        return $this->catalog->context($where['latitude'], $where['longitude'], $where['pincode']);
    }
}
