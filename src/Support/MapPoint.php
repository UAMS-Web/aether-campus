<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Campus\Support;

/**
 * Narrows a stored `map` field value to a coordinate.
 *
 * A stored value is the array form the `gps` fieldtype writes, or the `lat, lng` text an
 * entry keeps until it is next saved; both resolve to the same point.
 */
final class MapPoint
{
    /**
     * Narrow a stored map value to a point with numeric `lat` and `lng`, or null.
     *
     * Text is read as `lat, lng`: two comma-separated numbers, with whitespace allowed around
     * the comma and the numbers, as the `gps` fieldtype reads it. Any other text is no point.
     * A latitude outside -90 to 90, a longitude outside -180 to 180 and a non-finite number
     * are no point either (#177).
     *
     * @return array{lat: float, lng: float, zoom?: int|float}|null
     */
    public static function fromStored(mixed $value): ?array
    {
        // Read `lat, lng` text as the array form it stands for
        if (is_string($value)) {
            $value = self::fromText($value);
        }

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

        // A place on Earth has a latitude from -90 to 90 and a longitude from -180 to 180; the
        // comparison is false for NAN, so a non-finite value is rejected with the out-of-range ones
        if (
            ! ($point['lat'] >= -90.0 && $point['lat'] <= 90.0)
            || ! ($point['lng'] >= -180.0 && $point['lng'] <= 180.0)
        ) {
            return null;
        }

        // Carry the zoom through when one is stored
        if (is_int($value['zoom'] ?? null) || is_float($value['zoom'] ?? null)) {
            $point['zoom'] = $value['zoom'];
        }

        return $point;
    }

    /**
     * Split `lat, lng` text into the array form, or null when it is not exactly two parts.
     *
     * @return array{lat: string, lng: string}|null
     */
    private static function fromText(string $text): ?array
    {
        // Split on the comma; a value is two parts, latitude then longitude
        $parts = explode(',', $text);

        if (count($parts) !== 2) {
            return null;
        }

        return ['lat' => $parts[0], 'lng' => $parts[1]];
    }
}
