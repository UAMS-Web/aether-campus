<?php

declare(strict_types=1);

use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\Campus\Computeds\Reverse\FacilitiesReverseReferenceComputedValues;
use UAMSWeb\Aether\Campus\Contracts\ResolvesFacilityAddress;
use UAMSWeb\Aether\Campus\Contracts\ResolvesFacilityParking;
use UAMSWeb\Aether\Campus\Services\FacilityInheritedAddressService;
use UAMSWeb\Aether\Campus\Services\FacilityInheritedParkingService;

it('binds the address interface to the facility address service', function (): void {
    expect(app(ResolvesFacilityAddress::class))->toBeInstanceOf(FacilityInheritedAddressService::class);
});

it('binds the parking interface to the facility parking service', function (): void {
    expect(app(ResolvesFacilityParking::class))->toBeInstanceOf(FacilityInheritedParkingService::class);
});

it('publishes the address methods a consumer reads', function (): void {
    expect(get_class_methods(ResolvesFacilityAddress::class))
        ->toBe(['resolveStreetAddress', 'resolveCity', 'resolveState', 'resolvePostalCode']);
});

it('publishes the parking methods a consumer reads', function (): void {
    expect(get_class_methods(ResolvesFacilityParking::class))
        ->toBe([
            'resolveParkingFacility',
            'resolveParkingFacilityName',
            'resolveParkingInstructions',
            'resolveDirectionsFromParking',
            'resolveParkingFree',
            'resolveParkingValidated',
        ]);
});

it('lists no contained locations when the clinical_locations collection is absent', function (): void {
    expect(Collection::find('clinical_locations'))->toBeNull();

    Collection::make('points_of_interest')->save();

    $facility = new StatamicEntry;
    $facility->id('facility-without-clinical');
    $facility->collection('points_of_interest');

    expect(app(FacilitiesReverseReferenceComputedValues::class)
        ->resolveContainedLocations($facility))->toHaveCount(0);
});
