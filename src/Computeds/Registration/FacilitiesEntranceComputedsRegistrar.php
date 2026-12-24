<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Campus\Computeds\Registration;

use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\Campus\CampusCollection;
use UAMSWeb\Aether\Campus\Services\BuildingEntranceService;

/**
 * Registers the entrance computeds on the `points_of_interest` collection: a building's ordered
 * entrances and the coordinate of its main entrance.
 */
final readonly class FacilitiesEntranceComputedsRegistrar
{
    /**
     * @param  BuildingEntranceService  $entrances  Reads a building's entrances.
     */
    public function __construct(
        private BuildingEntranceService $entrances
    ) {}

    /**
     * Register each entrance computed on `points_of_interest`.
     */
    public function register(): void
    {
        // Alias the injected service for the computed callbacks
        $service = $this->entrances;

        // Map each computed handle to the callback that resolves its value
        $computeds = [
            'resolved_entrances' => fn (Entry $entry, mixed $_stored): ?array => $service->resolveEntrances($entry),
            'resolved_main_entrance_coordinate' => fn (Entry $entry, mixed $_stored): ?array => $service->resolveMainEntranceCoordinate($entry),
        ];

        // Register every computed on every collection handle the add-on serves
        foreach (CampusCollection::handles() as $collection) {
            foreach ($computeds as $handle => $callback) {
                Collection::computed($collection, $handle, $callback);
            }
        }
    }
}
