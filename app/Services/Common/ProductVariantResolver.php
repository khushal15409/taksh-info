<?php

namespace App\Services\Common;

use App\Helpers\QuickDelivery;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\Vendor;
use App\Models\VendorProduct;
use App\Services\PricingService;
use App\Services\Quick\QuickServiceability;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Which version of a product a customer sees on the common screens (home, categories, search, shop listing) - the same rules as
 * taksh-admin's App\Services\Catalog\ProductVariantResolver, which the app uses. One product group = its Quick and/or Standard
 * version (products.product_group_id). For one location:
 *
 *  1. The Quick version, when it can be ordered here now: a vendor within QuickDelivery::RADIUS_KM (or the shop's pincode) and free
 *     stock in that vendor's own stock row.
 *  2. Otherwise the Standard version, when it is listed (active, approved, active variant), its vendor delivers to the address pincode
 *     (Vendor::servesPincode) and, for a vendor without a GSTIN, the customer is in the vendor's state (GstStateRule).
 *  3. Otherwise nothing: the product is not shown.
 *
 * A card always names its own kind (is_express_30 / delivery_type), which decides the cart bucket.
 */
class ProductVariantResolver
{
    /** Free stock a Quick card shows at most. */
    public const QUICK_STOCK_CAP = 20;

    /** @var \WeakMap<LocationContext, array<int, float|false|null>>|null */
    private ?\WeakMap $kmMemo = null;

    public function __construct(
        private readonly QuickServiceability $serviceability,
        private readonly PricingService $pricing,
    ) {}

    /** Where the customer is, and which Quick vendors can serve them. */
    public function context(mixed $lat, mixed $lng, mixed $pincode = null): LocationContext
    {
        $pincode = QuickDelivery::normalizePincode($pincode);
        $coordsValid = QuickDelivery::validCoordinates($lat, $lng);
        $locationValid = $coordsValid || $pincode !== null;

        $vendorIds = $locationValid
            ? array_values(array_map('intval', $this->serviceability->vendorIds($coordsValid ? $lat : null, $coordsValid ? $lng : null, $pincode)))
            : [];

        $state = $locationValid ? GstStateRule::customerState($pincode, $lat, $lng) : null;

        return new LocationContext(
            $coordsValid ? (float) $lat : null,
            $coordsValid ? (float) $lng : null,
            $pincode,
            $locationValid,
            $vendorIds,
            $state,
            GstStateRule::blockedVendorIds($state),
        );
    }

    /** SQL for "the group key of this products row". */
    public static function groupKeySql(string $table = 'products'): string
    {
        return "COALESCE({$table}.product_group_id, {$table}.id)";
    }

    /** Products the admin allows in the Quick catalogue: active, approved, is_express_30, approved vendor, an active variant. */
    public function quickCatalogue(Builder $query): Builder
    {
        return $query->where('products.status', 'active')
            ->where('products.approval_status', 'approved')
            ->where('products.is_express_30', true)
            ->whereHas('vendor', fn ($v) => $v->where('status', 'approved'))
            ->whereHas('variants', fn ($v) => $v->where('status', 'active'));
    }

    /** Quick catalogue products orderable from one of $vendorIds now: free stock in the product's OWN vendor's row. */
    public function quickAvailable(Builder $query, array $vendorIds): Builder
    {
        return $this->quickCatalogue($query)
            ->whereIn('products.vendor_id', $vendorIds)
            ->whereHas('variants', function ($v) {
                $v->where('status', 'active')
                    ->whereHas('vendorProducts', function ($vp) {
                        $vp->whereColumn('vendor_products.vendor_id', 'products.vendor_id')
                            ->whereRaw('(vendor_products.stock_qty - vendor_products.reserved_qty) > 0');
                    });
            });
    }

    /** Restrict a Product query to the one visible version of each group (rules above). */
    public function visible(Builder $query, LocationContext $ctx): Builder
    {
        $quickGroups = $ctx->vendorIds === []
            ? null
            : $this->quickAvailable(Product::query()->selectRaw(self::groupKeySql().' as group_key'), $ctx->vendorIds)->toBase();

        return $query->where(function (Builder $q) use ($ctx, $quickGroups) {
            if ($quickGroups !== null) {
                $q->where(fn (Builder $quick) => $this->quickAvailable($quick, $ctx->vendorIds));
            }

            $q->orWhere(function (Builder $std) use ($ctx, $quickGroups) {
                $std->where('products.is_express_30', false)
                    ->where('products.status', 'active')
                    ->where('products.approval_status', 'approved')
                    ->whereHas('variants', fn ($v) => $v->where('status', 'active'));

                if ($quickGroups !== null) {
                    $std->whereRaw(self::groupKeySql().' NOT IN ('.$quickGroups->toSql().')', $quickGroups->getBindings());
                }

                if ($ctx->gstBlockedVendorIds !== []) {
                    $std->where(fn ($gst) => $gst->whereNull('products.vendor_id')
                        ->orWhereNotIn('products.vendor_id', $ctx->gstBlockedVendorIds));
                }

                if ($ctx->pincode !== null) {
                    $pincode = $ctx->pincode;
                    $std->where(function ($area) use ($pincode) {
                        $area->whereNull('products.vendor_id')
                            ->orWhereDoesntHave('vendor.pincodes')
                            ->orWhereHas('vendor.pincodes', fn ($p) => $p->where('pincodes.status', true)->where('pincodes.pincode', $pincode));
                    });
                }
            });
        });
    }

    /** Listing order: Quick first, then the nearest seller, then the Quick vendor rank. Adds ORDER BY keys only. */
    public function orderByNearest(Builder $query, LocationContext $ctx): Builder
    {
        $query->orderByDesc('products.is_express_30');

        if ($ctx->lat !== null && $ctx->lng !== null) {
            $k = cos(deg2rad($ctx->lat));
            $distance = '(SELECT (sv.shop_latitude - ?) * (sv.shop_latitude - ?)'
                .' + ((sv.shop_longitude - ?) * ?) * ((sv.shop_longitude - ?) * ?)'
                .' FROM vendors sv WHERE sv.id = products.vendor_id'
                .' AND sv.shop_latitude IS NOT NULL AND sv.shop_longitude IS NOT NULL'
                .' AND NOT (sv.shop_latitude = 0 AND sv.shop_longitude = 0))';
            $bindings = [$ctx->lat, $ctx->lat, $ctx->lng, $k, $ctx->lng, $k];

            $query->orderByRaw('CASE WHEN '.$distance.' IS NULL THEN 1 ELSE 0 END', $bindings)
                ->orderByRaw($distance, $bindings);
        }

        if ($ctx->vendorIds !== []) {
            $cases = '';
            $bindings = [];
            foreach (array_values($ctx->vendorIds) as $rank => $vendorId) {
                $cases .= ' WHEN ? THEN '.(int) $rank;
                $bindings[] = (int) $vendorId;
            }
            $query->orderByRaw('CASE products.vendor_id'.$cases.' ELSE '.count($ctx->vendorIds).' END', $bindings);
        }

        return $query;
    }

    /**
     * orderByNearest() for products already loaded: Quick first, nearest seller, Quick vendor rank, then $then, then the incoming order.
     *
     * @param  Collection<int, Product>  $products
     * @return Collection<int, Product>
     */
    public function sortNearest(Collection $products, LocationContext $ctx, ?callable $then = null): Collection
    {
        if ($products->count() < 2) {
            return $products->values();
        }

        $km = $this->shopDistances($products, $ctx);
        $quickRank = array_flip(array_map('intval', array_values($ctx->vendorIds)));
        $keyed = $products->values()->map(fn (Product $p, int $i) => [
            'product' => $p,
            'quick' => (bool) $p->is_express_30 ? 0 : 1,
            'km' => $p->vendor_id ? ($km[(int) $p->vendor_id] ?? null) : null,
            'rank' => $p->vendor_id ? ($quickRank[(int) $p->vendor_id] ?? PHP_INT_MAX) : PHP_INT_MAX,
            'then' => $then ? $then($p) : 0,
            'index' => $i,
        ])->all();

        usort($keyed, fn (array $a, array $b) => [$a['quick'], $a['km'] === null ? 1 : 0, $a['km'] ?? 0.0, $a['rank'], $a['then'], $a['index']]
            <=> [$b['quick'], $b['km'] === null ? 1 : 0, $b['km'] ?? 0.0, $b['rank'], $b['then'], $b['index']]);

        return collect(array_column($keyed, 'product'));
    }

    /**
     * Restrict a Product query to groups that have a member in $productIds, whichever version that member is.
     *
     * @param  \Illuminate\Database\Query\Builder|array<int,int>  $productIds
     */
    public function inGroupsOf(Builder $query, $productIds): Builder
    {
        $members = Product::query()->from('products as gm')->selectRaw(self::groupKeySql('gm').' as group_key');

        if (is_array($productIds)) {
            $members->whereIn('gm.id', $productIds === [] ? [0] : $productIds);
        } else {
            $members->whereIn('gm.id', $productIds);
        }

        $members = $members->toBase();

        return $query->whereRaw(self::groupKeySql().' IN ('.$members->toSql().')', $members->getBindings());
    }

    /** The visible product of $productId's group, or null when no version can be shown at this location. */
    public function resolveOne(int $productId, LocationContext $ctx): ?Product
    {
        return $this->visible($this->inGroupsOf(Product::query(), [$productId]), $ctx)->first();
    }

    /** Relations every card needs; pass to ->with() before ->get(). */
    public static function cardRelations(): array
    {
        return [
            'brand:id,name',
            'category:id,name',
            'variants' => fn ($q) => $q->where('status', 'active'),
            'images' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('sort_order'),
        ];
    }

    /**
     * One card shape for both versions (taksh-admin's card), plus `is_quick` for the site's <x-product-card>.
     *
     * @param  Collection<int, Product>  $products  loaded with cardRelations()
     */
    public function cards(Collection $products, LocationContext $ctx): array
    {
        if ($products->isEmpty()) {
            return [];
        }

        $variantIds = $products->flatMap(fn (Product $p) => $p->variants->pluck('id'))->unique()->values()->all();
        $stock = VendorProduct::query()->whereIn('product_variant_id', $variantIds === [] ? [0] : $variantIds)
            ->get(['vendor_id', 'product_variant_id', 'stock_qty', 'reserved_qty'])
            ->keyBy(fn ($row) => $row->vendor_id.'_'.$row->product_variant_id);

        $ratings = ProductReview::query()->where('is_approved', true)
            ->whereIn('product_id', $products->pluck('id'))
            ->selectRaw('product_id, rating, COUNT(*) as total')
            ->groupBy('product_id', 'rating')
            ->get()
            ->groupBy('product_id');

        $distances = $this->shopDistances($products, $ctx);

        return $products->map(fn (Product $p) => $this->card(
            $p,
            $stock,
            $ratings->get($p->id, collect()),
            $p->vendor_id ? ($distances[(int) $p->vendor_id] ?? null) : null,
        ))->values()->all();
    }

    /** @return array<int, float|null> km from the customer to each seller's shop (else pickup point), keyed by vendor id */
    protected function shopDistances(Collection $products, LocationContext $ctx): array
    {
        if ($ctx->lat === null || $ctx->lng === null) {
            return [];
        }

        $vendorIds = $products->pluck('vendor_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        if ($vendorIds === []) {
            return [];
        }

        $this->kmMemo ??= new \WeakMap;
        $known = $this->kmMemo[$ctx] ?? [];
        $missing = array_values(array_diff($vendorIds, array_keys($known)));

        if ($missing !== []) {
            $known += Vendor::query()->whereIn('id', $missing)
                ->get(['id', 'shop_latitude', 'shop_longitude', 'pickup_latitude', 'pickup_longitude'])
                ->mapWithKeys(fn (Vendor $v) => [(int) $v->id => self::distanceKm($v, $ctx->lat, $ctx->lng)])
                ->all();
            foreach ($missing as $id) {
                if (! array_key_exists($id, $known)) {
                    $known[$id] = false;
                }
            }
            $this->kmMemo[$ctx] = $known;
        }

        return array_filter(array_intersect_key($known, array_flip($vendorIds)), fn ($km) => $km !== false);
    }

    /** Km from a point to the vendor's shop, else its pickup point; null when neither has a location. */
    public static function distanceKm(Vendor $vendor, float $lat, float $lng): ?float
    {
        foreach (['shop', 'pickup'] as $point) {
            $vLat = $vendor->{$point.'_latitude'} ?? null;
            $vLng = $vendor->{$point.'_longitude'} ?? null;
            if (QuickDelivery::validCoordinates($vLat, $vLng)) {
                return round(QuickDelivery::distanceKm((float) $vLat, (float) $vLng, $lat, $lng), 2);
            }
        }

        return null;
    }

    private function card(Product $product, Collection $stock, Collection $ratingRows, ?float $shopKm): array
    {
        $isQuick = (bool) $product->is_express_30;

        $variants = $product->variants->map(function ($variant) use ($product, $stock) {
            $row = $stock->get($product->vendor_id.'_'.$variant->id);
            $free = $product->vendor_id ? max(0, (int) ($row->stock_qty ?? 0) - (int) ($row->reserved_qty ?? 0)) : 0;
            $final = $this->pricing->finalPrice($product, $variant);

            return [
                'id' => $variant->id,
                'sku' => $variant->sku,
                'price' => $this->pricing->mrp($variant),
                'sale_price' => $final,
                'final_price' => $final,
                'available_stock' => $free,
                'in_stock' => $product->vendor_id ? $free > 0 : true,
            ];
        })->sortBy('final_price')->values();

        if ($isQuick) {
            $variants = $variants->where('in_stock', true)->values()
                ->map(fn ($v) => ['available_stock' => min($v['available_stock'], self::QUICK_STOCK_CAP)] + $v);
        }

        $shown = $variants->firstWhere('in_stock', true) ?? $variants->first();
        $variant = $shown ? $product->variants->firstWhere('id', $shown['id']) : null;
        $inStock = (bool) ($shown['in_stock'] ?? false);

        $total = (int) $ratingRows->sum('total');
        $breakup = [];
        foreach (['5', '4', '3', '2', '1'] as $star) {
            $breakup[$star] = (int) ($ratingRows->firstWhere('rating', (int) $star)->total ?? 0);
        }
        $average = $total > 0 ? round($ratingRows->sum(fn ($r) => $r->rating * $r->total) / $total, 1) : 0;

        $final = $variant ? $this->pricing->finalPrice($product, $variant) : 0;
        $mrp = $variant ? $this->pricing->mrp($variant) : 0;

        return [
            'id' => $product->id,
            'product_group_id' => $product->groupKey(),
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'image_url' => $product->images->first()?->image_url ?? $product->getAttribute('image_url'),
            'brand' => $product->brand ? ['id' => $product->brand->id, 'name' => $product->brand->name] : null,
            'category' => $product->category ? ['id' => $product->category->id, 'name' => $product->category->name] : null,
            'vendor_id' => $product->vendor_id,
            'price' => $final,
            'original_price' => $mrp,
            'discount' => $variant ? $this->pricing->discountPercent($mrp, $final) : 0,
            // The card's Add button sells the cheapest variant that is in stock (as in the app).
            'variant_id' => $variant?->id,
            'variants' => $variants->all(),
            'is_express_30' => $isQuick,
            'is_quick' => $isQuick,
            'delivery_type' => $isQuick ? LocationContext::DELIVERY_QUICK : LocationContext::DELIVERY_STANDARD,
            'delivery_label' => DeliveryEstimate::label($isQuick, $shopKm),
            'rating_summary' => ['average_rating' => $average, 'total_reviews' => $total, 'rating_breakup' => $breakup],
            'in_stock' => $inStock,
            'out_of_stock_message' => $inStock ? null : 'Out of stock',
        ];
    }
}
