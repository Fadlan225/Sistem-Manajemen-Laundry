<?php

namespace App\Services;

class OngkirService
{
    // ── Ongkir tariff ───────────────────────────────────────────────────────
    const BASE_PRICE    = 5000;   // IDR
    const PER_KM_PRICE  = 2000;   // IDR per km
    const EARTH_RADIUS  = 6371;   // km

    /**
     * Calculate ongkir from distance in metres.
     * Returns integer rupiah (rounded up to nearest 500).
     */
    public static function calculate(float $distanceMetres): int
    {
        $km     = $distanceMetres / 1000;
        $raw    = self::BASE_PRICE + ($km * self::PER_KM_PRICE);
        // Round up to nearest 500
        return (int) ceil($raw / 500) * 500;
    }

    /**
     * Haversine distance between two lat/lng points.
     * Returns distance in metres.
     */
    public static function haversine(
        float $lat1, float $lng1,
        float $lat2, float $lng2,
    ): float {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLng / 2) ** 2;

        $c = 2 * asin(sqrt($a));

        return self::EARTH_RADIUS * $c * 1000; // metres
    }

    /**
     * Format distance for UI display.
     */
    public static function formatDistance(float $metres): string
    {
        if ($metres < 1000) {
            return round($metres) . ' m';
        }
        return number_format($metres / 1000, 1) . ' km';
    }
}
