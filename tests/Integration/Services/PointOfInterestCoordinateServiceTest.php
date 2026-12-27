<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Fields\Blueprint;
use UAMSWeb\Aether\Campus\Services\BuildingEntranceService;
use UAMSWeb\Aether\Campus\Services\PointOfInterestCoordinateService;

uses(MockeryPHPUnitIntegration::class);

/**
 * Build a mocked `points_of_interest` entry.
 *
 * @param  array<string, mixed>  $gets  Stored values keyed by field handle.
 * @return Entry&MockInterface
 */
function poiEntry(string $blueprintHandle, array $gets): Entry
{
    $blueprint = Mockery::mock(Blueprint::class);
    $blueprint->shouldReceive('handle')->andReturn($blueprintHandle);

    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('blueprint')->andReturn($blueprint);

    foreach ($gets + ['entrances' => null] as $handle => $value) {
        $entry->shouldReceive('get')->with($handle)->andReturn($value);
    }

    return $entry;
}

/**
 * Unit tests for `PointOfInterestCoordinateService` (#136).
 *
 * @command  vendor/bin/pest tests/Integration/Services/PointOfInterestCoordinateServiceTest.php
 */
it('uses the point of interest own map point', function (): void {
    $place = poiEntry('point_of_interest', ['map' => ['lat' => '34.75', 'lng' => -92.32, 'zoom' => 17], 'building' => null]);
    $service = new PointOfInterestCoordinateService(new BuildingEntranceService);

    expect($service->resolveCoordinate($place))->toBe(['lat' => 34.75, 'lng' => -92.32, 'zoom' => 17])
        ->and($service->resolveSource($place))->toBe('own');
});

it('reads an own map point and a building map point stored as `lat, lng` text', function (): void {
    $service = new PointOfInterestCoordinateService(new BuildingEntranceService);
    $own = poiEntry('point_of_interest', ['map' => '34.74828, -92.32145', 'building' => null]);

    expect($service->resolveCoordinate($own))->toBe(['lat' => 34.74828, 'lng' => -92.32145])
        ->and($service->resolveSource($own))->toBe('own');

    $building = poiEntry('building', ['map' => '34.7, -92.3']);
    EntryFacade::shouldReceive('find')->with('b1')->andReturn($building);
    $place = poiEntry('point_of_interest', ['map' => null, 'building' => ['b1']]);

    expect($service->resolveCoordinate($place))->toBe(['lat' => 34.7, 'lng' => -92.3])
        ->and($service->resolveSource($place))->toBe('building');
});

it('falls back to the main entrance point of the building when it has no point of its own', function (mixed $stored): void {
    $building = poiEntry('building', ['map' => ['lat' => 34.7, 'lng' => -92.3, 'zoom' => 16.5]]);
    EntryFacade::shouldReceive('find')->with('b1')->andReturn($building);
    $place = poiEntry('point_of_interest', ['map' => $stored, 'building' => ['b1']]);
    $service = new PointOfInterestCoordinateService(new BuildingEntranceService);

    expect($service->resolveCoordinate($place))->toBe(['lat' => 34.7, 'lng' => -92.3, 'zoom' => 16.5])
        ->and($service->resolveSource($place))->toBe('building');
})->with([
    'no point stored' => [null],
    'an empty point' => [[]],
    'a point with no longitude' => [['lat' => 34.7]],
    'a point with a non-numeric latitude' => [['lat' => 'north', 'lng' => -92.3]],
    'a point whose latitude is out of range (#177)' => [['lat' => 340, 'lng' => 10]],
]);

it('accepts a building id stored as a string and leaves out a zoom that is not a number', function (): void {
    $building = poiEntry('building', ['map' => ['lat' => 1, 'lng' => 2, 'zoom' => '16']]);
    EntryFacade::shouldReceive('find')->with('b1')->andReturn($building);
    $place = poiEntry('point_of_interest', ['map' => null, 'building' => 'b1']);

    expect(new PointOfInterestCoordinateService(new BuildingEntranceService)->resolveCoordinate($place))->toBe(['lat' => 1.0, 'lng' => 2.0]);
});

it('looks up no building when none is usable, and resolves to no coordinate and the missing source', function (mixed $building): void {
    // Expect no lookup at all for a value that is not a usable id
    EntryFacade::shouldReceive('find')->never();
    $place = poiEntry('point_of_interest', ['map' => null, 'building' => $building]);
    $service = new PointOfInterestCoordinateService(new BuildingEntranceService);

    expect($service->resolveCoordinate($place))->toBeNull()
        ->and($service->resolveSource($place))->toBe('missing');
})->with([
    'no building' => [null],
    'an empty building list' => [[]],
    'a blank id' => [''],
    'a blank id in a list' => [['']],
    'an id that is not a string' => [7],
]);

it('resolves to no coordinate when the building id does not load', function (): void {
    EntryFacade::shouldReceive('find')->with('gone')->andReturn(null);
    $place = poiEntry('point_of_interest', ['map' => null, 'building' => ['gone']]);
    $service = new PointOfInterestCoordinateService(new BuildingEntranceService);

    expect($service->resolveCoordinate($place))->toBeNull()
        ->and($service->resolveSource($place))->toBe('missing');
});

it('reports the missing source when the building has no point either', function (): void {
    $building = poiEntry('building', ['map' => null]);
    EntryFacade::shouldReceive('find')->with('b1')->andReturn($building);
    $place = poiEntry('point_of_interest', ['map' => null, 'building' => ['b1']]);
    $service = new PointOfInterestCoordinateService(new BuildingEntranceService);

    expect($service->resolveCoordinate($place))->toBeNull()
        ->and($service->resolveSource($place))->toBe('missing');
});

it('leaves every other facilities entry empty', function (string $handle): void {
    $entry = poiEntry($handle, ['map' => ['lat' => 1, 'lng' => 2], 'building' => ['b1']]);
    $service = new PointOfInterestCoordinateService(new BuildingEntranceService);

    expect($service->resolveCoordinate($entry))->toBeNull()
        ->and($service->resolveSource($entry))->toBeNull();
})->with(['building', 'building_complex', 'building_division', 'parking_division', 'parking_facility']);

it('leaves an entry with no blueprint empty', function (): void {
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('blueprint')->andReturn(null);
    $service = new PointOfInterestCoordinateService(new BuildingEntranceService);

    expect($service->resolveCoordinate($entry))->toBeNull()
        ->and($service->resolveSource($entry))->toBeNull();
});
