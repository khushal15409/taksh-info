<?php

namespace App\Services\Common;

/**
 * The customer's location as the common screens use it (taksh-admin's App\Services\Catalog\LocationContext).
 * Built by ProductVariantResolver::context().
 */
final class LocationContext
{
    /** Cart / order delivery_type of each version (the values the cart already uses). */
    public const DELIVERY_QUICK = '30_min';

    public const DELIVERY_STANDARD = 'normal';

    /**
     * @param  array<int,int>  $vendorIds  approved vendors that can deliver Quick here, nearest first
     * @param  array<int,int>  $gstBlockedVendorIds  sellers without a GSTIN from another state: their Standard products are not shown here
     */
    public function __construct(
        public readonly ?float $lat,
        public readonly ?float $lng,
        public readonly ?string $pincode,
        public readonly bool $locationValid,
        public readonly array $vendorIds,
        public readonly ?string $customerState = null,
        public readonly array $gstBlockedVendorIds = [],
    ) {}

    /** Can any Quick vendor deliver here? */
    public function quickServiceable(): bool
    {
        return $this->vendorIds !== [];
    }

    /** Key for caching results that depend on the location (about 100 m precision). */
    public function cacheKey(): string
    {
        return implode('|', [
            $this->lat !== null ? round($this->lat, 3) : '-',
            $this->lng !== null ? round($this->lng, 3) : '-',
            $this->pincode ?? '-',
        ]);
    }
}
