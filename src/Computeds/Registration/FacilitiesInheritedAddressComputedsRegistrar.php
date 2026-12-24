<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Campus\Computeds\Registration;

use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\Campus\CampusCollection;
use UAMSWeb\Aether\Campus\Services\FacilityInheritedAddressService;

/**
 * Registers the `points_of_interest` collection computed that exposes each entry's
 * effective (own-or-inherited) street address for templates and structured data.
 */
final readonly class FacilitiesInheritedAddressComputedsRegistrar
{
    /**
     * @param  FacilityInheritedAddressService  $facilityInheritedAddress  Resolves the own-or-inherited street address.
     */
    public function __construct(
        private FacilityInheritedAddressService $facilityInheritedAddress
    ) {}

    /**
     * Register the `resolved_street_address` computed on the `points_of_interest` collection.
     */
    public function register(): void
    {
        // Alias the injected service for the computed callback
        $service = $this->facilityInheritedAddress;

        // Register the effective street address resolved from self or ancestors, on every collection handle the add-on serves
        foreach (CampusCollection::handles() as $collection) {
            Collection::computed(
                $collection,
                'resolved_street_address',
                fn (Entry $entry, mixed $_stored): ?string => $service->resolveStreetAddress($entry)
            );
        }
    }
}
