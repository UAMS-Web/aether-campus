<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Fields\Blueprint;
use UAMSWeb\Aether\Campus\Computeds\Registration\FacilitiesPointOfInterestComputedsRegistrar;
use UAMSWeb\Aether\Campus\Services\BuildingEntranceService;
use UAMSWeb\Aether\Campus\Services\PointOfInterestCoordinateService;

uses(MockeryPHPUnitIntegration::class);

// Serve the collection under its own handle only, so each test reads one registration
beforeEach(fn () => config()->set('aether-campus.legacy_handle_fallback', false));

/**
 * The registrar puts the two point-of-interest computeds on `points_of_interest` (#136).
 *
 * @command  vendor/bin/pest tests/Integration/Computeds/Registration/FacilitiesPointOfInterestComputedsRegistrarTest.php
 */
it('registers both computeds on points_of_interest and delegates each to the service', function (): void {
    // Capture every registration keyed by "collection|handle"
    $captured = [];
    Collection::shouldReceive('computed')->andReturnUsing(
        function (string $collection, string $handle, callable $callback) use (&$captured): void {
            $captured["{$collection}|{$handle}"] = $callback;
        }
    );

    // Use a point of interest with its own map point, so the real service resolves both values
    $blueprint = Mockery::mock(Blueprint::class);
    $blueprint->shouldReceive('handle')->andReturn('point_of_interest');
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('blueprint')->andReturn($blueprint);
    $entry->shouldReceive('get')->with('map')->andReturn(['lat' => 1.0, 'lng' => 2.0]);

    new FacilitiesPointOfInterestComputedsRegistrar(new PointOfInterestCoordinateService(new BuildingEntranceService))->register();

    // Expect exactly the two handles, each ignoring the stored value
    expect(array_keys($captured))->toBe(['points_of_interest|resolved_coordinate', 'points_of_interest|resolved_coordinate_source'])
        ->and($captured['points_of_interest|resolved_coordinate']($entry, 'stored'))->toBe(['lat' => 1.0, 'lng' => 2.0])
        ->and($captured['points_of_interest|resolved_coordinate_source']($entry, 'stored'))->toBe('own');
});
