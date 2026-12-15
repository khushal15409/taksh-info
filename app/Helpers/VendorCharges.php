<?php

namespace App\Helpers;

use App\Repositories\Contracts\SettingRepositoryInterface;

/**
 * The Taksh charge that sits on top of a vendor's selling price, worked out from the band admin sets in
 * Settings > Vendor Charges (same keys and fallbacks as taksh-admin; only the rates the website needs).
 */
class VendorCharges
{
    /** key => shipped default (same keys and defaults as Settings > Vendor Charges in taksh-admin) */
    public const RATES = [
        // The old single price break. Still read by CatalogRepository's price filter until it
        // moves to takshChargeSql(); the charge itself comes from the bands.
        'taksh_charge_threshold' => 100,
        'taksh_charge_below' => 49,
        'taksh_charge_above' => 79,
        // GST on the Taksh charge (a platform service fee has its own rate).
        'taksh_charge_gst_percent' => 18,
        // The payment gateway's cut, taken off the selling price, and the GST on it.
        'gateway_percent' => 2,
        'gateway_gst_percent' => 18,
        // Income tax: nothing is held back from a vendor until the year's sales cross this.
        'tds_194o_threshold' => 500000,
        // Charged back to the vendor when an order comes home.
        'default_return_charge' => 79,
        // How long a customer has to send something back (days).
        'default_return_days' => 7,
    ];

    /** business_settings key holding the Taksh charge price bands (JSON). */
    public const BANDS_KEY = 'taksh_charge_bands';

    /** Bands used until admin saves their own: under ₹200 -> ₹20, ₹200 and above -> ₹59. */
    public const DEFAULT_BANDS = [
        ['from' => 0, 'to' => 200, 'charge' => 20],
        ['from' => 200, 'to' => null, 'charge' => 59],
    ];

    /** How a Taksh charge band charges: a fixed ₹ amount or a % of the selling price. */
    public const TYPE_FIXED = 'fixed';
    public const TYPE_PERCENT = 'percent';

    /** Nothing in a band (from, to or charge) may be bigger than this. */
    public const MAX_AMOUNT = 10000000;

    /** Bands read once per request. */
    private static ?array $bands = null;

    /** The Taksh charge for one selling price, from the price band it falls in; ₹0 outside every band. */
    public static function takshChargeFor(float $sellingPrice): float
    {
        return self::chargeIn(self::takshBands(), $sellingPrice);
    }

    /**
     * The charge of the row a value falls in, 0 outside every row. A row covers
     * from (included) up to to (not included); an empty to has no limit.
     * A row with type "percent" charges that % of the value instead of a fixed ₹.
     */
    public static function chargeIn(array $rows, float $value): float
    {
        foreach ($rows as $row) {
            if ($value >= (float) $row['from'] && ($row['to'] === null || $value < (float) $row['to'])) {
                return self::isPercent($row)
                    ? round($value * (float) $row['charge'] / 100, 2)
                    : (float) $row['charge'];
            }
        }

        return 0;
    }

    /** True when a band charges a % of the selling price rather than a fixed ₹. */
    public static function isPercent(array $row): bool
    {
        return ($row['type'] ?? self::TYPE_FIXED) === self::TYPE_PERCENT;
    }

    /** The price bands, lowest first. Falls back to DEFAULT_BANDS when nothing valid is saved. */
    public static function takshBands(): array
    {
        if (self::$bands !== null) {
            return self::$bands;
        }

        $saved = json_decode((string) app(SettingRepositoryInterface::class)->value(self::BANDS_KEY), true);

        return self::$bands = is_array($saved) && self::bandsError($saved) === null ? $saved : self::DEFAULT_BANDS;
    }

    /** Posted or saved rows as numbers with 2 decimals, lowest first. An empty "to" becomes null. */
    public static function cleanBands(array $rows): array
    {
        $number = fn ($value) => is_numeric($value) ? round((float) $value, 2) : $value;

        $clean = array_map(function ($row) use ($number) {
            $row = is_array($row) ? $row : [];
            $to = $row['to'] ?? null;

            $clean = [
                'from' => $number($row['from'] ?? null),
                'to' => $to === '' ? null : $number($to),
                'charge' => $number($row['charge'] ?? null),
            ];
            // Only Taksh charge bands carry a type; delivery rows stay as they are.
            if (array_key_exists('type', $row)) {
                $clean['type'] = self::isPercent($row) ? self::TYPE_PERCENT : self::TYPE_FIXED;
            }

            return $clean;
        }, array_values($rows));

        usort($clean, fn ($a, $b) => (float) $a['from'] <=> (float) $b['from']);

        return $clean;
    }

    /**
     * Why a list of rows can't be used, or null when it is fine. Gaps are allowed;
     * overlaps, "to" not above "from", negative amounts and an open end before the
     * last row are not. $unit is ₹ for prices and km for distances.
     */
    public static function bandsError(array $rows, string $unit = '₹'): ?string
    {
        if ($rows === []) {
            return 'Add at least one row.';
        }

        $rows = self::cleanBands($rows);
        $valid = fn ($value) => is_numeric($value) && $value >= 0 && $value <= self::MAX_AMOUNT;
        $end = 0.0;

        foreach ($rows as $i => $row) {
            if (! $valid($row['from'])) {
                return 'Row '.($i + 1).': "from" must be 0 or more.';
            }

            $name = 'Row from '.self::amountText($row['from'], $unit).': ';

            if (! $valid($row['charge'])) {
                return $name.'the charge must be ₹0 or more.';
            }
            if (self::isPercent($row) && $row['charge'] > 100) {
                return $name.'a % charge can\'t be more than 100%.';
            }
            if ($row['from'] < $end) {
                return $name.'overlaps the row before it, which ends at '.self::amountText($end, $unit).'.';
            }
            if ($row['to'] === null) {
                if ($i < count($rows) - 1) {
                    return $name.'only the last row can have no upper limit.';
                }

                return null;
            }
            if (! $valid($row['to']) || $row['to'] <= $row['from']) {
                return $name.'"to" must be more than "from".';
            }

            $end = $row['to'];
        }

        return null;
    }

    /** ₹1,200 or 2.5 km. */
    private static function amountText($value, string $unit = '₹'): string
    {
        $number = rtrim(rtrim(number_format((float) $value, 2), '0'), '.');

        return $unit === '₹' ? '₹'.$number : $number.' '.$unit;
    }

    /** SQL CASE giving the band charge for a selling price SQL expression (for price filters in queries). */
    public static function takshChargeSql(string $sellingSql): string
    {
        $sql = '(CASE';

        foreach (self::takshBands() as $band) {
            $sql .= ' WHEN '.$sellingSql.' >= '.(float) $band['from']
                .($band['to'] === null ? '' : ' AND '.$sellingSql.' < '.(float) $band['to'])
                .' THEN '.(self::isPercent($band)
                    ? 'ROUND('.$sellingSql.' * '.(float) $band['charge'].' / 100, 2)'
                    : (float) $band['charge']);
        }

        return $sql.' ELSE 0 END)';
    }

    /** One rate, falling back to the value we ship with. */
    public static function value(string $key): float
    {
        $saved = app(SettingRepositoryInterface::class)->value($key);

        return $saved === null || $saved === '' ? (float) self::RATES[$key] : (float) $saved;
    }

    /** The gateway's cut on a selling price, and the GST on that cut. @return array{gateway_fee: float, gateway_fee_gst: float} */
    public static function gatewayFeeOn(float $sellingPrice): array
    {
        $fee = $sellingPrice * self::value('gateway_percent') / 100;
        $gst = $fee * self::value('gateway_gst_percent') / 100;

        return ['gateway_fee' => round($fee, 2), 'gateway_fee_gst' => round($gst, 2)];
    }
}
