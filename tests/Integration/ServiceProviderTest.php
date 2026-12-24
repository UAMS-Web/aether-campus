<?php

declare(strict_types=1);

use Statamic\Facades\Addon;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\Campus\ServiceProvider;

/**
 * The add-on boots inside a minimal Statamic.
 *
 * @command  vendor/bin/pest tests/Integration/ServiceProviderTest.php
 */
it('is discovered by Statamic as an add-on', function (): void {
    // Expect the add-on among those Statamic booted
    expect(Addon::all()->map->package()->all())->toContain('uams-web/aether-campus');
});

it('publishes its config file under the tag the README names', function (): void {
    // Read the paths published under the config tag
    $paths = ServiceProvider::pathsToPublish(null, 'aether-campus-config');

    // Expect the package config to publish to the app's config directory
    expect(array_map(realpath(...), array_keys($paths)))->toBe([realpath(__DIR__.'/../../config/aether-campus.php')])
        ->and(array_values($paths))->toBe([config_path('aether-campus.php')]);
});

it('registers every facilities computed value when the add-on boots', function (): void {
    // Read the computed callbacks Statamic holds for the facilities collection
    $handles = Collection::getComputedCallbacks('facilities')->keys()->sort()->values()->all();

    // Expect the address, parking and reverse-reference computeds, each from its own registrar
    expect($handles)->toBe([
        'areas_served_for_parking',
        'contained_locations',
        'resolved_coordinate',
        'resolved_coordinate_source',
        'resolved_directions_from_parking',
        'resolved_parking_facility',
        'resolved_parking_facility_name',
        'resolved_parking_free',
        'resolved_parking_instructions',
        'resolved_parking_validated',
        'resolved_street_address',
    ]);
});
