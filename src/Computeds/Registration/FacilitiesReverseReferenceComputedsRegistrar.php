<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Campus\Computeds\Registration;

use Statamic\Facades\Collection;
use UAMSWeb\Aether\Campus\CampusCollection;
use UAMSWeb\Aether\Campus\Computeds\Reverse\FacilitiesReverseReferenceComputedValues;

/**
 * Registers the `points_of_interest` reverse-reference computeds (#1372):
 * `areas_served_for_parking` and `contained_locations` — the areas that name this
 * facility for parking, and the locations contained within it — derived on read by
 * {@see FacilitiesReverseReferenceComputedValues} (no stored back-reference).
 */
final readonly class FacilitiesReverseReferenceComputedsRegistrar
{
    /**
     * @param  FacilitiesReverseReferenceComputedValues  $reverse  Resolves each reverse set.
     */
    public function __construct(
        private FacilitiesReverseReferenceComputedValues $reverse
    ) {}

    /**
     * Register both facilities reverse-reference computeds.
     */
    public function register(): void
    {
        // Cache the injected service for readable first-class-callable bindings.
        $reverse = $this->reverse;

        // Register both on every collection handle the add-on serves
        foreach (CampusCollection::handles() as $collection) {
            // Areas (locations / buildings) that name this facility for parking.
            Collection::computed(
                $collection,
                'areas_served_for_parking',
                $reverse->resolveAreasServedForParking(...)
            );

            // Locations contained within this facility.
            Collection::computed(
                $collection,
                'contained_locations',
                $reverse->resolveContainedLocations(...)
            );
        }
    }
}
