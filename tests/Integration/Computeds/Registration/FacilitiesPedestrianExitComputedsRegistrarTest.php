<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Fields\Blueprint;
use UAMSWeb\Aether\Campus\Computeds\Registration\FacilitiesPedestrianExitComputedsRegistrar;
use UAMSWeb\Aether\Campus\Services\ParkingPedestrianExitService;

uses(MockeryPHPUnitIntegration::class);

/**
 * The registrar puts the pedestrian-exit computed on `facilities` (#145).
 *
 * @command  vendor/bin/pest tests/Integration/Computeds/Registration/FacilitiesPedestrianExitComputedsRegistrarTest.php
 */
it('registers the computed on facilities and delegates it to the service', function (): void {
    // Capture every registration keyed by "collection|handle"
    $captured = [];
    Collection::shouldReceive('computed')->andReturnUsing(
        function (string $collection, string $handle, callable $callback) use (&$captured): void {
            $captured["{$collection}|{$handle}"] = $callback;
        }
    );

    // Use a parking facility with one exit, so the real service resolves it
    $blueprint = Mockery::mock(Blueprint::class);
    $blueprint->shouldReceive('handle')->andReturn('parking_facility');
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('blueprint')->andReturn($blueprint);
    $entry->shouldReceive('get')->with('pedestrian_exits')->andReturn([
        ['id' => 'a', 'label' => 'Stairwell A', 'step_free' => 'yes'],
    ]);

    new FacilitiesPedestrianExitComputedsRegistrar(new ParkingPedestrianExitService)->register();

    // Expect exactly the one handle, ignoring the stored value
    expect(array_keys($captured))->toBe(['facilities|resolved_pedestrian_exits'])
        ->and($captured['facilities|resolved_pedestrian_exits']($entry, 'stored'))->toHaveCount(1);
});
