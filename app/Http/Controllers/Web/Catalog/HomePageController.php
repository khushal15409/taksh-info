<?php

namespace App\Http\Controllers\Web\Catalog;

use App\Helpers\FestivalLook;
use App\Http\Controllers\Web\WebController;
use App\Models\User;
use App\Services\Common\CommonCatalogService;
use App\Services\DashboardService;
use App\Services\OfferService;
use App\Services\Quick\QuickLocation;
use App\Services\Marketplace\ServiceBookingQueryService;
use App\Services\RecentViewService;
use App\Support\Presenters\HomeLayout;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The home page: the app's common dashboard (taksh-admin's /common/dashboard: the admin's sections for desktop, each product in the
 * Quick or Standard version the customer can get at the chosen delivery place), the first services, recently viewed products for a
 * signed-in customer, and the fixed marketing blocks. When the catalogue has nothing to show yet the page says so.
 * TAKSH_COMMON_HOME=false (or a failure) falls back to the older standard dashboard.
 */
class HomePageController extends WebController
{
    public function __construct(
        private readonly DashboardService $dashboard,
        private readonly RecentViewService $recent,
        private readonly ServiceBookingQueryService $services,
        private readonly CommonCatalogService $common,
        private readonly QuickLocation $location,
        private readonly OfferService $offers,
    ) {}

    public function show(Request $request): View
    {
        $home = HomeLayout::from($this->sections($request));
        $user = $request->user();

        return $this->page('catalog.home', [
            'home' => $home,
            'recent' => $user ? $this->recent->forUser($user->id, 'standard_delivery') : [],
            'services' => $this->serviceStrip(),
            'festival' => FestivalLook::current(),
            'offerPopups' => $this->offerPopups($user),
        ]);
    }

    /** The admin's popup offers this visitor may still use. An extra, like the strip below. */
    private function offerPopups(?User $user): array
    {
        try {
            return $this->offers->popupsFor($user);
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    /** The first services for the home strip. The strip is an extra: if it cannot be read the rest of the home still shows. */
    private function serviceStrip(): array
    {
        try {
            return array_slice($this->services->catalog(), 0, 4);
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    /** The dashboard sections. The home still opens (and says the catalogue is being set up) if they cannot be read. */
    private function sections(Request $request): array
    {
        if (config('taksh.common_home')) {
            try {
                return $this->commonSections($request);
            } catch (\Throwable $e) {
                report($e);   // the older dashboard below still gives a home
            }
        }

        try {
            return $this->dashboard->standard();
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    /** The common dashboard at this request's delivery place, cached per place (about 100 m) for TAKSH_DASHBOARD_CACHE seconds. */
    private function commonSections(Request $request): array
    {
        $where = $this->location->for($request);
        $ttl = (int) config('taksh.dashboard_cache_seconds');
        $build = fn () => $this->common->dashboard(
            $this->common->context($where['latitude'], $where['longitude'], $where['pincode']),
            CommonCatalogService::WEB_DEVICE,
        )['sections'];
        $key = 'home:dashboard:common:'.implode('|', [
            $where['latitude'] !== null ? round((float) $where['latitude'], 3) : '-',
            $where['longitude'] !== null ? round((float) $where['longitude'], 3) : '-',
            $where['pincode'] ?? '-',
        ]);

        return $ttl > 0 ? Cache::remember($key, $ttl, $build) : $build();
    }
}
