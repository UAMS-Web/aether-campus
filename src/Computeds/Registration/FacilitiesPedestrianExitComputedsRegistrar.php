<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Campus\Computeds\Registration;

use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\Campus\Services\ParkingPedestrianExitService;

/**
 * Registers the pedestrian-exit computed on the `facilities` collection: a parking facility's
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
     * Register the computed on `facilities`.
     */
    public function register(): void
    {
        // Alias the injected service for the computed callback
        $service = $this->exits;

        // Resolve the exits and ignore the stored value
        Collection::computed('facilities', 'resolved_pedestrian_exits', fn (Entry $entry, mixed $_stored): ?array => $service->resolveExits($entry));
    }
}
