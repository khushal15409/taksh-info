<?php

namespace App\Services\Common;

use App\Helpers\QuickDelivery;
use App\Models\Vendor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Where a seller's Standard products may be sold, by GST registration (taksh-admin's App\Support\GstStateRule):
 *
 *  - A seller with a GSTIN sells anywhere.
 *  - A seller without one sells only inside the seller's own state.
 *
 * Nothing is hidden on a guess: when the customer's state or the seller's state is not known, the seller is not restricted.
 */
class GstStateRule
{
    /** A GSTIN: 2-digit state code + 13 letters / digits. */
    public static function isRegistered(?string $gstNumber): bool
    {
        $gst = strtoupper(preg_replace('/\s+/', '', (string) $gstNumber));

        return (bool) preg_match('/^[0-9]{2}[A-Z0-9]{13}$/', $gst);
    }

    /** "Jammu & Kashmir", "JAMMU AND KASHMIR" -> "jammuandkashmir"; null when empty. */
    public static function normalizeState(?string $state): ?string
    {
        $s = mb_strtolower(trim((string) $state));
        $s = str_replace('&', 'and', $s);
        $s = preg_replace('/[^a-z]/', '', $s);

        return $s === '' ? null : $s;
    }

    /** The state of an Indian pincode (pincodes table), or null when unknown. */
    public static function stateOfPincode(mixed $pincode): ?string
    {
        $pin = is_scalar($pincode) ? QuickDelivery::normalizePincode($pincode) : null;
        if ($pin === null) {
            return null;
        }

        return self::remember('gst_state:pin:'.$pin, fn () => self::normalizeState(DB::table('pincodes')->where('pincode', $pin)
            ->whereNotNull('statename')->where('statename', '!=', '')
            ->orderBy('id')->value('statename')));
    }

    /** The state of the post office nearest to a point (within about 25 km), or null. */
    public static function stateNear(mixed $lat, mixed $lng): ?string
    {
        if (! QuickDelivery::validCoordinates($lat, $lng)) {
            return null;
        }
        $lat = round((float) $lat, 4);
        $lng = round((float) $lng, 4);
        $box = 0.25;

        return self::remember('gst_state:near:'.$lat.','.$lng, function () use ($lat, $lng, $box) {
            $row = DB::table('pincodes')
                ->whereBetween('latitude', [$lat - $box, $lat + $box])
                ->whereBetween('longitude', [$lng - $box, $lng + $box])
                ->whereNotNull('statename')->where('statename', '!=', '')
                ->orderByRaw('(latitude - ?) * (latitude - ?) + (longitude - ?) * (longitude - ?)', [$lat, $lat, $lng, $lng])
                ->first(['statename']);

            return self::normalizeState($row->statename ?? null);
        });
    }

    private static function remember(string $key, \Closure $lookup): ?string
    {
        try {
            $value = Cache::remember($key, now()->addDay(), fn () => $lookup() ?? '');
        } catch (\Throwable) {
            $value = $lookup() ?? '';
        }

        return $value === '' ? null : (string) $value;
    }

    /** The customer's state: from the pincode, else from the coordinates; null when unknown. */
    public static function customerState(mixed $pincode, mixed $lat = null, mixed $lng = null): ?string
    {
        return self::stateOfPincode($pincode) ?? self::stateNear($lat, $lng);
    }

    /** Registered sellers sell anywhere; others only where the customer is in their state. Unknown on either side = allowed. */
    public static function allows(bool $registered, ?string $vendorState, ?string $customerState): bool
    {
        return $registered || $customerState === null || $vendorState === null || $vendorState === $customerState;
    }

    /** May this seller's Standard products be sold to a customer in $customerState? */
    public static function canSellTo(Vendor $vendor, ?string $customerState): bool
    {
        if ($customerState === null || self::isRegistered($vendor->gst_number)) {
            return true;
        }

        return self::allows(false, self::vendorState($vendor), $customerState);
    }

    /** The seller's own state, else the state of the shop's pincode; null when unknown. */
    public static function vendorState(Vendor $vendor): ?string
    {
        $name = $vendor->state_id ? DB::table('states')->where('id', $vendor->state_id)->value('name') : null;

        return self::normalizeState($name) ?? self::stateOfPincode($vendor->shop_pincode);
    }

    /**
     * Sellers without a GSTIN whose (known) state is not $customerState. Empty when the customer's state is unknown.
     *
     * @return array<int, int>
     */
    public static function blockedVendorIds(?string $customerState): array
    {
        if ($customerState === null) {
            return [];
        }

        return DB::table('vendors')
            ->where(fn ($q) => $q->whereNull('vendors.gst_number')
                ->orWhereRaw("LENGTH(REPLACE(TRIM(vendors.gst_number), ' ', '')) <> 15"))
            ->select('vendors.id', 'vendors.gst_number')
            ->selectRaw('(SELECT s.name FROM states s WHERE s.id = vendors.state_id) as state_name')
            ->selectRaw('(SELECT p.statename FROM pincodes p WHERE p.pincode = vendors.shop_pincode AND p.statename IS NOT NULL AND p.statename != \'\' ORDER BY p.id LIMIT 1) as pincode_state')
            ->get()
            ->reject(fn ($v) => self::allows(
                self::isRegistered($v->gst_number),
                self::normalizeState($v->state_name) ?? self::normalizeState($v->pincode_state),
                $customerState,
            ))
            ->map(fn ($v) => (int) $v->id)
            ->values()
            ->all();
    }
}
