<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Statamic\Entries\Entry;
use Statamic\Fields\Blueprint;
use UAMSWeb\Aether\Campus\Services\ParkingPedestrianExitService;

uses(MockeryPHPUnitIntegration::class);

/**
 * Build a mocked `points_of_interest` entry.
 *
 * @param  array<string, mixed>  $gets  Stored values keyed by field handle.
 * @return Entry&MockInterface
 */
function exitEntry(string $blueprintHandle, array $gets): Entry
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
 * A stored pedestrian exit row.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function exitRow(string $label, array $overrides = []): array
{
    return ['id' => 'id-'.$label, 'label' => $label, 'step_free' => 'unknown', ...$overrides];
}

/**
 * Unit tests for `ParkingPedestrianExitService` (#145).
 *
 * @command  vendor/bin/pest tests/Integration/Services/ParkingPedestrianExitServiceTest.php
 */
it('leaves every entry that is not a parking facility or area empty', function (string $blueprint): void {
    $entry = exitEntry($blueprint, ['pedestrian_exits' => [exitRow('A')]]);

    expect((new ParkingPedestrianExitService)->resolveExits($entry))->toBeNull();
})->with(['a building' => ['building'], 'a point of interest' => ['point_of_interest']]);

it('leaves an entry with no blueprint empty', function (): void {
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('blueprint')->andReturn(null);

    expect((new ParkingPedestrianExitService)->resolveExits($entry))->toBeNull();
});

it('resolves the exits of both a parking facility and a parking area', function (string $blueprint): void {
    $entry = exitEntry($blueprint, ['pedestrian_exits' => [exitRow('Stairwell A')]]);

    expect(array_column((new ParkingPedestrianExitService)->resolveExits($entry) ?? [], 'label'))->toBe(['Stairwell A']);
})->with(['parking_facility', 'parking_division']);

it('returns an empty list for an entry with no exits', function (mixed $stored): void {
    $entry = exitEntry('parking_facility', ['pedestrian_exits' => $stored]);

    expect((new ParkingPedestrianExitService)->resolveExits($entry))->toBe([]);
})->with(['not stored' => [null], 'an empty list' => [[]], 'a value that is not a list' => ['north']]);

it('orders step-free exits first, then unknown, then not step-free, keeping stored order in each group', function (): void {
    $entry = exitEntry('parking_facility', ['pedestrian_exits' => [
        exitRow('no-1', ['step_free' => 'no']),
        exitRow('unknown-1'),
        exitRow('yes-1', ['step_free' => 'yes']),
        exitRow('no-2', ['step_free' => 'no']),
        exitRow('yes-2', ['step_free' => 'yes']),
        exitRow('unknown-2'),
    ]]);

    $labels = array_column((new ParkingPedestrianExitService)->resolveExits($entry) ?? [], 'label');

    expect($labels)->toBe(['yes-1', 'yes-2', 'unknown-1', 'unknown-2', 'no-1', 'no-2']);
});

it('normalizes every attribute of an exit, keeping its row id', function (): void {
    $entry = exitEntry('parking_division', ['pedestrian_exits' => [[
        'id' => 'abc',
        'label' => '  Elevator to the hospital ',
        'map' => ['lat' => '34.75', 'lng' => -92.32, 'zoom' => 18],
        'step_free' => 'yes',
        'automatic_door' => 'no',
    ]]]);

    expect((new ParkingPedestrianExitService)->resolveExits($entry))->toBe([[
        'id' => 'abc',
        'label' => 'Elevator to the hospital',
        'step_free' => 'yes',
        'automatic_door' => 'no',
        'map' => ['lat' => 34.75, 'lng' => -92.32, 'zoom' => 18],
    ]]);
});

it('reads an exit point stored as `lat, lng` text', function (): void {
    $entry = exitEntry('parking_facility', ['pedestrian_exits' => [exitRow('A', ['map' => '34.74828, -92.32145'])]]);

    $exit = (new ParkingPedestrianExitService)->resolveExits($entry)[0] ?? [];

    expect($exit['map'] ?? null)->toBe(['lat' => 34.74828, 'lng' => -92.32145]);
});

it('reads a missing or damaged value as unknown, empty or without a point', function (mixed $stored): void {
    $entry = exitEntry('parking_facility', ['pedestrian_exits' => [[
        'id' => $stored,
        'label' => $stored,
        'map' => $stored,
        'step_free' => $stored,
        'automatic_door' => $stored,
    ]]]);

    expect((new ParkingPedestrianExitService)->resolveExits($entry))->toBe([[
        'id' => null,
        'label' => '',
        'step_free' => 'unknown',
        'automatic_door' => 'unknown',
        'map' => null,
    ]]);
})->with([
    'nothing stored' => [null],
    'a number' => [1],
    'a boolean' => [true],
]);

it('reads an unlisted access option as unknown and a non-point map as no point', function (): void {
    $entry = exitEntry('parking_facility', ['pedestrian_exits' => [exitRow('A', [
        'step_free' => 'sometimes',
        'automatic_door' => 'sometimes',
        'map' => 'sometimes',
    ])]]);

    $exit = (new ParkingPedestrianExitService)->resolveExits($entry)[0] ?? [];

    expect($exit['step_free'] ?? null)->toBe('unknown')
        ->and($exit['automatic_door'] ?? null)->toBe('unknown')
        ->and(array_key_exists('map', $exit) ? $exit['map'] : 'absent')->toBeNull();
});

it('keeps each access value the blueprint offers', function (string $value): void {
    $entry = exitEntry('parking_facility', ['pedestrian_exits' => [exitRow('A', ['step_free' => $value, 'automatic_door' => $value])]]);

    $exit = (new ParkingPedestrianExitService)->resolveExits($entry)[0] ?? [];

    expect($exit['step_free'] ?? null)->toBe($value)
        ->and($exit['automatic_door'] ?? null)->toBe($value);
})->with(['yes', 'no', 'unknown']);

it('drops stored rows that are not records', function (): void {
    $entry = exitEntry('parking_facility', ['pedestrian_exits' => ['north', null, exitRow('Real')]]);

    expect(array_column((new ParkingPedestrianExitService)->resolveExits($entry) ?? [], 'label'))->toBe(['Real']);
});
