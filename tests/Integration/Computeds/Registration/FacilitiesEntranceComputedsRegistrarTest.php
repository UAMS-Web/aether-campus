<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Fields\Blueprint;
use UAMSWeb\Aether\Campus\Computeds\Registration\FacilitiesEntranceComputedsRegistrar;
use UAMSWeb\Aether\Campus\Services\BuildingEntranceService;

uses(MockeryPHPUnitIntegration::class);

/**
 * The registrar puts the two entrance computeds on `facilities` (#137).
 *
 * @command  vendor/bin/pest tests/Integration/Computeds/Registration/FacilitiesEntranceComputedsRegistrarTest.php
 */
it('registers both computeds on facilities and delegates each to the service', function (): void {
    // Capture every registration keyed by "collection|handle"
    $captured = [];
    Collection::shouldReceive('computed')->andReturnUsing(
        function (string $collection, string $handle, callable $callback) use (&$captured): void {
            $captured["{$collection}|{$handle}"] = $callback;
        }
    );

    // Use a building with one main entrance that has a point, so the real service resolves both values
    $blueprint = Mockery::mock(Blueprint::class);
    $blueprint->shouldReceive('handle')->andReturn('building');
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('blueprint')->andReturn($blueprint);
    $entry->shouldReceive('get')->with('entrances')->andReturn([
        ['id' => 'a', 'label' => 'Main', 'is_main' => true, 'step_free' => 'yes', 'map' => ['lat' => 1.0, 'lng' => 2.0]],
    ]);

    new FacilitiesEntranceComputedsRegistrar(new BuildingEntranceService)->register();

    // Expect exactly the two handles, each ignoring the stored value
    expect(array_keys($captured))->toBe(['facilities|resolved_entrances', 'facilities|resolved_main_entrance_coordinate'])
        ->and($captured['facilities|resolved_entrances']($entry, 'stored'))->toHaveCount(1)
        ->and($captured['facilities|resolved_main_entrance_coordinate']($entry, 'stored'))->toBe(['lat' => 1.0, 'lng' => 2.0]);
});
