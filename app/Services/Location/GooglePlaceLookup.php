<?php

namespace App\Services\Location;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Address search through Google Places, India only, as in the app (taksh-admin's GooglePlacesService). The key is only ever sent to
 * Google: it is never logged and never reaches the browser. The address at a point still comes from OpenStreetMap.
 */
class GooglePlaceLookup implements PlaceLookup
{
    public function __construct(private readonly NominatimPlaceLookup $map) {}

    public function search(string $query, int $limit = 6): array
    {
        $body = $this->call('/autocomplete/json', ['input' => trim($query), 'components' => 'country:in']);

        return collect($body['predictions'] ?? [])->filter(fn ($p) => ! empty($p['place_id']))->take($limit)
            ->map(fn ($p) => ['place_id' => (string) $p['place_id'], 'display_name' => (string) ($p['description'] ?? '')])->values()->all();
    }

    public function details(string $placeId): ?array
    {
        $result = $this->call('/details/json', ['place_id' => $placeId, 'fields' => 'geometry,formatted_address,address_component'])['result'] ?? [];
        $point = $result['geometry']['location'] ?? null;
        if (! isset($point['lat'], $point['lng'])) {
            return null;
        }
        $part = fn (string ...$types) => (string) (collect($result['address_components'] ?? [])->first(fn ($c) => array_intersect($types, $c['types'] ?? []) !== [])['long_name'] ?? '');

        return [
            'display_name' => (string) ($result['formatted_address'] ?? ''),
            'latitude' => (float) $point['lat'],
            'longitude' => (float) $point['lng'],
            'address' => [
                'line' => trim($part('street_number').' '.$part('route')) ?: $part('sublocality_level_1', 'sublocality'),
                'area' => $part('sublocality_level_1', 'sublocality', 'neighborhood'),
                'city' => $part('locality') ?: $part('administrative_area_level_3') ?: $part('administrative_area_level_2'),
                'state' => $part('administrative_area_level_1'),
                'pincode' => $part('postal_code'),
            ],
        ];
    }

    public function reverse(float $latitude, float $longitude): ?array
    {
        return $this->map->reverse($latitude, $longitude);
    }

    /** One Google call; its body when the status is OK or ZERO_RESULTS. */
    private function call(string $path, array $params): array
    {
        try {
            $response = Http::timeout((int) config('services.google_places.timeout'))->acceptJson()
                ->get(rtrim((string) config('services.google_places.base_url'), '/').$path, $params + ['key' => config('services.google_places.key')]);
        } catch (\Throwable) {
            Log::warning('Google Places: connection failed', ['path' => $path]);   // the exception's message holds the key
            throw new LookupUnavailable();
        }

        $status = (string) $response->json('status');
        if ($response->failed() || ! in_array($status, ['OK', 'ZERO_RESULTS'], true)) {
            Log::warning('Google Places: request not served', ['path' => $path, 'http' => $response->status(), 'status' => $status]);
            throw new LookupUnavailable();
        }

        return $response->json();
    }
}
