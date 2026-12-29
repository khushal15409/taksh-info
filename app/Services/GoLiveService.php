<?php

namespace App\Services;

use App\Helpers\QuickDelivery;
use App\Models\Product;
use App\Models\Vendor;
use App\Services\Common\GstStateRule;
use App\Services\Quick\QuickServiceability;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Can a product or a shop be sold at a pincode? Same rules as taksh-admin's App\Helpers\GoLiveCheck - change one, change both. The API only
 * answers and leaves stopping the customer to the app; here this site is the app, so its cart, checkout and order placement ask this first.
 *
 * Standard and quick are switched on separately. A flow is enforced only once at least one pincode is live for it.
 * A "place" is ['pincode' =>, 'latitude' =>, 'longitude' =>], as QuickLocation gives it.
 */
class GoLiveService
{
    public const PINCODE_NOT_LIVE = 'pincode_not_live';

    public const VENDOR_NOT_SELLING_HERE = 'vendor_not_selling_here';

    public const QUICK_NOT_SERVICEABLE = 'quick_not_serviceable';

    public const PRODUCT_UNAVAILABLE = 'product_unavailable';

    public const VENDOR_UNAVAILABLE = 'vendor_unavailable';

    public const INVALID_PINCODE = 'invalid_pincode';

    /** go_live_pincodes switch of each flow. */
    private const COLUMNS = ['standard' => 'is_live', 'quick' => 'is_quick_live'];

    private ?bool $ready = null;

    public function __construct(private readonly QuickServiceability $quick) {}

    /** False until taksh-admin's Go Live tables exist: nothing is checked then. */
    public function ready(): bool
    {
        return $this->ready ??= Schema::hasTable('go_live_pincodes') && Schema::hasTable('vendor_pincodes');
    }

    /** Is a typed pincode open, per flow? */
    public function pincode(mixed $pincode): array
    {
        $facts = $this->facts([], $pincode);
        $status = ['pincode' => $facts['pincode'] ?? (string) $pincode];

        foreach (array_keys(self::COLUMNS) as $flow) {
            $code = match (true) {
                $facts['pincode'] === null => self::INVALID_PINCODE,
                $facts['enforced'][$flow] && ! $facts['live'][$flow] => self::PINCODE_NOT_LIVE,
                default => null,
            };
            $status[$flow] = ['live' => $facts['live'][$flow]] + $this->answer($code, $flow === 'quick', $facts);
        }

        return $status;
    }

    /**
     * What stops these products at this place, under the same keys; the ones that can be sold are left out. While the place is not known
     * a flow that is not enforced is not judged (checkout asks for an address).
     *
     * @param  iterable<array-key, ?Product>  $products
     */
    public function problems(iterable $products, array $place): array
    {
        $products = collect($products);
        if ($products->isEmpty() || ! $this->ready()) {
            return [];
        }

        $facts = $this->facts($products->filter()->pluck('vendor_id')->all(), $place['pincode'] ?? null);

        return $products->map(function (?Product $product) use ($facts, $place) {
            $isQuick = (bool) $product?->is_express_30;
            $sellable = $product && $product->status === 'active' && $product->approval_status === 'approved';

            $code = match (true) {
                $facts['pincode'] === null && ! $facts['enforced'][$this->flow($isQuick)] => null,
                $facts['pincode'] === null => self::INVALID_PINCODE,
                ! $sellable => self::PRODUCT_UNAVAILABLE,
                default => $this->vendorProblem($facts['vendors']->get($product->vendor_id), $isQuick, $facts, $place),
            };

            return $code === null ? null : $this->answer($code, $isQuick, $facts);
        })->filter()->all();
    }

    /** What stops one product at this place, or null. */
    public function problem(?Product $product, array $place): ?array
    {
        return $this->problems([$product], $place)[0] ?? null;
    }

    /** What stops the lines of a cart bill, by line id. */
    public function billProblems(array $bill, array $place): array
    {
        if (! $bill['items'] || ! $this->ready()) {
            return [];
        }

        $products = Product::query()->whereIn('id', array_column($bill['items'], 'product_id'))->get()->keyBy('id');

        return $this->problems(collect($bill['items'])->mapWithKeys(fn ($i) => [$i['id'] ?? 0 => $products->get($i['product_id'])]), $place);
    }

    /** What stops a shop at this place, or null when one of the flows it sells in is open here. */
    public function shopProblem(Vendor $vendor, array $flows, array $place): ?array
    {
        if ($flows === [] || ! $this->ready()) {
            return null;
        }

        $facts = $this->facts([$vendor->id], $place['pincode'] ?? null);
        $first = null;

        foreach ($flows as $isQuick) {
            if ($facts['pincode'] === null && ! $facts['enforced'][$this->flow($isQuick)]) {
                return null;
            }
            $code = $facts['pincode'] === null ? self::INVALID_PINCODE : $this->vendorProblem($vendor, $isQuick, $facts, $place);
            if ($code === null) {
                return null;
            }
            $first ??= $this->answer($code, $isQuick, $facts);
        }

        return $first;
    }

    public function enforced(bool $isQuick): bool
    {
        return $this->ready() && DB::table('go_live_pincodes')->where(self::COLUMNS[$this->flow($isQuick)], true)->exists();
    }

    /**
     * The live pincodes a shop can be ordered from, for "Try another pincode". Empty while the flow is not enforced.
     *
     * @return list<array{pincode: string, area: ?string}>
     */
    public function livePincodes(?Vendor $vendor, bool $isQuick, int $limit = 20): array
    {
        if (! $vendor || $vendor->status !== 'approved' || ! $this->ready()) {
            return [];
        }

        $picked = DB::table('vendor_pincodes')->where('vendor_id', $vendor->id)->pluck('pincode')->all();
        $mapped = $isQuick || ! $vendor->pincodes()->exists()
            ? null
            : $vendor->pincodes()->where('pincodes.status', true)->pluck('pincodes.pincode')->all();

        $live = DB::table('go_live_pincodes')
            ->where(self::COLUMNS[$this->flow($isQuick)], true)
            ->when($picked, fn ($q) => $q->whereIn('pincode', $picked))
            ->when($mapped !== null, fn ($q) => $q->whereIn('pincode', $mapped))
            // a pincode alone places a quick order only at the shop's own pincode
            ->when($isQuick, fn ($q) => $q->where('pincode', QuickDelivery::normalizePincode($vendor->shop_pincode)))
            ->orderBy('pincode')
            ->limit($limit)
            ->pluck('pincode');

        $places = DB::table('pincodes')->whereIn('pincode', $live)->get(['pincode', 'officename', 'district'])->unique('pincode')->keyBy('pincode');

        return $live->map(fn ($pin) => [
            'pincode' => (string) $pin,
            'area' => isset($places[$pin]) ? $places[$pin]->officename.', '.$places[$pin]->district : null,
        ])->all();
    }

    /** Why this shop cannot sell here, or null when it can. */
    private function vendorProblem(?Vendor $vendor, bool $isQuick, array $facts, array $place): ?string
    {
        if (! $vendor || $vendor->status !== 'approved') {
            return self::VENDOR_UNAVAILABLE;
        }

        $flow = $this->flow($isQuick);
        if ($facts['enforced'][$flow]) {
            if (! $facts['live'][$flow]) {
                return self::PINCODE_NOT_LIVE;
            }
            if (isset($facts['picked'][$vendor->id]) && ! isset($facts['sellsHere'][$vendor->id])) {
                return self::VENDOR_NOT_SELLING_HERE;
            }
        }

        // the rule the order itself will apply
        if ($isQuick) {
            return $this->quick->vendorServes($vendor, $place['latitude'] ?? null, $place['longitude'] ?? null, $facts['pincode']) ? null : self::QUICK_NOT_SERVICEABLE;
        }

        if (! GstStateRule::canSellTo($vendor, $facts['state'])) {
            return self::VENDOR_NOT_SELLING_HERE;
        }

        return isset($facts['mapped'][$vendor->id]) && ! isset($facts['mappedHere'][$vendor->id]) ? self::VENDOR_NOT_SELLING_HERE : null;
    }

    /** What every answer is worked out from, in a fixed number of queries. Vendor sets are id => true. */
    private function facts(array $vendorIds, mixed $pincode): array
    {
        $pincode = is_scalar($pincode) ? QuickDelivery::normalizePincode($pincode) : null;
        $ids = array_values(array_unique(array_filter($vendorIds)));
        $any = DB::table('go_live_pincodes')->selectRaw('max(is_live) as standard, max(is_quick_live) as quick')->first();
        $row = $pincode === null ? null : DB::table('go_live_pincodes')->where('pincode', $pincode)->first();

        $set = fn ($query) => $ids ? $query->whereIn('vendor_id', $ids)->distinct()->pluck('vendor_id')->flip()->all() : [];

        return [
            'pincode' => $pincode,
            'state' => GstStateRule::stateOfPincode($pincode),
            'enforced' => ['standard' => (bool) $any->standard, 'quick' => (bool) $any->quick],
            'live' => ['standard' => (bool) ($row->is_live ?? false), 'quick' => (bool) ($row->is_quick_live ?? false)],
            'vendors' => $ids ? Vendor::query()->whereIn('id', $ids)->get()->keyBy('id') : new Collection,
            // where admin lets the vendor sell (Go Live); no rows at all means everywhere
            'picked' => $set(DB::table('vendor_pincodes')),
            'sellsHere' => $set(DB::table('vendor_pincodes')->where('pincode', $pincode)),
            // the older service area order placement reads; no rows at all means everywhere
            'mapped' => $set(DB::table('vendor_pincode')),
            'mappedHere' => $set(DB::table('vendor_pincode')->whereIn('pincode_id',
                DB::table('pincodes')->where('pincode', $pincode)->where('status', true)->pluck('id'))),
        ];
    }

    private function answer(?string $code, bool $isQuick, array $facts): array
    {
        return [
            'available' => $code === null,
            'code' => $code,
            'message' => __('api.go_live.'.($code ?? 'available'), ['pincode' => $facts['pincode'] ?? '']),
            'go_live_enforced' => $facts['enforced'][$this->flow($isQuick)],
            'delivery_type' => $isQuick ? '30_min' : 'normal',
        ];
    }

    private function flow(bool $isQuick): string
    {
        return $isQuick ? 'quick' : 'standard';
    }
}
