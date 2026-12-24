<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Campus\Computeds\Registration;

use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\Campus\CampusCollection;
use UAMSWeb\Aether\Campus\Services\PointOfInterestCoordinateService;

/**
 * Registers the point-of-interest computeds on the `points_of_interest` collection: the
 * coordinate to use for a place and where that coordinate comes from.
 */
final readonly class FacilitiesPointOfInterestComputedsRegistrar
{
    /**
     * @param  PointOfInterestCoordinateService  $coordinates  Resolves a place's coordinate.
     */
    public function __construct(
        private PointOfInterestCoordinateService $coordinates
    ) {}

    /**
     * Register each point-of-interest computed on `points_of_interest`.
     */
    public function register(): void
    {
        // Alias the injected service for the computed callbacks
        $service = $this->coordinates;

        // Map each computed handle to the callback that resolves its value
        $computeds = [
            'resolved_coordinate' => fn (Entry $entry, mixed $_stored): ?array => $service->resolveCoordinate($entry),
            'resolved_coordinate_source' => fn (Entry $entry, mixed $_stored): ?string => $service->resolveSource($entry),
        ];

        // Register every computed on every collection handle the add-on serves
        foreach (CampusCollection::handles() as $collection) {
            foreach ($computeds as $handle => $callback) {
                Collection::computed($collection, $handle, $callback);
            }
        }
    }
}
