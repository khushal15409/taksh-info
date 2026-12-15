<?php

namespace App\Http\Controllers\Web\Catalog;

use App\Http\Controllers\Web\WebController;
use App\Services\Common\CommonCatalogService;
use App\Services\Common\LocationContext;
use App\Services\Quick\QuickLocation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The app's Categories screens on the website (taksh-admin's /common/categories and /common/products):
 *  - /categories        every parent category with something to show at the delivery place, with its sub-categories;
 *  - /categories/{key}  one category's products (a parent lists its sub-categories' products too), Quick first, then the nearest seller.
 * Each product is shown in the version (Quick / Standard) the customer can get at the delivery place picked in the header.
 */
class CategoryPageController extends WebController
{
    private const PER_PAGE = 24;

    public function __construct(
        private readonly CommonCatalogService $catalog,
        private readonly QuickLocation $location,
    ) {}

    public function index(Request $request): View
    {
        try {
            $ctx = $this->context($request);
            $categories = $this->catalog->categories($ctx);
        } catch (\Throwable $e) {
            report($e);
            $categories = [];
        }

        return $this->page('catalog.categories', [
            'categories' => $categories,
            'quickServiceable' => isset($ctx) && $ctx->quickServiceable(),
            'place' => $this->location->current($request)['label'] ?? '',
        ]);
    }

    /** All products (/products): where the app's "View All" on a product section and a banner tap go - the common list, no filter. */
    public function all(Request $request): View
    {
        try {
            $ctx = $this->context($request);
            $products = $this->catalog->products($ctx, null, null, null, self::PER_PAGE, max(1, $request->integer('page', 1)));
        } catch (\Throwable $e) {
            report($e);
            $products = new \Illuminate\Pagination\LengthAwarePaginator([], 0, self::PER_PAGE);
        }
        $products->withPath(route('products'));

        return $this->page('catalog.category', [
            'category' => null,
            'parent' => null,
            'chips' => collect(),
            'strip' => $this->strip($ctx ?? null),
            'products' => $products,
            'quickServiceable' => isset($ctx) && $ctx->quickServiceable(),
            'place' => $this->location->current($request)['label'] ?? '',
        ]);
    }

    public function show(Request $request, int $id): View|Response
    {
        try {
            $category = $this->catalog->category($id);
        } catch (\Throwable $e) {
            report($e);
            $category = null;
        }
        if (! $category) {
            return $this->notFound('errors.404');
        }

        // A sub-category page shows its parent's other sub-categories as chips (as the app's category screen does).
        $parent = $category->parent_id ? $this->catalog->category((int) $category->parent_id) : null;
        $chips = ($parent ?? $category)->children;

        try {
            $ctx = $this->context($request);
            $products = $this->catalog->products($ctx, $category->id, null, null, self::PER_PAGE, max(1, $request->integer('page', 1)));
        } catch (\Throwable $e) {
            report($e);
            $products = new \Illuminate\Pagination\LengthAwarePaginator([], 0, self::PER_PAGE);
        }
        $products->withPath(route('category', $category->id));

        return $this->page('catalog.category', [
            'category' => $category,
            'parent' => $parent ?? $category,
            'chips' => $chips,
            'strip' => $this->strip($ctx ?? null),
            'products' => $products,
            'quickServiceable' => isset($ctx) && $ctx->quickServiceable(),
            'place' => $this->location->current($request)['label'] ?? '',
        ]);
    }

    /** The row of parent categories at the top of the products screen (as the app's category screen shows). */
    private function strip(?LocationContext $ctx): array
    {
        if (! $ctx) {
            return [];
        }
        try {
            return $this->catalog->categories($ctx);
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    private function context(Request $request): LocationContext
    {
        $where = $this->location->for($request);

        return $this->catalog->context($where['latitude'], $where['longitude'], $where['pincode']);
    }
}
