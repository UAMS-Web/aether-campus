<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Fields\Blueprint;
use UAMSWeb\Aether\Campus\Services\PointOfInterestCoordinateService;

uses(MockeryPHPUnitIntegration::class);

/**
 * Build a mocked `facilities` entry.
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

    foreach ($gets as $handle => $value) {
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
    $service = new PointOfInterestCoordinateService;

    expect($service->resolveCoordinate($place))->toBe(['lat' => 34.75, 'lng' => -92.32, 'zoom' => 17])
        ->and($service->resolveSource($place))->toBe('own');
});

it('falls back to the main entrance point of the building when it has no point of its own', function (mixed $stored): void {
    $building = poiEntry('building', ['map' => ['lat' => 34.7, 'lng' => -92.3, 'zoom' => 16.5]]);
    EntryFacade::shouldReceive('find')->with('b1')->andReturn($building);
    $place = poiEntry('point_of_interest', ['map' => $stored, 'building' => ['b1']]);
    $service = new PointOfInterestCoordinateService;

    expect($service->resolveCoordinate($place))->toBe(['lat' => 34.7, 'lng' => -92.3, 'zoom' => 16.5])
        ->and($service->resolveSource($place))->toBe('building');
})->with([
    'no point stored' => [null],
    'an empty point' => [[]],
    'a point with no longitude' => [['lat' => 34.7]],
    'a point with a non-numeric latitude' => [['lat' => 'north', 'lng' => -92.3]],
]);

it('accepts a building id stored as a string and leaves out a zoom that is not a number', function (): void {
    $building = poiEntry('building', ['map' => ['lat' => 1, 'lng' => 2, 'zoom' => '16']]);
    EntryFacade::shouldReceive('find')->with('b1')->andReturn($building);
    $place = poiEntry('point_of_interest', ['map' => null, 'building' => 'b1']);

    expect((new PointOfInterestCoordinateService)->resolveCoordinate($place))->toBe(['lat' => 1.0, 'lng' => 2.0]);
});

it('resolves to no coordinate and the missing source when neither point exists', function (mixed $building): void {
    EntryFacade::shouldReceive('find')->andReturn(null);
    $place = poiEntry('point_of_interest', ['map' => null, 'building' => $building]);
    $service = new PointOfInterestCoordinateService;

    expect($service->resolveCoordinate($place))->toBeNull()
        ->and($service->resolveSource($place))->toBe('missing');
})->with([
    'no building' => [null],
    'an empty building list' => [[]],
    'a blank id' => [''],
    'a building id that does not load' => [['gone']],
]);

it('reports the missing source when the building has no point either', function (): void {
    $building = poiEntry('building', ['map' => null]);
    EntryFacade::shouldReceive('find')->with('b1')->andReturn($building);
    $place = poiEntry('point_of_interest', ['map' => null, 'building' => ['b1']]);
    $service = new PointOfInterestCoordinateService;

    expect($service->resolveCoordinate($place))->toBeNull()
        ->and($service->resolveSource($place))->toBe('missing');
});

it('leaves every other facilities entry empty', function (string $handle): void {
    $entry = poiEntry($handle, ['map' => ['lat' => 1, 'lng' => 2], 'building' => ['b1']]);
    $service = new PointOfInterestCoordinateService;

    expect($service->resolveCoordinate($entry))->toBeNull()
        ->and($service->resolveSource($entry))->toBeNull();
})->with(['building', 'building_complex', 'building_division', 'parking_division', 'parking_facility']);

it('leaves an entry with no blueprint empty', function (): void {
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('blueprint')->andReturn(null);
    $service = new PointOfInterestCoordinateService;

    expect($service->resolveCoordinate($entry))->toBeNull()
        ->and($service->resolveSource($entry))->toBeNull();
});
