<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Statamic\Entries\Entry;
use Statamic\Fields\Blueprint;
use UAMSWeb\Aether\Campus\Services\BuildingEntranceService;

uses(MockeryPHPUnitIntegration::class);

/**
 * Build a mocked `points_of_interest` entry.
 *
 * @param  array<string, mixed>  $gets  Stored values keyed by field handle.
 * @return Entry&MockInterface
 */
function entranceEntry(string $blueprintHandle, array $gets): Entry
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
 * A stored entrance row.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function entranceRow(string $label, array $overrides = []): array
{
    return ['id' => 'id-'.$label, 'label' => $label, 'is_main' => false, 'step_free' => 'unknown', ...$overrides];
}

/**
 * Unit tests for `BuildingEntranceService` (#137).
 *
 * @command  vendor/bin/pest tests/Integration/Services/BuildingEntranceServiceTest.php
 */
it('leaves every entry that is not a building empty', function (string $blueprint): void {
    $entry = entranceEntry($blueprint, ['entrances' => [entranceRow('A')], 'map' => ['lat' => 1, 'lng' => 2]]);
    $service = new BuildingEntranceService;

    expect($service->resolveEntrances($entry))->toBeNull()
        ->and($service->resolveMainEntranceCoordinate($entry))->toBeNull();
})->with(['a point of interest' => ['point_of_interest'], 'a parking facility' => ['parking_facility']]);

it('leaves an entry with no blueprint empty', function (): void {
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('blueprint')->andReturn(null);

    expect((new BuildingEntranceService)->resolveEntrances($entry))->toBeNull();
});

it('returns an empty list for a building with no entrances', function (mixed $stored): void {
    $building = entranceEntry('building', ['entrances' => $stored]);

    expect((new BuildingEntranceService)->resolveEntrances($building))->toBe([]);
})->with(['not stored' => [null], 'an empty list' => [[]], 'a value that is not a list' => ['north']]);

it('orders step-free entrances first, then unknown, then not step-free, main entrances ahead of the rest of each group', function (): void {
    $building = entranceEntry('building', ['entrances' => [
        entranceRow('no', ['step_free' => 'no']),
        entranceRow('unknown-1'),
        entranceRow('yes-1', ['step_free' => 'yes']),
        entranceRow('no-main', ['step_free' => 'no', 'is_main' => true]),
        entranceRow('unknown-main', ['is_main' => true]),
        entranceRow('yes-main', ['step_free' => 'yes', 'is_main' => true]),
        entranceRow('yes-2', ['step_free' => 'yes']),
        entranceRow('unknown-2'),
    ]]);

    $labels = array_column((new BuildingEntranceService)->resolveEntrances($building) ?? [], 'label');

    // Expect stored order inside each tie
    expect($labels)->toBe(['yes-main', 'yes-1', 'yes-2', 'unknown-main', 'unknown-1', 'unknown-2', 'no-main', 'no']);
});

it('normalizes every attribute of an entrance', function (): void {
    $building = entranceEntry('building', ['entrances' => [[
        'id' => 'abc',
        'label' => '  North entrance ',
        'is_main' => true,
        'map' => ['lat' => '34.75', 'lng' => -92.32, 'zoom' => 18],
        'step_free' => 'yes',
        'automatic_door' => 'no',
        'opens_by' => 'button',
        'hours_note' => ' Open 6 a.m. to 8 p.m. ',
        'arrival_description' => 'Past the fountain.',
    ]]]);

    expect((new BuildingEntranceService)->resolveEntrances($building))->toBe([[
        'id' => 'abc',
        'label' => 'North entrance',
        'is_main' => true,
        'step_free' => 'yes',
        'automatic_door' => 'no',
        'opens_by' => 'button',
        'hours_note' => 'Open 6 a.m. to 8 p.m.',
        'arrival_description' => 'Past the fountain.',
        'map' => ['lat' => 34.75, 'lng' => -92.32, 'zoom' => 18],
    ]]);
});

it('reads a missing or damaged access value as unknown and an unlisted door option as none', function (mixed $stored): void {
    $building = entranceEntry('building', ['entrances' => [[
        'is_main' => $stored,
        'step_free' => $stored,
        'automatic_door' => $stored,
        'opens_by' => $stored,
    ]]]);

    $entrance = (new BuildingEntranceService)->resolveEntrances($building)[0] ?? [];

    expect($entrance['is_main'] ?? null)->toBeFalse()
        ->and($entrance['step_free'] ?? null)->toBe('unknown')
        ->and($entrance['automatic_door'] ?? null)->toBe('unknown')
        ->and($entrance['opens_by'] ?? null)->toBeNull();
})->with([
    'nothing stored' => [null],
    'true as a string' => ['true'],
    'a boolean' => [false],
    'an unlisted option' => ['sometimes'],
    'blank text' => ['   '],
    'a number' => [1],
]);

it('reads a missing or damaged text value as empty', function (mixed $stored): void {
    $building = entranceEntry('building', ['entrances' => [[
        'label' => $stored,
        'hours_note' => $stored,
        'arrival_description' => $stored,
        'map' => $stored,
    ]]]);

    expect((new BuildingEntranceService)->resolveEntrances($building))->toBe([[
        'id' => null,
        'label' => '',
        'is_main' => false,
        'step_free' => 'unknown',
        'automatic_door' => 'unknown',
        'opens_by' => null,
        'hours_note' => null,
        'arrival_description' => null,
        'map' => null,
    ]]);
})->with([
    'nothing stored' => [null],
    'blank text' => ['   '],
    'a number' => [1],
    'a boolean' => [true],
]);

it('keeps each door option the blueprint offers', function (string $option): void {
    $building = entranceEntry('building', ['entrances' => [entranceRow('A', ['opens_by' => $option])]]);

    expect((new BuildingEntranceService)->resolveEntrances($building)[0]['opens_by'] ?? null)->toBe($option);
})->with(['push', 'button', 'staff']);

it('reads unknown as its own value and does not treat it as step-free', function (): void {
    $building = entranceEntry('building', ['entrances' => [entranceRow('A', ['step_free' => 'unknown'])]]);
    $service = new BuildingEntranceService;

    $entrances = $service->resolveEntrances($building) ?? [];

    expect($entrances[0]['step_free'] ?? null)->toBe('unknown')
        ->and($service->filterStepFree($entrances, 'true'))->toBe([]);
});

it('drops stored rows that are not records', function (): void {
    $building = entranceEntry('building', ['entrances' => ['north', null, entranceRow('Real')]]);

    expect(array_column((new BuildingEntranceService)->resolveEntrances($building) ?? [], 'label'))->toBe(['Real']);
});

it('uses the first main entrance that has a point as the main entrance coordinate', function (): void {
    $building = entranceEntry('building', [
        'map' => ['lat' => 1, 'lng' => 1],
        'entrances' => [
            entranceRow('side', ['map' => ['lat' => 5, 'lng' => 5]]),
            entranceRow('main-no-point', ['is_main' => true]),
            entranceRow('main-1', ['is_main' => true, 'map' => ['lat' => 2, 'lng' => 3, 'zoom' => 17]]),
            entranceRow('main-2', ['is_main' => true, 'map' => ['lat' => 9, 'lng' => 9]]),
        ],
    ]);
    $service = new BuildingEntranceService;

    expect($service->resolveMainEntranceCoordinate($building))->toBe(['lat' => 2.0, 'lng' => 3.0, 'zoom' => 17])
        ->and($service->mainEntrancePoint($building))->toBe(['lat' => 2.0, 'lng' => 3.0, 'zoom' => 17]);
});

it('reads an entrance point and a building point stored as `lat, lng` text', function (): void {
    $withEntrance = entranceEntry('building', [
        'map' => '1, 1',
        'entrances' => [entranceRow('main', ['is_main' => true, 'map' => '34.74828, -92.32145'])],
    ]);
    $withoutEntrance = entranceEntry('building', ['map' => '34.7, -92.3', 'entrances' => null]);
    $service = new BuildingEntranceService;

    expect($service->resolveMainEntranceCoordinate($withEntrance))->toBe(['lat' => 34.74828, 'lng' => -92.32145])
        ->and($service->resolveMainEntranceCoordinate($withoutEntrance))->toBe(['lat' => 34.7, 'lng' => -92.3]);
});

it('falls back to the building map point when no main entrance has a point', function (mixed $entrances): void {
    $building = entranceEntry('building', ['map' => ['lat' => 1, 'lng' => 2], 'entrances' => $entrances]);

    expect((new BuildingEntranceService)->resolveMainEntranceCoordinate($building))->toBe(['lat' => 1.0, 'lng' => 2.0]);
})->with([
    'no entrances' => [null],
    'no entrance flagged main' => [[['label' => 'A', 'map' => ['lat' => 7, 'lng' => 7]]]],
    'a main entrance with no point' => [[['label' => 'A', 'is_main' => true]]],
    'a main entrance whose point is out of range (#177)' => [[['label' => 'A', 'is_main' => true, 'map' => ['lat' => 340, 'lng' => 10]]]],
]);

it('has no main entrance coordinate when neither the entrances nor the building have a point', function (): void {
    $building = entranceEntry('building', ['map' => null, 'entrances' => [entranceRow('A', ['is_main' => true])]]);

    expect((new BuildingEntranceService)->resolveMainEntranceCoordinate($building))->toBeNull();
});

it('filters by step-free status, accepting each spelling', function (string $filter, array $expected): void {
    $entrances = (new BuildingEntranceService)->resolveEntrances(entranceEntry('building', ['entrances' => [
        entranceRow('Y', ['step_free' => 'yes']),
        entranceRow('N', ['step_free' => 'no']),
        entranceRow('U'),
    ]])) ?? [];

    $kept = (new BuildingEntranceService)->filterStepFree($entrances, $filter);

    // Expect a list, so a caller can index it from zero
    expect(array_column($kept, 'label'))->toBe($expected)
        ->and(array_keys($kept))->toBe(array_keys($expected));
})->with([
    'true' => ['true', ['Y']],
    'yes' => ['yes', ['Y']],
    'false' => ['false', ['N']],
    'no' => ['no', ['N']],
    'unknown' => ['unknown', ['U']],
    'upper case with spaces' => ['  TRUE ', ['Y']],
]);

it('keeps every entrance when the filter is missing or blank', function (?string $filter): void {
    $entrances = [entranceRow('A'), entranceRow('B', ['step_free' => 'no'])];
    $normalized = (new BuildingEntranceService)->resolveEntrances(entranceEntry('building', ['entrances' => $entrances])) ?? [];

    expect((new BuildingEntranceService)->filterStepFree($normalized, $filter))->toBe($normalized);
})->with([[null], [''], ['   ']]);

it('keeps nothing and logs a warning for a filter value it does not recognize', function (): void {
    Log::shouldReceive('warning')->once()->with(Mockery::type('string'), ['step_free' => 'maybe']);
    $normalized = (new BuildingEntranceService)->resolveEntrances(entranceEntry('building', ['entrances' => [entranceRow('A')]])) ?? [];

    expect((new BuildingEntranceService)->filterStepFree($normalized, 'maybe'))->toBe([]);
});
