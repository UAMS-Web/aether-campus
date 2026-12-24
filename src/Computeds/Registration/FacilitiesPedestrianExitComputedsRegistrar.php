<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Campus\Computeds\Registration;

use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\Campus\CampusCollection;
use UAMSWeb\Aether\Campus\Services\ParkingPedestrianExitService;

/**
 * Registers the pedestrian-exit computed on the `points_of_interest` collection: a parking facility's
 * or parking area's ordered exits.
 */
final readonly class FacilitiesPedestrianExitComputedsRegistrar
{
    /**
     * @param  ParkingPedestrianExitService  $exits  Reads a parking entry's pedestrian exits.
     */
    public function __construct(
        private ParkingPedestrianExitService $exits
    ) {}

    /**
     * Register the computed on `points_of_interest`.
     */
    public function register(): void
    {
        // Alias the injected service for the computed callback
        $service = $this->exits;

        // Resolve the exits and ignore the stored value, on every collection handle the add-on serves
        foreach (CampusCollection::handles() as $collection) {
            Collection::computed($collection, 'resolved_pedestrian_exits', fn (Entry $entry, mixed $_stored): ?array => $service->resolveExits($entry));
        }
    }
}
