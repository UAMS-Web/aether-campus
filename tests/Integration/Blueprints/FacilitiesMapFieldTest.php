<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Statamic\Fields\Fields;
use Symfony\Component\Yaml\Yaml;
use UAMSWeb\Aether\Campus\ServiceProvider;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\Gps;

/*
|--------------------------------------------------------------------------
| Facility map fields accept structured coordinates (#123)
|--------------------------------------------------------------------------
|
| The `gps` fieldtype submits a `lat`/`lng`/`zoom` array, so a blueprint must not
| add a rule written for a text value. Each test validates and processes the map
| field exactly as its blueprint configures it.
|
| @command php vendor/bin/pest tests/Integration/Blueprints/FacilitiesMapFieldTest.php
*/

/**
 * Find a field entry by handle anywhere in a parsed blueprint.
 *
 * @param  array<array-key, mixed>  $node  A parsed YAML node, walked recursively.
 * @return ?array{handle: string, field: string, config: array<string, mixed>} The entry, or null when absent.
 */
function facilityFieldEntry(array $node, string $handle): ?array
{
    // Return the node when it is the entry being looked for
    if (($node['handle'] ?? null) === $handle && array_key_exists('field', $node)) {
        /** @var array{handle: string, field: string, config: array<string, mixed>} $node */
        return $node;
    }

    // Walk the nested nodes
    foreach ($node as $child) {
        if (is_array($child) && ($found = facilityFieldEntry($child, $handle)) !== null) {
            return $found;
        }
    }

    return null;
}

/**
 * The `map` field of a facility blueprint, holding a submitted value.
 */
function facilityMapFields(string $blueprint, mixed $value): Fields
{
    // Parse the blueprint YAML and take its map entry
    /** @var array<array-key, mixed> $parsed */
    $parsed = Yaml::parseFile(ServiceProvider::collectionBlueprintPath('points_of_interest')."/{$blueprint}.yaml");
    $entry = facilityFieldEntry($parsed, 'map');

    // Fail loudly rather than validate an empty field set
    throw_if($entry === null, RuntimeException::class, "No map field in {$blueprint}.");

    // `addValues()` returns a new, untyped instance, so it is checked before it is returned
    $fields = new Fields([$entry])->addValues(['map' => $value]);
    throw_unless($fields instanceof Fields, RuntimeException::class, "No field set for {$blueprint}.");

    return $fields;
}

beforeEach(function (): void {
    // Register the fieldtype the shared `map` field names
    Gps::register();
});

dataset('facility blueprints', ['building', 'building_complex', 'building_division', 'parking_division', 'parking_facility']);

it('saves structured coordinates and keeps them', function (string $blueprint): void {
    // Submit the value the map picker sends
    $fields = facilityMapFields($blueprint, ['lat' => 34.7492719, 'lng' => -92.3198281, 'zoom' => 16]);
    $fields->validate();

    // Expect the coordinates to be stored unchanged
    $processed = $fields->process();
    throw_unless($processed instanceof Fields, RuntimeException::class, 'The fields did not process.');
    $values = $processed->values();
    throw_unless($values instanceof Collection, RuntimeException::class, 'The fields have no values.');
    expect($values->all())->toBe(['map' => ['lat' => 34.7492719, 'lng' => -92.3198281, 'zoom' => 16]]);
})->with('facility blueprints');

it('rejects a missing or invalid value', function (string $blueprint, mixed $value): void {
    // Expect the save to be refused
    expect(fn () => facilityMapFields($blueprint, $value)->validate())
        ->toThrow(ValidationException::class);
})->with('facility blueprints')->with([
    'missing' => [null],
    'latitude out of range' => [['lat' => 91, 'lng' => -92.3198281]],
    'longitude out of range' => [['lat' => 34.7492719, 'lng' => -181]],
    'half a coordinate' => [['lat' => 34.7492719, 'lng' => null]],
    'not a number' => [['lat' => 'north', 'lng' => -92.3198281]],
]);

it('loads and saves an existing "lat, lng" string without losing the coordinates', function (string $blueprint): void {
    // Load the stored text value the way the Control Panel does
    $loaded = facilityMapFields($blueprint, '34.7492719, -92.3198281')->preProcess();
    throw_unless($loaded instanceof Fields, RuntimeException::class, 'The fields did not load.');
    $submitted = $loaded->values();
    throw_unless($submitted instanceof Collection, RuntimeException::class, 'The fields have no loaded values.');

    // Save what was loaded, without touching the map
    $fields = facilityMapFields($blueprint, $submitted->all()['map'] ?? null);
    $fields->validate();

    $processed = $fields->process();
    throw_unless($processed instanceof Fields, RuntimeException::class, 'The fields did not process.');
    $values = $processed->values();
    throw_unless($values instanceof Collection, RuntimeException::class, 'The fields have no values.');

    // Expect the same coordinates, now structured
    expect($values->all())->toBe(['map' => ['lat' => 34.7492719, 'lng' => -92.3198281]]);
})->with('facility blueprints');
