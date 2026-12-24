<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Statamic\Facades\Field;
use Symfony\Component\Yaml\Yaml;
use UAMSWeb\Aether\Campus\ServiceProvider;

/*
|--------------------------------------------------------------------------
| Shared fields referenced through `aether-shared::` (#46)
|--------------------------------------------------------------------------
|
| The facilities blueprints reference fields a host used to supply from its own
| fieldset files. Statamic resolves an unprefixed fieldset handle only from the host's
| folder, so each reference points at the `aether-shared::`
| namespace, which `uams-web/aether-shared` serves with the handles unchanged.
| These tests resolve each reference through Statamic's field repository with that package installed.
|
| @command php vendor/bin/pest tests/Integration/Blueprints/FacilitiesSharedFieldReferencesTest.php
*/

/**
 * The blueprints that reference shared fields.
 *
 * @return list<string> The facilities blueprint handles.
 */
function sharedReferenceBlueprints(): array
{
    return ['building', 'building_complex', 'building_division', 'parking_division', 'parking_facility'];
}

/**
 * Collect every `aether-shared::<fieldset>.<handle>` reference a blueprint's YAML declares.
 *
 * @param  array<array-key, mixed>  $node  A parsed YAML node, walked recursively.
 * @return list<array{handle: string, reference: string}> Each field handle with the reference it points at.
 */
function sharedReferences(array $node): array
{
    $found = [];

    // Collect a field entry whose `field` is a shared reference
    if (isset($node['handle'], $node['field']) && is_string($node['handle']) && is_string($node['field']) && str_starts_with($node['field'], 'aether-shared::')) {
        $found[] = ['handle' => $node['handle'], 'reference' => $node['field']];
    }

    // Walk the nested nodes
    foreach ($node as $child) {
        if (is_array($child)) {
            $found = [...$found, ...sharedReferences($child)];
        }
    }

    return $found;
}

it('declares shared field references on each blueprint', function (string $handle): void {
    // Parse the blueprint YAML
    /** @var array<array-key, mixed> $parsed */
    $parsed = Yaml::parseFile(ServiceProvider::collectionBlueprintPath('points_of_interest')."/{$handle}.yaml");

    // Expect at least one shared reference
    expect(sharedReferences($parsed))->not->toBeEmpty();
})->with(fn (): array => sharedReferenceBlueprints());

it('resolves every shared reference to a field of the shared fieldset type', function (string $handle): void {
    // Parse the blueprint YAML
    /** @var array<array-key, mixed> $parsed */
    $parsed = Yaml::parseFile(ServiceProvider::collectionBlueprintPath('points_of_interest')."/{$handle}.yaml");

    foreach (sharedReferences($parsed) as $entry) {
        // Split the reference into its fieldset and its field
        [$fieldsetHandle, $fieldHandle] = explode('.', substr($entry['reference'], strlen('aether-shared::')), 2);

        // Read the type the installed shared fieldset declares for the field
        // (`fieldsets` is the directory name Statamic fixes, so it cannot be reworded)
        // cspell:ignore fieldsets
        /** @var array{fields?: list<array{handle?: string, field?: array{type?: string}}>} $shared */
        $shared = Yaml::parseFile(InstalledVersions::getInstallPath('uams-web/aether-shared')."/resources/fieldsets/{$fieldsetHandle}.yaml");
        $expected = null;
        foreach ($shared['fields'] ?? [] as $candidate) {
            if (($candidate['handle'] ?? null) === $fieldHandle) {
                $expected = $candidate['field']['type'] ?? null;
            }
        }
        expect($expected)->toBeString("aether-shared::{$fieldsetHandle}.{$fieldHandle} is not served");

        // Resolve the reference the way a blueprint would, through the shared namespace
        $served = Field::find($entry['reference'])?->type();

        // Expect the resolved field to carry the type the shared fieldset declares
        expect($served)->toBe($expected, "{$handle}.{$entry['handle']}");
    }
})->with(fn (): array => sharedReferenceBlueprints());
