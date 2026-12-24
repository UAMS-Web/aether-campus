<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fields\Fieldtype;
use Symfony\Component\Yaml\Yaml;
use UAMSWeb\Aether\Campus\ServiceProvider;

/*
|--------------------------------------------------------------------------
| The parking blueprints' pedestrian exits grid (#145)
|--------------------------------------------------------------------------
|
| @command vendor/bin/pest tests/Integration/Blueprints/ParkingPedestrianExitsBlueprintTest.php
*/

/**
 * Find a field entry by handle anywhere in a parsed blueprint.
 *
 * @param  array<array-key, mixed>  $node  A parsed YAML node, walked recursively.
 * @return ?array<array-key, mixed> The entry, or null when absent.
 */
function exitBlueprintEntry(array $node, string $handle): ?array
{
    // Return the node when it is the entry being looked for
    if (($node['handle'] ?? null) === $handle && array_key_exists('field', $node)) {
        return $node;
    }

    // Walk the nested nodes
    foreach ($node as $child) {
        if (is_array($child) && ($found = exitBlueprintEntry($child, $handle)) !== null) {
            return $found;
        }
    }

    return null;
}

/**
 * A parsed `points_of_interest` blueprint.
 *
 * @return array<array-key, mixed>
 */
function parkingBlueprintYaml(string $blueprint): array
{
    /** @var array<array-key, mixed> $parsed */
    $parsed = Yaml::parseFile(ServiceProvider::collectionBlueprintPath('points_of_interest')."/{$blueprint}.yaml");

    return $parsed;
}

/**
 * The configuration of the `pedestrian_exits` grid, as written in the blueprint.
 *
 * @return array<string, mixed>
 */
function pedestrianExitsGridConfig(string $blueprint): array
{
    /** @var array<string, mixed> $field */
    $field = exitBlueprintEntry(parkingBlueprintYaml($blueprint), 'pedestrian_exits')['field'] ?? [];

    return $field;
}

/**
 * The grid's row field entries, keyed by handle.
 *
 * @return array<string, array<string, mixed>>
 */
function pedestrianExitRowEntries(string $blueprint): array
{
    /** @var list<array<string, mixed>> $rows */
    $rows = pedestrianExitsGridConfig($blueprint)['fields'] ?? [];

    $byHandle = [];
    foreach ($rows as $row) {
        $handle = $row['handle'];
        if (is_string($handle)) {
            $byHandle[$handle] = $row;
        }
    }

    return $byHandle;
}

/**
 * The option keys of one row field.
 *
 * @return list<mixed>
 */
function pedestrianExitOptionKeys(string $blueprint, string $handle): array
{
    $field = pedestrianExitRowEntries($blueprint)[$handle]['field'] ?? [];
    $options = is_array($field) ? ($field['options'] ?? []) : [];

    return is_array($options) ? array_column($options, 'key') : [];
}

it('offers an optional, reorderable pedestrian exits grid', function (string $blueprint): void {
    $config = pedestrianExitsGridConfig($blueprint);

    // Expect a grid that is not required, so an entry with no exits still validates
    expect($config['type'] ?? null)->toBe('grid')
        ->and($config['reorderable'] ?? null)->toBeTrue()
        ->and($config)->not->toHaveKey('validate')
        ->and($config)->not->toHaveKey('required');
})->with(['parking_facility', 'parking_division']);

it('carries a name, a point and the two access attributes in each row', function (string $blueprint): void {
    expect(array_keys(pedestrianExitRowEntries($blueprint)))->toBe(['label', 'map', 'step_free', 'automatic_door']);
})->with(['parking_facility', 'parking_division']);

it('stores step-free and automatic-door as yes, no or unknown, defaulting to unknown', function (string $blueprint, string $handle): void {
    $field = pedestrianExitRowEntries($blueprint)[$handle]['field'] ?? [];

    // Expect "unknown" to be its own stored value and the starting value
    expect(pedestrianExitOptionKeys($blueprint, $handle))->toBe(['yes', 'no', 'unknown'])
        ->and(is_array($field) ? ($field['default'] ?? null) : null)->toBe('unknown');
})->with(['parking_facility', 'parking_division'])->with(['step_free', 'automatic_door']);

it('reuses the shared map field for an exit point', function (string $blueprint): void {
    expect(pedestrianExitRowEntries($blueprint)['map']['field'] ?? null)->toBe('aether-shared::uamsweb_common_address.map');
})->with(['parking_facility', 'parking_division']);

it('requires a name on each exit and nothing else', function (string $blueprint): void {
    // Expect only the name to carry a rule
    $required = [];
    foreach (pedestrianExitRowEntries($blueprint) as $handle => $entry) {
        $field = $entry['field'];
        $rules = is_array($field) ? ($field['validate'] ?? []) : [];
        if (is_array($rules) && in_array('required', $rules, true)) {
            $required[] = $handle;
        }
    }
    expect($required)->toBe(['label']);

    // Validate an empty name against the blueprint's own rule
    $fields = new Fields([pedestrianExitRowEntries($blueprint)['label']])->addValues(['label' => '']);
    throw_unless($fields instanceof Fields, RuntimeException::class, 'No field set.');

    try {
        $fields->validate();
        $messages = [];
    } catch (ValidationException $validationException) {
        $messages = array_keys($validationException->errors());
    }

    expect($messages)->toBe(['label']);
})->with(['parking_facility', 'parking_division']);

it('says the map field is where vehicles enter', function (string $blueprint): void {
    $config = exitBlueprintEntry(parkingBlueprintYaml($blueprint), 'map')['config'] ?? [];
    $instructions = is_array($config) ? ($config['instructions'] ?? null) : null;

    expect($instructions)->toBeString()->toContain('vehicles enter');
})->with(['parking_facility', 'parking_division']);

it('keeps the map field required and the existing parking handles', function (string $blueprint, array $handles): void {
    $yaml = parkingBlueprintYaml($blueprint);

    $map = exitBlueprintEntry($yaml, 'map')['config'] ?? [];
    expect(is_array($map) ? ($map['validate'] ?? null) : null)->toBe(['required']);

    foreach ($handles as $handle) {
        throw_unless(is_string($handle), RuntimeException::class, 'A handle must be a string.');
        expect(exitBlueprintEntry($yaml, $handle))->not->toBeNull("Missing {$handle}");
    }
})->with([
    'parking_facility' => ['parking_facility', ['title', 'address', 'regions', 'map', 'parking_instructions', 'directions_from_parking', 'photo', 'slug', 'areas_served_for_parking']],
    'parking_division' => ['parking_division', ['title', 'map', 'parking_instructions', 'directions_from_parking', 'slug']],
]);

it("runs through Statamic's grid fieldtype: rows process, and an empty grid is not required", function (string $blueprint): void {
    // Stand in for the shared map field, which only a host provides, and keep every other row field as written
    $rows = [];
    foreach (pedestrianExitRowEntries($blueprint) as $handle => $entry) {
        $rows[] = $handle === 'map' ? ['handle' => 'map', 'field' => ['type' => 'text']] : $entry;
    }
    $field = new Field('pedestrian_exits', ['type' => 'grid', 'fields' => $rows]);
    $fieldtype = $field->fieldtype();
    throw_unless($fieldtype instanceof Fieldtype, RuntimeException::class, 'No grid fieldtype.');

    // Process one row as the Control Panel would submit it
    $processed = $fieldtype->process([[
        'id' => 'row-1',
        'label' => 'Stairwell A',
        'map' => 'point',
        'step_free' => 'unknown',
        'automatic_door' => 'yes',
    ]]);

    // Expect the row to keep its stored keys, and no rows to be a valid, empty value
    $first = is_array($processed) && is_array($processed[0] ?? null) ? $processed[0] : [];
    $rules = $field->rules();
    $exitRules = is_array($rules) ? ($rules['pedestrian_exits'] ?? []) : [];
    expect($processed)->toBeArray()->toHaveCount(1)
        ->and($first['label'] ?? null)->toBe('Stairwell A')
        ->and($first['step_free'] ?? null)->toBe('unknown')
        ->and($first['automatic_door'] ?? null)->toBe('yes')
        ->and($fieldtype->process([]))->toBe([])
        ->and($exitRules)->not->toContain('required');
})->with(['parking_facility', 'parking_division']);
