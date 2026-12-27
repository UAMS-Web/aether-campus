<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Statamic\Facades\Addon;
use Statamic\Facades\Collection;
use Statamic\Stache\Stache;
use Statamic\Stache\Stores\TaxonomiesStore;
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

it('registers every points_of_interest computed value when the add-on boots', function (): void {
    // Read the computed callbacks Statamic holds for the points_of_interest collection
    $handles = Collection::getComputedCallbacks('points_of_interest')->keys()->sort()->values()->all();

    // Expect the address, parking and reverse-reference computeds, each from its own registrar
    expect($handles)->toBe([
        'areas_served_for_parking',
        'contained_locations',
        'coterminous_location',
        'resolved_coordinate',
        'resolved_coordinate_source',
        'resolved_directions_from_parking',
        'resolved_entrances',
        'resolved_main_entrance_coordinate',
        'resolved_parking_facility',
        'resolved_parking_facility_name',
        'resolved_parking_free',
        'resolved_parking_instructions',
        'resolved_parking_validated',
        'resolved_pedestrian_exits',
        'resolved_street_address',
    ]);
});

it('creates the points-of-interest category taxonomy when it boots over a writable taxonomy directory', function (): void {
    // Point the taxonomy store at a directory of its own, so no worker shares it
    $directory = sys_get_temp_dir().'/aether-campus-boot-'.uniqid('', true);
    mkdir($directory);

    try {
        /** @var TaxonomiesStore $store */
        $store = app(Stache::class)->store('taxonomies');
        $store->directory($directory);

        // Boot the add-on again over that directory
        new ServiceProvider(app())->bootAddon();

        // Expect the taxonomy file under its stable handle
        expect($directory.'/point_of_interest_categories.yaml')->toBeFile();
    } finally {
        File::deleteDirectory($directory);
    }
});
