<?php

namespace App\Repositories\Eloquent;

use App\Helpers\QuickDelivery;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Vendor;
use App\Repositories\Contracts\ShopRepositoryInterface;
use App\Services\Common\LocationContext;
use App\Services\Common\ProductVariantResolver;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ShopRepository implements ShopRepositoryInterface
{
    /** @var \WeakMap<LocationContext, array<int, int>> */
    private \WeakMap $quickSellers;

    public function __construct(private readonly ProductVariantResolver $resolver)
    {
        $this->quickSellers = new \WeakMap;
    }

    public function paginate(LocationContext $ctx, string $q, array $categoryIds, string $sort, int $perPage): LengthAwarePaginator
    {
        $query = $this->listed($ctx, true);

        if ($q !== '') {
            $like = '%'.addcslashes($q, '\\%_').'%';
            $query->where(fn ($w) => $w->where('shop_name', 'like', $like)->orWhere('vendor_name', 'like', $like));
        }

        if ($categoryIds) {
            $ids = array_values(array_unique(array_map('intval', $categoryIds)));
            $query->where(function ($w) use ($ids) {
                $w->whereExists(fn ($e) => $e->selectRaw('1')->from('products as cp')
                    ->whereColumn('cp.vendor_id', 'vendors.id')->where('cp.status', 'active')->where('cp.approval_status', 'approved')
                    ->whereIn('cp.category_id', $ids));
                foreach ($ids as $id) {
                    $w->orWhereRaw('FIND_IN_SET(?, REPLACE(vendors.category_id, " ", ""))', [$id]);
                }
            });
        }

        // open shops first, the closed ones after them
        $query->orderByRaw("(vendors.store_status <> 'closed' AND product_count > 0) DESC");

        match (true) {
            $sort === 'name' => $query->orderByRaw('COALESCE(NULLIF(shop_name, ""), vendor_name) asc'),
            $sort === 'newest' => $query->orderByDesc('vendors.id'),
            $sort !== 'popular' && $ctx->lat !== null => $query->orderByRaw('distance_km IS NULL')->orderBy('distance_km'),
            default => $query->orderByDesc('product_count'),
        };

        return $query->orderBy('vendors.id')->paginate($perPage);
    }

    public function find(int $id, LocationContext $ctx): ?Vendor
    {
        return $this->listed($ctx, false)->whereKey($id)->first();
    }

    public function near(array $ids, LocationContext $ctx): Collection
    {
        return $this->listed($ctx, true)->whereIn('vendors.id', $ids)->get()->keyBy(fn ($v) => (int) $v->id);
    }

    public function ratings(array $vendorIds): array
    {
        if ($vendorIds === []) {
            return [];
        }

        return DB::table('product_reviews')
            ->join('products', 'products.id', '=', 'product_reviews.product_id')
            ->whereIn('products.vendor_id', $vendorIds)->where('product_reviews.is_approved', true)
            ->groupBy('products.vendor_id')
            ->selectRaw('products.vendor_id as vid, COUNT(*) as total, AVG(product_reviews.rating) as average')
            ->get()->mapWithKeys(fn ($r) => [(int) $r->vid => ['average' => round((float) $r->average, 1), 'total' => (int) $r->total]])->all();
    }

    public function categoryNames(array $vendorIds, int $limit = 3): array
    {
        if ($vendorIds === []) {
            return [];
        }

        // the categories their products are in, most products first
        $fromProducts = DB::table('products')->join('categories', 'categories.id', '=', 'products.category_id')
            ->whereIn('products.vendor_id', $vendorIds)->where('products.status', 'active')->where('products.approval_status', 'approved')
            ->groupBy('products.vendor_id', 'categories.id', 'categories.name')
            ->orderByRaw('COUNT(*) desc')
            ->get(['products.vendor_id as vid', 'categories.name as name']);

        $out = [];
        foreach ($fromProducts as $r) {
            $out[(int) $r->vid][] = $r->name;
        }

        // the store categories the vendor chose at registration come first
        $chosen = Vendor::query()->whereIn('id', $vendorIds)->whereNotNull('category_id')->pluck('category_id', 'id');
        $ids = $chosen->flatMap(fn ($csv) => $this->idsIn($csv))->unique()->values()->all();
        $names = $ids ? DB::table('categories')->whereIn('id', $ids)->pluck('name', 'id') : collect();
        foreach ($chosen as $vid => $csv) {
            $mine = collect($this->idsIn($csv))->map(fn ($id) => $names[$id] ?? null)->filter()->all();
            $out[(int) $vid] = array_merge($mine, $out[(int) $vid] ?? []);
        }

        return array_map(fn ($list) => array_slice(array_values(array_unique($list)), 0, $limit), $out);
    }

    public function previewImages(array $vendorIds, int $limit = 4): array
    {
        if ($vendorIds === []) {
            return [];
        }

        $rows = ProductImage::query()
            ->join('products', 'products.id', '=', 'product_images.product_id')
            ->whereIn('products.vendor_id', $vendorIds)->where('products.status', 'active')->where('products.approval_status', 'approved')
            ->select('product_images.*', 'products.vendor_id as shop_vendor_id')
            ->orderByDesc('product_images.is_primary')->orderBy('product_images.sort_order')->orderBy('product_images.id')
            ->get();

        $out = [];
        foreach ($rows as $img) {
            $vid = (int) $img->shop_vendor_id;
            $url = $img->image_url;
            if ($url && count($out[$vid] ?? []) < $limit && ! in_array($url, $out[$vid] ?? [], true)) {
                $out[$vid][] = $url;
            }
        }

        return $out;
    }

    public function visibleCounts(array $vendorIds, LocationContext $ctx): array
    {
        if ($vendorIds === []) {
            return [];
        }

        return $this->visible($vendorIds, $ctx)->groupBy('products.vendor_id')
            ->selectRaw('products.vendor_id as vid, COUNT(*) as n')
            ->pluck('n', 'vid')->map(fn ($n) => (int) $n)->all();
    }

    public function visibleCategoryCounts(int $vendorId, LocationContext $ctx): array
    {
        return $this->visible([$vendorId], $ctx)->whereNotNull('products.category_id')->groupBy('products.category_id')
            ->selectRaw('products.category_id as cid, COUNT(*) as n')
            ->pluck('n', 'cid')->map(fn ($n) => (int) $n)->all();
    }

    public function categoryShopCounts(LocationContext $ctx): array
    {
        $shopIds = $this->listed($ctx, true)->pluck('vendors.id')->all();
        $per = [];   // vendor id => set of category ids

        foreach (DB::table('products')->whereIn('vendor_id', $shopIds)->where('status', 'active')->where('approval_status', 'approved')
            ->whereNotNull('category_id')->distinct()->get(['vendor_id', 'category_id']) as $r) {
            $per[(int) $r->vendor_id][(int) $r->category_id] = true;
        }

        foreach (Vendor::query()->whereIn('id', $shopIds)->whereNotNull('category_id')->pluck('category_id', 'id') as $vid => $csv) {
            foreach ($this->idsIn($csv) as $cid) {
                $per[(int) $vid][$cid] = true;
            }
        }

        $counts = [];
        foreach ($per as $cats) {
            foreach (array_keys($cats) as $cid) {
                $counts[$cid] = ($counts[$cid] ?? 0) + 1;
            }
        }

        return $counts;
    }

    public function categoryProductImages(int $vendorId): array
    {
        return ProductImage::query()
            ->join('products', 'products.id', '=', 'product_images.product_id')
            ->where('products.vendor_id', $vendorId)->where('products.status', 'active')->where('products.approval_status', 'approved')
            ->select('product_images.*', 'products.category_id as shop_category_id')
            ->orderByDesc('product_images.is_primary')->orderBy('product_images.sort_order')
            ->get()->unique('shop_category_id')
            ->mapWithKeys(fn ($img) => [(int) $img->shop_category_id => $img->image_url])->filter()->all();
    }

    /**
     * Approved shops with their product counts (a shop with nothing on sale is listed as Closed). With $nearOnly: within 10 km of the
     * customer's coordinates, or selling Quick here, or (a shop without a map location) in the customer's pincode; with a pincode alone,
     * the shops of that pincode. A shop without a GSTIN is left out in other states, unless it sells Quick here.
     */
    private function listed(LocationContext $ctx, bool $nearOnly)
    {
        $here = $ctx->lat !== null && $ctx->lng !== null;
        $point = [$ctx->lat, $ctx->lat, $ctx->lng];
        $quickSellers = $this->quickSellers($ctx);

        $query = Vendor::query()->where('vendors.status', 'approved');

        if ($nearOnly && $here) {
            $query->where(function ($w) use ($ctx, $point, $quickSellers) {
                $w->whereRaw('('.$this->distanceSql().') <= ?', [...$point, QuickDelivery::RADIUS_KM])
                    ->orWhereIn('vendors.id', $quickSellers);
                if ($ctx->pincode !== null) {
                    $w->orWhere(fn ($x) => $x->where('vendors.shop_pincode', $ctx->pincode)->whereRaw('('.$this->distanceSql().') IS NULL', $point));
                }
            });
        } elseif ($nearOnly) {
            $query->where('vendors.shop_pincode', $ctx->pincode);
        }

        $blocked = array_values(array_diff($ctx->gstBlockedVendorIds, $quickSellers));

        $query->when($blocked, fn ($q) => $q->whereNotIn('vendors.id', $blocked))
            ->select('vendors.*')
            ->selectSub($this->onSale()->where('products.is_express_30', false), 'standard_count')
            ->selectSub($this->onSale()->where('products.is_express_30', true), 'quick_count')
            ->selectSub($this->onSale(), 'product_count')
            ->selectRaw($this->cityExpr().' as loc_city')
            ->selectRaw($this->stateExpr().' as loc_state');

        return $here ? $query->selectRaw($this->distanceSql().' as distance_km', $point) : $query;
    }

    /** Shops with a Quick product this customer can order now. @return array<int, int> */
    private function quickSellers(LocationContext $ctx): array
    {
        return $this->quickSellers[$ctx] ??= $ctx->vendorIds === [] ? [] : $this->resolver->quickAvailable(Product::query(), $ctx->vendorIds)
            ->distinct()->pluck('products.vendor_id')->map(fn ($id) => (int) $id)->all();
    }

    private function visible(array $vendorIds, LocationContext $ctx)
    {
        return $this->resolver->visible(Product::query()->whereIn('products.vendor_id', $vendorIds), $ctx);
    }

    private function onSale()
    {
        return DB::table('products')->selectRaw('COUNT(*)')->whereColumn('products.vendor_id', 'vendors.id')
            ->where('products.status', 'active')->where('products.approval_status', 'approved');
    }

    /** Straight-line km from a point (3 placeholders: lat, lat, lng) to the shop; NULL when the shop has no location. */
    private function distanceSql(): string
    {
        return 'CASE WHEN vendors.shop_latitude IS NULL OR vendors.shop_longitude IS NULL OR (vendors.shop_latitude = 0 AND vendors.shop_longitude = 0) THEN NULL ELSE '
            .'12742 * ASIN(LEAST(1, SQRT(POWER(SIN(RADIANS(vendors.shop_latitude - ?) / 2), 2) + COS(RADIANS(?)) * COS(RADIANS(vendors.shop_latitude)) * POWER(SIN(RADIANS(vendors.shop_longitude - ?) / 2), 2)))) END';
    }

    /** The shop's city: the vendor record's, else the district of its pincode (taksh-admin's pincode directory). */
    private function cityExpr(): string
    {
        return 'COALESCE(NULLIF((SELECT c.name FROM cities c WHERE c.id = vendors.city_id), ""), '
            .'(SELECT p.district FROM pincodes p WHERE p.pincode = vendors.shop_pincode AND p.district IS NOT NULL ORDER BY p.id LIMIT 1))';
    }

    private function stateExpr(): string
    {
        return 'COALESCE(NULLIF((SELECT s.name FROM states s WHERE s.id = vendors.state_id), ""), '
            .'(SELECT p.statename FROM pincodes p WHERE p.pincode = vendors.shop_pincode AND p.statename IS NOT NULL ORDER BY p.id LIMIT 1))';
    }

    /** "3, 7,12" (vendors.category_id) as ids. @return list<int> */
    private function idsIn(mixed $csv): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $csv))));
    }
}
