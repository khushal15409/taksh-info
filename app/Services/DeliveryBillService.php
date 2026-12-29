<?php

namespace App\Services;

use App\Exceptions\AddressProblemException;
use App\Helpers\DeliveryCharge;
use App\Models\Address;
use App\Repositories\Contracts\AddressRepositoryInterface;
use App\Repositories\Contracts\CartCatalogRepositoryInterface;

/**
 * Puts the km-wise delivery charge on a cart bill, the same amounts the shops' orders will carry, then the offers (free delivery
 * depends on it). While admin has the charge switched off for an order type, only the offers are added.
 */
class DeliveryBillService
{
    /** Bill key, only there while the charge is on: was delivery worked out, or is an address still needed? */
    public const STATE = 'delivery_by_address';

    public const WORKED_OUT = 'worked_out';

    public const NEEDS_ADDRESS = 'needs_address';

    public function __construct(
        private readonly AddressRepositoryInterface $addresses,
        private readonly CartCatalogRepositoryInterface $catalog,
        private readonly OfferService $offers,
    ) {}

    /** The cart's estimate: for the customer's default address (a guest has none). */
    public function forDefaultAddress(array $bill, ?int $userId, bool $isQuick): array
    {
        if (DeliveryCharge::isOn($isQuick)) {
            $address = $userId ? $this->addresses->forUser($userId)->firstWhere('is_default', true) : null;
            $bill = $this->apply($bill, $address, $isQuick);
        }

        return $this->offers->onBill($bill, $userId);
    }

    /** The checkout bill: for the chosen address, which must be the customer's own (null: none chosen). */
    public function forAddress(array $bill, int $userId, ?int $addressId, bool $isQuick): array
    {
        if (! DeliveryCharge::isOn($isQuick)) {
            return $bill;   // the same for every address, offers included
        }

        $address = $addressId === null
            ? null
            : $this->addresses->findOwned($userId, $addressId) ?? throw AddressProblemException::notYours();

        return $this->offers->onBill($this->apply($bill, $address, $isQuick), $userId);
    }

    private function apply(array $bill, ?Address $address, bool $isQuick): array
    {
        if (! $bill['items']) {
            return $bill;
        }

        $bill = $this->withoutDelivery($bill);
        $bill[self::STATE] = $address ? self::WORKED_OUT : self::NEEDS_ADDRESS;

        if ($address && $line = DeliveryCharge::basketLine($this->vendorsOf($bill), $address, $isQuick)) {
            $bill['charges'][] = $line + ['sort_order' => 8];
            $bill['total_with_delivery'] = round($bill['total_with_delivery'] + $line['amount'], 2);
        }

        return $bill;
    }

    /** The bill before any delivery charge, so it can be worked out again for another address. */
    private function withoutDelivery(array $bill): array
    {
        [$delivery, $others] = collect($bill['charges'])->partition(fn ($c) => $c['type'] === DeliveryCharge::TYPE);

        $bill['charges'] = $others->values()->all();
        $bill['total_with_delivery'] = round($bill['total_with_delivery'] - $delivery->sum('amount'), 2);

        return $bill;
    }

    private function vendorsOf(array $bill): iterable
    {
        $ids = collect($bill['items'])->pluck('vendor_id')->filter()->unique()->values()->all();

        return $this->catalog->vendors($ids);
    }
}
