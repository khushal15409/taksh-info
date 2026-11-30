<?php

namespace App\Helpers;

use App\Repositories\Contracts\SettingRepositoryInterface;

/**
 * Delivery charge by distance, set in taksh-admin's Settings > App Charges. Standard and
 * quick (30 min) orders each have their own switch, their own km rows and their
 * own amount for when the distance cannot be worked out. Off until admin turns
 * it on. Charged on each shop's order, so a basket pays for every shop in it.
 *
 * taksh-admin has the same rules (its haversine is QuickServiceability) - change one, change
 * both. This site only reads the rules, so saving them stays in admin.
 */
class DeliveryCharge
{
    public const TYPE = 'delivery';

    public const LABEL = 'Delivery Charge';

    /** Off, with nothing set: what an order type has until admin saves it. */
    private const OFF = ['enabled' => false, 'unknown' => 0.0, 'rows' => []];

    /** The saved rules of one order type: ['enabled' => bool, 'unknown' => ₹, 'rows' => [from, to, charge]]. */
    public static function rules(bool $isQuick): array
    {
        $saved = json_decode((string) app(SettingRepositoryInterface::class)->value(self::key($isQuick)), true);

        // Rules that cannot be used charge nothing rather than something wrong.
        return is_array($saved) && self::rulesError($saved) === null ? self::clean($saved) : self::OFF;
    }

    /** Is the km charge switched on for this order type? */
    public static function isOn(bool $isQuick): bool
    {
        return self::rules($isQuick)['enabled'];
    }

    /** Why rules can't be used, or null when they are fine. Rows follow the Taksh charge band rules, in km. */
    public static function rulesError(array $rules): ?string
    {
        $rows = (array) ($rules['rows'] ?? []);
        $unknown = $rules['unknown'] ?? 0;

        if (! is_numeric($unknown) || $unknown < 0 || $unknown > VendorCharges::MAX_AMOUNT) {
            return 'The charge for an unknown distance must be ₹0 or more.';
        }
        if ($rows === []) {
            return empty($rules['enabled']) ? null : 'Add at least one distance row, or switch this off.';
        }

        return VendorCharges::bandsError($rows, 'km');
    }

    /**
     * Km from the shop (its pickup point when the shop has no usable coordinates)
     * to the address, or null when either end is not known.
     */
    public static function distanceKm(?object $vendor, ?object $address): ?float
    {
        if (! $vendor || ! $address || ! QuickDelivery::validCoordinates($address->latitude ?? null, $address->longitude ?? null)) {
            return null;
        }

        foreach (['shop', 'pickup'] as $point) {
            $lat = $vendor->{$point.'_latitude'} ?? null;
            $lng = $vendor->{$point.'_longitude'} ?? null;

            if (QuickDelivery::validCoordinates($lat, $lng)) {
                return round(QuickDelivery::distanceKm((float) $lat, (float) $lng, (float) $address->latitude, (float) $address->longitude), 2);
            }
        }

        return null;
    }

    /** The charge on one shop's order. Km outside every row is 0. */
    public static function amountFor(?object $vendor, ?object $address, bool $isQuick): float
    {
        $rules = self::rules($isQuick);

        if (! $rules['enabled']) {
            return 0.0;
        }

        $km = self::distanceKm($vendor, $address);

        return round($km === null ? $rules['unknown'] : VendorCharges::chargeIn($rules['rows'], $km), 2);
    }

    /** The bill line of one shop's order, or null when there is nothing to charge. */
    public static function line(?object $vendor, ?object $address, bool $isQuick): ?array
    {
        return self::basketLine([$vendor], $address, $isQuick);
    }

    /** One bill line for a basket: every shop's charge added up, the same amounts their orders will carry. */
    public static function basketLine(iterable $vendors, ?object $address, bool $isQuick): ?array
    {
        $amount = 0.0;
        foreach ($vendors as $vendor) {
            $amount += self::amountFor($vendor, $address, $isQuick);
        }
        $amount = round($amount, 2);

        return $amount > 0
            ? ['type' => self::TYPE, 'label' => self::LABEL, 'amount' => $amount, 'is_discount' => false]
            : null;
    }

    private static function key(bool $isQuick): string
    {
        return $isQuick ? 'delivery_charge_quick' : 'delivery_charge_standard';
    }

    private static function clean(array $rules): array
    {
        return [
            'enabled' => ! empty($rules['enabled']),
            'unknown' => round((float) ($rules['unknown'] ?? 0), 2),
            'rows' => VendorCharges::cleanBands((array) ($rules['rows'] ?? [])),
        ];
    }
}
