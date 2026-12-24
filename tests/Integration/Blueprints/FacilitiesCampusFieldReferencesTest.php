<?php

declare(strict_types=1);

use Statamic\Facades\Field;
use Symfony\Component\Yaml\Yaml;
use UAMSWeb\Aether\Campus\ServiceProvider;

/*
|--------------------------------------------------------------------------
| Fields this add-on serves itself (#74)
|--------------------------------------------------------------------------
|
| `uamsweb_common_identifiers.globallocationnumber` is reached only from the facilities
| blueprints, so this add-on serves it from its own fieldset folder, which Statamic
| exposes as `aether-campus::<fieldset>`. A bare reference would resolve from the host's
| folder instead, and the host is deleting its copy (UAMS-Web/uams-statamic#1878).
|
| @command php vendor/bin/pest tests/Integration/Blueprints/FacilitiesCampusFieldReferencesTest.php
*/

/**
 * Collect every field reference in a parsed blueprint that points at the global location number.
 *
 * @param  array<array-key, mixed>  $node  A parsed YAML node, walked recursively.
 * @return list<string> The `field` value of each matching entry.
 */
function globalLocationNumberReferences(array $node): array
{
    $found = [];

    // Collect a field entry whose reference ends in the global location number field
    if (isset($node['field']) && is_string($node['field']) && str_ends_with($node['field'], 'uamsweb_common_identifiers.globallocationnumber')) {
        $found[] = $node['field'];
    }

    // Walk the nested nodes
    foreach ($node as $child) {
        if (is_array($child)) {
            $found = [...$found, ...globalLocationNumberReferences($child)];
        }
    }

    return $found;
}

it('serves the global location number under the add-on namespace', function (): void {
    // Resolve the field the way a blueprint reference does
    $field = Field::find('aether-campus::uamsweb_common_identifiers.globallocationnumber');

    // Expect the identifier field with its preset, under the unchanged handle
    expect($field?->handle())->toBe('globallocationnumber')
        ->and($field?->type())->toBe('identifier')
        ->and($field?->get('preset'))->toBe('global_location_number');
});

it('references the global location number through the add-on namespace', function (string $handle): void {
    // Parse the blueprint YAML
    /** @var array<array-key, mixed> $parsed */
    $parsed = Yaml::parseFile(ServiceProvider::collectionBlueprintPath('points_of_interest')."/{$handle}.yaml");

    // Expect exactly one reference, and that it names this add-on
    expect(globalLocationNumberReferences($parsed))->toBe(['aether-campus::uamsweb_common_identifiers.globallocationnumber']);
})->with(['building', 'building_complex', 'parking_facility']);
