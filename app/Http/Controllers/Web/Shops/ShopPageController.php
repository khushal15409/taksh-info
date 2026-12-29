<?php

namespace App\Http\Controllers\Web\Shops;

use App\Http\Controllers\Web\WebController;
use App\Http\Requests\Web\Catalog\ListingFilters;
use App\Http\Resources\Home\BannerResource;
use App\Models\Banner;
use App\Repositories\Contracts\BannerRepositoryInterface;
use App\Services\Common\CommonCatalogService;
use App\Services\Common\LocationContext;
use App\Services\GoLiveService;
use App\Services\Quick\QuickLocation;
use App\Services\ShopService;
use App\Support\FilterToken;
use Illuminate\Http\Request;

/** /shops (the shops near the customer: ?q= &category= &sort= &page=) and /shops/{id} (one shop's products: ?category[]= &max= &sort= &page=). */
class ShopPageController extends WebController
{
    public const PRICE_MAX = 100000;

    public const BANNERS = 5;

    /** The dark colour that goes with each banner photo (the header fades from it into the picture). */
    public const BANNER_TONES = [1 => '#1e293b', 2 => '#7f1d1d', 3 => '#0f3d4c', 4 => '#7c2d12', 5 => '#14532d'];

    public function __construct(
        private readonly ShopService $shops,
        private readonly CommonCatalogService $catalog,
        private readonly QuickLocation $location,
        private readonly GoLiveService $goLive,
        private readonly BannerRepositoryInterface $banners,
    ) {}

    public function index(Request $request)
    {
        $q = $this->term($request);

        $category = is_numeric($request->query('category')) && (int) $request->query('category') > 0 ? (int) $request->query('category') : null;
        $sort = array_key_exists((string) $request->query('sort'), ShopService::SORTS) ? $request->query('sort') : 'nearest';
        $ctx = $this->context($request);
        $place = $this->location->current($request)['label'];

        // shops are listed around the customer: without a place the page asks for one
        if (! $ctx->locationValid) {
            return $this->page('shops.index', ['banners' => $this->shopBanners(), 'page' => null, 'cards' => [], 'categories' => [], 'q' => $q, 'category' => null, 'sort' => $sort, 'place' => '']);
        }

        $data = $this->shops->index($ctx, $q, $category, $sort);
        $data['page']->withPath(route('shops'))->appends(FilterToken::pageQuery('shops', $request));

        return $this->page('shops.index', $data + ['banners' => $this->shopBanners(), 'q' => $q, 'category' => $category, 'sort' => $sort, 'place' => $place]);
    }

    /** The admin's banners for the Shops page. An extra: the shops still show if they cannot be read. */
    private function shopBanners(): array
    {
        try {
            return BannerResource::collection($this->banners->active(['type' => Banner::TYPE_SHOP]))->resolve();
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    public function show(Request $request, int $id)
    {
        $ctx = $this->context($request);
        $detail = $this->shops->detail($id, $ctx);
        if (! $detail) {
            return $this->notFound('shops.missing');
        }

        $q = $this->term($request);
        $picked = $this->ids($request->query('category', []));
        $max = is_numeric($request->query('max')) && $request->query('max') > 0 ? min((int) $request->query('max'), self::PRICE_MAX) : 0;
        $min = is_numeric($request->query('min')) && $request->query('min') > 0 ? min((int) $request->query('min'), self::PRICE_MAX) : 0;
        if ($max && $min > $max) {
            [$min, $max] = [$max, $min];
        }

        $page = $this->catalog->products($ctx, null, $id, $q, ListingFilters::PER_PAGE, max(1, $request->integer('page', 1)), ['category_ids' => $picked, 'min' => $min, 'max' => $max]);
        $flows = array_keys(array_filter([0 => $detail['shop']['standard_enabled'], 1 => $detail['shop']['quick_enabled']]));
        $blocked = $this->goLive->shopProblem($detail['vendor'], array_map('boolval', $flows), $this->location->for($request));
        $page->withPath(route('shop', ['id' => $id]))->appends(FilterToken::pageQuery('shop', $request));

        return $this->page('shops.show', $detail + [
            'products' => $page,
            'cards' => $page->items(),
            'blocked' => $blocked ? $blocked + ['vendor_id' => $id] : null,
            'q' => $q,
            'picked' => $picked,
            'min' => $min,
            'max' => $max,
            'priceMax' => self::PRICE_MAX,
            'shareUrl' => route('shop', ['id' => \App\Support\UrlKey::enabled() ? \App\Support\UrlKey::slug('shop', $id, $detail['shop']['name']) : $id]),
            // one of the five banner pictures (and its matching colour), a new pick on every visit
            ...$this->banner(),
        ]);
    }

    private function context(Request $request): LocationContext
    {
        $where = $this->location->for($request);

        return $this->catalog->context($where['latitude'], $where['longitude'], $where['pincode']);
    }

    /** @return array{banner: string, tone: string} */
    private function banner(): array
    {
        $n = random_int(1, self::BANNERS);

        return ['banner' => asset('assets/img/shop-banners/banner-'.$n.'.jpg'), 'tone' => self::BANNER_TONES[$n]];
    }

    private function term(Request $request): string
    {
        $q = $request->query('q', '');

        return is_string($q) ? mb_substr(trim($q), 0, 255) : '';
    }

    /** @return int[] */
    private function ids(mixed $raw): array
    {
        return collect(is_array($raw) ? $raw : [$raw])->filter(fn ($v) => is_scalar($v))->map(fn ($v) => (int) $v)
            ->filter(fn (int $v) => $v > 0)->unique()->take(50)->values()->all();
    }
}
