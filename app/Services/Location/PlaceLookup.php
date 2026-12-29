<?php

namespace App\Services\Location;

interface PlaceLookup
{
    /** Places matching a typed address; one without coordinates has a place_id for details(). @return list<array<string, mixed>> */
    public function search(string $query, int $limit = 6): array;

    /** The full place (coordinates, address) behind a place_id that search() gave. */
    public function details(string $placeId): ?array;

    /** The place at a point, or null when nothing is known there. */
    public function reverse(float $latitude, float $longitude): ?array;
}
