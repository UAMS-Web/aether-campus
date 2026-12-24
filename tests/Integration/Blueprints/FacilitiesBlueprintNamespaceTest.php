<?php

declare(strict_types=1);

use Statamic\Facades\Blueprint;
use Symfony\Component\Yaml\Yaml;
use UAMSWeb\Aether\Campus\ServiceProvider;

/*
|--------------------------------------------------------------------------
| The `collections.points_of_interest` blueprint namespace (#8)
|--------------------------------------------------------------------------
|
| The provider serves its five blueprints to a host's `points_of_interest` collection
| by registering a blueprint namespace. The other blueprint tests read the YAML
| files directly, so only these resolve the blueprints through Statamic and fail
| when the registration is renamed or dropped.
|
| @command php vendor/bin/pest tests/Integration/Blueprints/FacilitiesBlueprintNamespaceTest.php
*/

it('resolves each points_of_interest blueprint through the collections.points_of_interest namespace', function (string $handle): void {
    // Resolve the blueprint the way a host's collection would
    $blueprint = Blueprint::find("collections.points_of_interest::{$handle}");

    // Expect a blueprint carrying the requested handle
    expect($blueprint)->not->toBeNull()
        ->and($blueprint?->handle())->toBe($handle);
})->with(['building', 'building_complex', 'building_division', 'parking_division', 'parking_facility', 'point_of_interest']);

/**
 * Collect every field handle declared in a blueprint's tabs, sections and fields.
 *
 * Read from the contents rather than `fields()`: the blueprints reference fieldset
 * fields a host supplies, which the minimal test application does not have.
 *
 * @param  array<array-key, mixed>  $contents  A blueprint's contents, parsed YAML or `Blueprint::contents()`.
 * @return list<string> The declared field handles.
 */
function facNamespaceHandles(array $contents): array
{
    $handles = [];

    /** @var array<array-key, array{sections?: array<array-key, array{fields?: array<array-key, array{handle?: string}>}>}> $tabs */
    $tabs = $contents['tabs'] ?? [];
    foreach ($tabs as $tab) {
        foreach ($tab['sections'] ?? [] as $section) {
            foreach ($section['fields'] ?? [] as $field) {
                if (isset($field['handle'])) {
                    $handles[] = $field['handle'];
                }
            }
        }
    }

    return $handles;
}

it('serves the fields the YAML defines on each resolved blueprint', function (string $handle): void {
    // Collect the field handles the YAML declares
    /** @var array<array-key, mixed> $parsed */
    $parsed = Yaml::parseFile(ServiceProvider::collectionBlueprintPath('points_of_interest')."/{$handle}.yaml");
    $declared = facNamespaceHandles($parsed);

    // Collect the field handles the resolved blueprint serves
    $served = facNamespaceHandles(Blueprint::find("collections.points_of_interest::{$handle}")?->contents() ?? []);

    // Expect every declared handle to be served
    expect($declared)->not->toBeEmpty()
        ->and(array_diff($declared, $served))->toBe([]);
})->with(['building', 'building_complex', 'building_division', 'parking_division', 'parking_facility', 'point_of_interest']);
