<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Campus\Support;

/**
 * Narrows a stored `map` field value to a coordinate.
 */
final class MapPoint
{
    /**
     * Narrow a stored map value to a point with numeric `lat` and `lng`, or null.
     *
     * @return array{lat: float, lng: float, zoom?: int|float}|null
     */
    public static function fromStored(mixed $value): ?array
    {
        // A point is an array carrying numeric latitude and longitude
        if (
            ! is_array($value)
            || ! is_numeric($value['lat'] ?? null)
            || ! is_numeric($value['lng'] ?? null)
        ) {
            return null;
        }

        // Keep the two coordinates as floats
        $point = ['lat' => (float) $value['lat'], 'lng' => (float) $value['lng']];

        // Carry the zoom through when one is stored
        if (is_int($value['zoom'] ?? null) || is_float($value['zoom'] ?? null)) {
            $point['zoom'] = $value['zoom'];
        }

        return $point;
    }
}
