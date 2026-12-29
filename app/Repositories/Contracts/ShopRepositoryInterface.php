<?php

namespace App\Repositories\Contracts;

use App\Models\Vendor;
use App\Services\Common\LocationContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** The shops customers can browse, by the rules of taksh-admin's Api\ShopController (the app's Shops screens). Read only. */
interface ShopRepositoryInterface
{
    /**
     * Approved shops near the customer, open ones first.
     *
     * @param  int[]  $categoryIds  shops with products in these categories, or that chose them at registration
     * @param  string  $sort  nearest | popular | name | newest
     */
    public function paginate(LocationContext $ctx, string $q, array $categoryIds, string $sort, int $perPage): LengthAwarePaginator;

    /** One approved shop, or null when it does not sell to this customer's state. */
    public function find(int $id, LocationContext $ctx): ?Vendor;

    /** @param int[] $ids @return Collection<int, Vendor> the shops among $ids that are near the customer, by id */
    public function near(array $ids, LocationContext $ctx): Collection;

    /** @return array<int, array{average: float, total: int}> */
    public function ratings(array $vendorIds): array;

    /** @return array<int, list<string>> */
    public function categoryNames(array $vendorIds, int $limit = 3): array;

    /** @return array<int, list<string>> product pictures, by shop */
    public function previewImages(array $vendorIds, int $limit = 4): array;

    /** @return array<int, int> products this customer can order, by shop */
    public function visibleCounts(array $vendorIds, LocationContext $ctx): array;

    /** @return array<int, int> products this customer can order from one shop, by category */
    public function visibleCategoryCounts(int $vendorId, LocationContext $ctx): array;

    /** @return array<int, int> category id => number of nearby shops */
    public function categoryShopCounts(LocationContext $ctx): array;

    /** @return array<int, string> category id => a picture of one of the shop's products in it */
    public function categoryProductImages(int $vendorId): array;
}
