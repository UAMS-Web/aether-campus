<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Campus\Services;

use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Fields\Blueprint;
use UAMSWeb\Aether\Campus\Support\MapPoint;

/**
 * Resolves the coordinate to use for a point of interest: its own map point,
 * otherwise the main entrance point of its building (see `BuildingEntranceService`).
 *
 * Only entries of the `point_of_interest` blueprint resolve; any other `points_of_interest`
 * entry yields null so the computed values stay empty on buildings and parking.
 */
final class PointOfInterestCoordinateService
{
    public const string SOURCE_OWN = 'own';

    public const string SOURCE_BUILDING = 'building';

    public const string SOURCE_MISSING = 'missing';

    private const string POINT_OF_INTEREST = 'point_of_interest';

    private const string MAP = 'map';

    private const string BUILDING = 'building';

    /**
     * @param  BuildingEntranceService  $entrances  Resolves a building's main entrance point.
     */
    public function __construct(
        private readonly BuildingEntranceService $entrances
    ) {}

    /**
     * Resolve the coordinate as `lat`, `lng` and, when stored, `zoom`; null when
     * the entry is not a point of interest or neither point exists.
     *
     * @return array{lat: float, lng: float, zoom?: int|float}|null
     */
    public function resolveCoordinate(Entry $entry): ?array
    {
        // Leave every entry that is not a point of interest empty
        if (! $this->isPointOfInterest($entry)) {
            return null;
        }

        // Prefer the place's own point, then its building's main entrance point
        $own = MapPoint::fromStored($entry->get(self::MAP));
        if ($own !== null) {
            return $own;
        }

        $building = $this->building($entry);

        return $building instanceof Entry ? $this->entrances->mainEntrancePoint($building) : null;
    }

    /**
     * Resolve where the coordinate comes from: `own`, `building` or `missing`;
     * null when the entry is not a point of interest.
     */
    public function resolveSource(Entry $entry): ?string
    {
        // Leave every entry that is not a point of interest empty
        if (! $this->isPointOfInterest($entry)) {
            return null;
        }

        // Report the first source that holds a usable point
        if (MapPoint::fromStored($entry->get(self::MAP)) !== null) {
            return self::SOURCE_OWN;
        }

        $building = $this->building($entry);

        return $building instanceof Entry && $this->entrances->mainEntrancePoint($building) !== null
            ? self::SOURCE_BUILDING
            : self::SOURCE_MISSING;
    }

    /**
     * Whether the entry uses the `point_of_interest` blueprint.
     */
    private function isPointOfInterest(Entry $entry): bool
    {
        // Read the entry's blueprint (untyped on the entry contract)
        $blueprint = $entry->blueprint();

        return $blueprint instanceof Blueprint
            && $blueprint->handle() === self::POINT_OF_INTEREST;
    }

    /**
     * Load the building the entry names, or null when none is set or it cannot be loaded.
     */
    private function building(Entry $entry): ?Entry
    {
        // Read the stored relationship value, normalizing an array to its first id
        $value = $entry->get(self::BUILDING);
        if (is_array($value)) {
            $value = $value[0] ?? null;
        }

        // Stop when the reference is not a usable id string
        if (! is_string($value) || $value === '') {
            return null;
        }

        // Load the referenced entry, narrowing to the concrete entry type
        $found = EntryFacade::find($value);

        // `EntryFacade::find()` returns an entry or null, so the check only narrows the type for static analysis.
        // @pest-mutate-ignore: InstanceOfToTrue
        return $found instanceof Entry ? $found : null;
    }
}
