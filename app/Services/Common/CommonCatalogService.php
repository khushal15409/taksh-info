<?php

namespace App\Services\Common;

use App\Models\AppDashboardSection;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Product;
use App\Repositories\Contracts\ProductSearchRepositoryInterface;
use App\Repositories\Contracts\SettingRepositoryInterface;
use App\Repositories\Eloquent\CatalogRepository;
use App\Services\Marketplace\ServiceBookingQueryService;
use App\Services\MediaUrlService;
use App\Services\ShopService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The common customer screens the Taksh app uses (taksh-admin's Api\CommonCatalogController): one home, one category tree, one
 * product listing and one search for Quick and Standard together. Every product is shown in the version the customer can get at
 * their location (ProductVariantResolver), and every card says which version it is (is_express_30 / delivery_type).
 */
class CommonCatalogService
{
    public const MAX_PAGE_SIZE = 50;

    /** The website asks for the sections and banners made for desktop (the app asks for mobile). */
    public const WEB_DEVICE = 'desktop';

    /** @var \WeakMap<LocationContext, array<string, mixed>>|null */
    private ?\WeakMap $perLocation = null;

    public function __construct(
        private readonly ProductVariantResolver $resolver,
        private readonly ProductSearchRepositoryInterface $search,
        private readonly SettingRepositoryInterface $settings,
        private readonly MediaUrlService $media,
        private readonly ServiceBookingQueryService $services,
        private readonly ShopService $shops,
    ) {}

    public function context(mixed $lat, mixed $lng, mixed $pincode = null): LocationContext
    {
        return $this->resolver->context($lat, $lng, $pincode);
    }

    /** GET /app/home-config */
    public function homeConfig(): array
    {
        return [
            'home_mode' => 'common',
            'quick_radius_km' => \App\Helpers\QuickDelivery::RADIUS_KM,
            'delivery_labels' => DeliveryEstimate::deliveryLabels(),
        ];
    }

    /**
     * The logo, then exactly the sections the admin made in Admin > App Dashboard: active ones for the device, in the admin's order.
     * The category strip and the banners show only where their own built-in rows ("categories" / "banners") are.
     */
    public function dashboard(LocationContext $ctx, ?string $device = self::WEB_DEVICE): array
    {
        $sections = [['key' => 'Logo', 'data' => $this->logo(), 'message' => null]];

        $adminSections = AppDashboardSection::query()->where('is_active', true)
            ->forDevice($device)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($adminSections as $section) {
            if ($section->section_key === 'logo') {
                continue;
            }
            if ($section->section_key === 'categories') {
                $categories = $this->parentCategories($ctx);
                $sections[] = ['key' => 'Categories', 'content_type' => 'categories', 'data' => $categories, 'message' => $categories === [] ? 'No data available' : null];

                continue;
            }
            if ($section->section_key === 'banners') {
                $banners = $this->banners($ctx, $device);
                $sections[] = ['key' => 'Banners', 'content_type' => 'banners', 'data' => $banners, 'message' => $banners === [] ? 'No data available' : null];

                continue;
            }

            [$contentType, $data, $extra] = $this->sectionData($section, $ctx, $device) + [2 => []];
            $sections[] = [
                'key' => $section->section_name,
                'content_type' => $contentType,
                'data' => $data,
                'message' => $data === [] && ! array_filter($extra) ? 'No data available' : null,
            ] + $extra + $section->apiConfig();
        }

        return [
            'location_valid' => $ctx->locationValid,
            'quick_serviceable' => $ctx->quickServiceable(),
            'quick_radius_km' => \App\Helpers\QuickDelivery::RADIUS_KM,
            'sections' => $sections,
        ];
    }

    /** Parent categories with something to show here, with their sub-categories (only those with products). */
    public function categories(LocationContext $ctx): array
    {
        $counts = $this->visibleCountsByCategory($ctx);

        return Category::query()->where('status', 'active')
            ->whereNull('parent_id')
            ->with(['children' => fn ($q) => $q->where('status', 'active')->ordered()])
            ->ordered()
            ->get()
            ->map(function (Category $parent) use ($counts) {
                $children = $parent->children
                    ->map(fn (Category $c) => $this->categoryRow($c, (int) ($counts[$c->id] ?? 0)))
                    ->filter(fn ($row) => $row['products_count'] > 0)
                    ->values();
                $total = (int) ($counts[$parent->id] ?? 0) + $children->sum('products_count');

                return $this->categoryRow($parent, $total) + ['children' => $children->all()];
            })
            ->filter(fn ($row) => $row['products_count'] > 0)
            ->values()
            ->all();
    }

    /** One category (active), with its parent and active children; null when not found. */
    public function category(int $id): ?Category
    {
        return Category::query()->where('status', 'active')->with(['parent', 'children' => fn ($q) => $q->where('status', 'active')->ordered()])->find($id);
    }

    /**
     * Paginated listing (category screen, shop screen). A parent category also lists its sub-categories' products.
     * Quick products first, then the nearest seller, then newest first. Items are cards.
     *
     * @param  array{category_ids?: int[], min?: ?int, max?: ?int}  $filters  the shop page's own filters
     */
    public function products(LocationContext $ctx, ?int $categoryId = null, ?int $vendorId = null, ?string $search = null, int $limit = 20, ?int $page = null, array $filters = []): LengthAwarePaginator
    {
        $query = Product::query()->with(ProductVariantResolver::cardRelations());
        $this->resolver->visible($query, $ctx);

        if ($categoryId) {
            $ids = Category::query()->where('id', $categoryId)->orWhere('parent_id', $categoryId)->pluck('id');
            $query->whereIn('products.category_id', $ids);
        }
        if ($vendorId) {
            $query->where('products.vendor_id', $vendorId);
        }
        if (! empty($filters['category_ids'])) {
            $query->whereIn('products.category_id', $filters['category_ids']);
        }
        if (! empty($filters['min']) || ! empty($filters['max'])) {
            // judged on the same active variant, at the price the customer pays
            $query->whereHas('variants', fn ($q) => $q->where('status', 'active')
                ->when($filters['min'] ?? null, fn ($v, $min) => $v->whereRaw(CatalogRepository::payablePriceSql().' >= ?', [$min]))
                ->when($filters['max'] ?? null, fn ($v, $max) => $v->whereRaw(CatalogRepository::payablePriceSql().' <= ?', [$max])));
        }
        $search = trim((string) $search);
        if ($search !== '') {
            $query->where('products.name', 'like', '%'.addcslashes($search, '\\%_').'%');
        }

        $perPage = min(max($limit, 1), self::MAX_PAGE_SIZE);
        $this->resolver->orderByNearest($query, $ctx);
        $paginator = $query->orderByDesc('products.is_express_30')->orderByDesc('products.id')->paginate($perPage, ['products.*'], 'page', $page);

        $paginator->setCollection(collect($this->resolver->cards($paginator->getCollection(), $ctx)));

        return $paginator;
    }

    /** Keyword search: Quick first, then nearest seller, then best match; one card per product group, each in its visible version. */
    public function search(LocationContext $ctx, string $keyword, ?int $vendorId = null, int $limit = 20): array
    {
        $limit = min(max($limit, 1), self::MAX_PAGE_SIZE);
        $ids = array_map(fn ($m) => (int) $m['id'], $this->search->match($keyword, $vendorId, $limit * 2, null));
        if ($ids === []) {
            return [];
        }

        $groupOf = Product::query()->whereIn('id', $ids)->get(['id', 'product_group_id'])->mapWithKeys(fn (Product $p) => [$p->id => $p->groupKey()]);
        $rank = [];
        foreach ($ids as $i => $id) {
            $g = $groupOf[$id] ?? null;
            if ($g !== null && ! isset($rank[$g])) {
                $rank[$g] = $i;
            }
        }

        $query = Product::query()->with(ProductVariantResolver::cardRelations());
        $this->resolver->inGroupsOf($query, $ids);
        $products = $this->resolver->sortNearest(
            $this->resolver->visible($query, $ctx)->get(),
            $ctx,
            fn (Product $p) => $rank[$p->groupKey()] ?? PHP_INT_MAX,
        )->take($limit)->values();

        return $this->resolver->cards($products, $ctx);
    }

    /** Which version of this product to open here (banner taps, wishlist, recent views hold one fixed id). */
    public function resolve(int $id, LocationContext $ctx): array
    {
        $product = $this->resolver->resolveOne($id, $ctx);

        return [
            'requested_id' => $id,
            'product_id' => $product?->id,
            'is_express_30' => $product ? (bool) $product->is_express_30 : null,
            'delivery_type' => $product ? ($product->is_express_30 ? LocationContext::DELIVERY_QUICK : LocationContext::DELIVERY_STANDARD) : null,
            'quick_serviceable' => $ctx->quickServiceable(),
        ];
    }

    // ---------------------------------------------------------------------

    /** @return array{0:string, 1:array, 2?:array} [content type, data, extra keys] of one admin section */
    private function sectionData(AppDashboardSection $section, LocationContext $ctx, ?string $device): array
    {
        $picked = $section->pickedContentType();
        if ($picked === AppDashboardSection::CONTENT_SERVICES) {
            $ids = DB::table('service_section_mappings')->where('section_id', $section->id)->orderBy('sort_order')->orderBy('id')->pluck('service_id')->map(fn ($i) => (int) $i)->all();

            return ['services', [], ['services' => $this->servicesFor($ids)]];
        }
        if ($picked === AppDashboardSection::CONTENT_SHOPS) {
            $ids = DB::table('shop_section_mappings')->where('section_id', $section->id)->orderBy('sort_order')->orderBy('id')->pluck('vendor_id')->map(fn ($i) => (int) $i)->all();

            return ['shops', [], ['shops' => $this->shops->byIds($ids, $ctx)]];
        }
        if ($picked === AppDashboardSection::CONTENT_BANNERS) {
            $ids = DB::table('banner_section_mappings')->where('section_id', $section->id)->orderBy('id')->pluck('banner_id')->map(fn ($i) => (int) $i)->all();
            $banners = $this->banners($ctx, $device);
            if ($ids !== []) {
                $banners = array_values(array_map(
                    fn ($b) => ['position' => 'top', 'after_section_id' => null, 'after_section_name' => null] + $b,
                    array_filter($banners, fn ($b) => in_array((int) $b['id'], $ids, true))
                ));
                usort($banners, fn ($a, $b) => array_search((int) $a['id'], $ids, true) <=> array_search((int) $b['id'], $ids, true));
            }

            return ['banners', $banners];
        }

        // products > categories > banners. "Products" = the picked products plus random products of the picked categories.
        $productIds = DB::table('product_section_mappings')->where('section_id', $section->id)->select('product_id');
        $sourceCategoryIds = AppDashboardSection::categorySourceIds((int) $section->id);
        if ($sourceCategoryIds !== [] || $productIds->exists()) {
            return ['products', $this->resolver->cards($this->sectionProducts($section, $productIds, $sourceCategoryIds, $ctx), $ctx)];
        }

        $categoryIds = DB::table('category_section_mappings')->where('section_id', $section->id)->pluck('category_id');
        if ($categoryIds->isNotEmpty()) {
            $counts = $this->visibleCountsByCategory($ctx);
            $data = Category::query()->where('status', 'active')
                ->whereIn('id', $categoryIds)
                ->with(['children:id,parent_id'])
                ->ordered()
                ->get()
                ->map(fn (Category $c) => $this->categoryRow($c, (int) ($counts[$c->id] ?? 0) + $c->children->sum(fn ($k) => (int) ($counts[$k->id] ?? 0))))
                ->filter(fn ($row) => $row['products_count'] > 0)
                ->values()
                ->all();

            return ['categories', $data];
        }

        if (DB::table('banner_section_mappings')->where('section_id', $section->id)->exists()) {
            return ['banners', $this->banners($ctx, $device)];
        }

        return ['products', []];
    }

    /**
     * The picked products (each in its visible version), then the room filled with random products of the picked categories from
     * the nearest sellers, never a group already shown; all in listing order, picked before random between equals.
     */
    private function sectionProducts(AppDashboardSection $section, $productIds, array $categoryIds, LocationContext $ctx): Collection
    {
        $limit = $section->productLimit();

        $picked = collect();
        if ($productIds->exists()) {
            $query = Product::query()->with(ProductVariantResolver::cardRelations());
            $this->resolver->inGroupsOf($query, $productIds);
            $picked = $this->resolver->orderByNearest($this->resolver->visible($query, $ctx), $ctx)
                ->orderByDesc('products.created_at')
                ->orderByDesc('products.id')
                ->limit($limit)
                ->get();
        }

        $random = collect();
        $room = $limit - $picked->count();
        if ($categoryIds !== [] && $room > 0) {
            $inCategories = Category::query()->where('status', 'active')
                ->where(fn ($q) => $q->whereIn('id', $categoryIds)->orWhereIn('parent_id', $categoryIds))
                ->pluck('id');
            $query = Product::query()->with(ProductVariantResolver::cardRelations())->whereIn('products.category_id', $inCategories);
            $this->resolver->visible($query, $ctx);

            $shownGroups = $picked->map(fn (Product $p) => $p->groupKey())->unique()->values()->all();
            if ($shownGroups !== []) {
                $query->whereRaw(ProductVariantResolver::groupKeySql().' NOT IN ('.implode(',', array_fill(0, count($shownGroups), '?')).')', $shownGroups);
            }

            $random = $this->resolver->orderByNearest($query, $ctx)->inRandomOrder()->limit($room)->get();
        }

        $pickedIds = $picked->pluck('id')->flip();

        return $this->resolver->sortNearest($picked->concat($random), $ctx, fn (Product $p) => $pickedIds->has($p->id) ? 0 : 1);
    }

    private function oncePerLocation(LocationContext $ctx, string $key, \Closure $build): mixed
    {
        $this->perLocation ??= new \WeakMap;
        $known = $this->perLocation[$ctx] ?? [];
        if (! array_key_exists($key, $known)) {
            $known[$key] = $build();
            $this->perLocation[$ctx] = $known;
        }

        return $known[$key];
    }

    /** Visible products per category id at this location (one grouped query). */
    private function visibleCountsByCategory(LocationContext $ctx): Collection
    {
        return $this->oncePerLocation($ctx, 'category_counts', function () use ($ctx) {
            $query = Product::query()->select('products.category_id')->selectRaw('COUNT(*) as total')->groupBy('products.category_id');

            return $this->resolver->visible($query, $ctx)->toBase()->get()->pluck('total', 'category_id');
        });
    }

    private function parentCategories(LocationContext $ctx): array
    {
        $counts = $this->visibleCountsByCategory($ctx);

        return Category::query()->where('status', 'active')
            ->whereNull('parent_id')
            ->with(['children' => fn ($q) => $q->where('status', 'active')->select('id', 'parent_id')])
            ->ordered()
            ->get()
            ->map(fn (Category $c) => $this->categoryRow($c, (int) ($counts[$c->id] ?? 0) + $c->children->sum(fn ($k) => (int) ($counts[$k->id] ?? 0))))
            ->filter(fn ($row) => $row['products_count'] > 0)
            ->values()
            ->all();
    }

    private function categoryRow(Category $c, int $count): array
    {
        return [
            'id' => $c->id,
            'name' => $c->name,
            'slug' => $c->slug,
            'image_url' => $c->image_url,
            'icon_url' => $c->icon_url,
            'products_count' => $count,
        ];
    }

    /**
     * One banner set (Standard + Quick), the same at every location; only a product banner's target follows the location.
     */
    private function banners(LocationContext $ctx, ?string $device): array
    {
        return $this->oncePerLocation($ctx, 'banners:'.(string) $device, function () use ($ctx, $device) {
            $now = Carbon::now();

            return Banner::query()->with('afterSection:id,section_name,is_active')
                ->forDevice($device)
                ->where('is_active', true)
                ->whereIn('type', [Banner::TYPE_STANDARD, Banner::TYPE_QUICK])
                ->where(fn ($q) => $q->whereNull('start_date')->orWhere('start_date', '<=', $now))
                ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $now))
                ->orderBy('sort_order')
                ->orderByDesc('created_at')
                ->get()
                ->map(function (Banner $banner) use ($ctx) {
                    $redirectId = $banner->redirect_id;
                    if ($banner->redirect_type === 'product' && $redirectId) {
                        $redirectId = $this->resolver->resolveOne((int) $redirectId, $ctx)?->id ?? $redirectId;
                    }
                    $after = $banner->afterSection?->is_active;

                    return [
                        'id' => $banner->id,
                        'title' => (string) ($banner->title ?? ''),
                        'image_url' => (string) ($banner->image_url ?? ''),
                        ...$banner->mediaFields(),
                        'device_type' => $banner->device_type,
                        'recommended_size' => $banner->recommendedSize(),
                        'position' => (string) ($banner->position ?: 'top'),
                        'type' => $banner->type,
                        'after_section_id' => $after ? $banner->after_section_id : null,
                        'after_section_name' => $after ? $banner->afterSection->section_name : null,
                        'redirect_type' => (string) ($banner->redirect_type ?: 'none'),
                        'redirect_id' => $redirectId,
                        'redirect_url' => $banner->redirect_type === 'external' ? ($banner->redirect_url ?: null) : null,
                    ];
                })
                ->values()
                ->all();
        });
    }

    /** @param int[] $ids @return list<array> the active services among $ids, in that order */
    private function servicesFor(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $byId = collect($this->services->catalog())->keyBy('id');

        return collect($ids)->map(fn ($id) => $byId->get($id))->filter()->values()->all();
    }

    private function logo(): array
    {
        $logo = $this->settings->activeLogo();
        if ($logo && $logo->logo_url) {
            return ['title' => $logo->title ?? 'Taksh', 'logo_url' => $this->media->url($logo->logo_url, 'express30')];
        }

        return ['title' => 'Taksh', 'logo_url' => $this->media->url($this->settings->value('logo'), 'business') ?? asset('assets/img/logo.png')];
    }
}
