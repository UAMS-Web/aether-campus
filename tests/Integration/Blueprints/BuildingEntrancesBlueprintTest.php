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
| The building blueprint's entrances grid (#137)
|--------------------------------------------------------------------------
|
| @command vendor/bin/pest tests/Integration/Blueprints/BuildingEntrancesBlueprintTest.php
*/

/**
 * Find a field entry by handle anywhere in a parsed blueprint.
 *
 * @param  array<array-key, mixed>  $node  A parsed YAML node, walked recursively.
 * @return ?array<array-key, mixed> The entry, or null when absent.
 */
function entranceBlueprintEntry(array $node, string $handle): ?array
{
    // Return the node when it is the entry being looked for
    if (($node['handle'] ?? null) === $handle && array_key_exists('field', $node)) {
        return $node;
    }

    // Walk the nested nodes
    foreach ($node as $child) {
        if (is_array($child) && ($found = entranceBlueprintEntry($child, $handle)) !== null) {
            return $found;
        }
    }

    return null;
}

/**
 * The parsed `building` blueprint.
 *
 * @return array<array-key, mixed>
 */
function buildingBlueprintYaml(): array
{
    /** @var array<array-key, mixed> $parsed */
    $parsed = Yaml::parseFile(ServiceProvider::collectionBlueprintPath('points_of_interest').'/building.yaml');

    return $parsed;
}

/**
 * The configuration of the `entrances` grid, as written in the blueprint.
 *
 * @return array<string, mixed>
 */
function entrancesGridConfig(): array
{
    /** @var array<string, mixed> $field */
    $field = entranceBlueprintEntry(buildingBlueprintYaml(), 'entrances')['field'] ?? [];

    return $field;
}

/**
 * The grid's row field entries, keyed by handle.
 *
 * @return array<string, array<string, mixed>>
 */
function entranceRowEntries(): array
{
    /** @var list<array<string, mixed>> $rows */
    $rows = entrancesGridConfig()['fields'] ?? [];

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
function entranceRowOptionKeys(string $handle): array
{
    $options = entranceRowConfig($handle)['options'] ?? [];

    return is_array($options) ? array_column($options, 'key') : [];
}

/**
 * The `field` configuration of one row field.
 *
 * @return array<string, mixed>
 */
function entranceRowConfig(string $handle): array
{
    /** @var array<string, mixed> $config */
    $config = entranceRowEntries()[$handle]['field'] ?? [];

    return $config;
}

it('offers an optional entrances grid on the building blueprint', function (): void {
    $config = entrancesGridConfig();

    // Expect a reorderable grid that is not required, so buildings with none still validate
    expect($config['type'] ?? null)->toBe('grid')
        ->and($config['reorderable'] ?? null)->toBeTrue()
        ->and($config)->not->toHaveKey('validate')
        ->and($config)->not->toHaveKey('required');
});

it('carries every attribute the ticket names in each row', function (): void {
    expect(array_keys(entranceRowEntries()))->toBe(['label', 'is_main', 'map', 'step_free', 'automatic_door', 'opens_by', 'hours_note', 'arrival_description']);
});

it('stores step-free and automatic-door as yes, no or unknown, defaulting to unknown', function (string $handle): void {
    $config = entranceRowConfig($handle);

    // Expect "unknown" to be its own stored value and the starting value
    expect(entranceRowOptionKeys($handle))->toBe(['yes', 'no', 'unknown'])
        ->and($config['default'] ?? null)->toBe('unknown');
})->with(['step_free', 'automatic_door']);

it('lets the door open by pushing, a button or staff', function (): void {
    expect(entranceRowOptionKeys('opens_by'))->toBe(['push', 'button', 'staff']);
});

it('reuses the shared map field for an entrance point', function (): void {
    expect(entranceRowEntries()['map']['field'] ?? null)->toBe('aether-shared::uamsweb_common_address.map');
});

it('requires a name on each entrance and nothing else', function (): void {
    // Expect only the name to carry a rule
    $required = [];
    foreach (entranceRowEntries() as $handle => $entry) {
        $field = $entry['field'];
        $rules = is_array($field) ? ($field['validate'] ?? []) : [];
        if (is_array($rules) && in_array('required', $rules, true)) {
            $required[] = $handle;
        }
    }
    expect($required)->toBe(['label']);

    // Validate an empty name against the blueprint's own rule
    $fields = new Fields([entranceRowEntries()['label']])->addValues(['label' => '']);
    throw_unless($fields instanceof Fields, RuntimeException::class, 'No field set.');

    try {
        $fields->validate();
        $messages = [];
    } catch (ValidationException $validationException) {
        $messages = array_keys($validationException->errors());
    }

    expect($messages)->toBe(['label']);
});

it('keeps every handle the building blueprint had before the entrances were added', function (): void {
    $yaml = buildingBlueprintYaml();

    foreach ([
        'title', 'schema_object', 'name', 'alternate_name', 'subtype_building', 'additional_type', 'same_as',
        'google_business_profile_cid_query', 'google_business_profile_cid', 'brand_organization_query', 'brand_organization',
        'address', 'regions', 'map', 'parking_query', 'parking_facility', 'photo', 'globallocationnumber', 'slug', 'contained_locations',
    ] as $handle) {
        expect(entranceBlueprintEntry($yaml, $handle))->not->toBeNull("Missing {$handle}");
    }
});

it("runs through Statamic's grid fieldtype: rows process, and an empty grid is not required", function (): void {
    // Stand in for the shared map field, which only a host provides, and keep every other row field as written
    $rows = [];
    foreach (entranceRowEntries() as $handle => $entry) {
        $rows[] = $handle === 'map' ? ['handle' => 'map', 'field' => ['type' => 'text']] : $entry;
    }
    $config = ['type' => 'grid', 'fields' => $rows];
    $field = new Field('entrances', $config);
    $fieldtype = $field->fieldtype();
    throw_unless($fieldtype instanceof Fieldtype, RuntimeException::class, 'No grid fieldtype.');

    // Process one row as the Control Panel would submit it
    $processed = $fieldtype->process([[
        'id' => 'row-1',
        'label' => 'North entrance',
        'is_main' => true,
        'map' => 'point',
        'step_free' => 'unknown',
        'automatic_door' => 'yes',
        'opens_by' => 'button',
        'hours_note' => '',
        'arrival_description' => '',
    ]]);

    // Expect the row to keep its stored keys, and no rows to be a valid, empty value
    $first = is_array($processed) && is_array($processed[0] ?? null) ? $processed[0] : [];
    $rules = $field->rules();
    $entranceRules = is_array($rules) ? ($rules['entrances'] ?? []) : [];
    expect($processed)->toBeArray()->toHaveCount(1)
        ->and($first['label'] ?? null)->toBe('North entrance')
        ->and($first['step_free'] ?? null)->toBe('unknown')
        ->and($first['opens_by'] ?? null)->toBe('button')
        ->and($fieldtype->process([]))->toBe([])
        ->and($entranceRules)->not->toContain('required');
});
