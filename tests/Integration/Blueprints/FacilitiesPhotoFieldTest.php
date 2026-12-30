<?php

declare(strict_types=1);

use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Symfony\Component\Yaml\Yaml;
use UAMSWeb\Aether\Campus\ServiceProvider;

/*
|--------------------------------------------------------------------------
| The facility exterior photo (#192)
|--------------------------------------------------------------------------
|
| Building, Building Complex and Building Division each hold one optional photo,
| served from this add-on's fieldset folder so the three stay the same.
|
| @command php vendor/bin/pest tests/Integration/Blueprints/FacilitiesPhotoFieldTest.php
*/

/**
 * The `photo` entry of a parsed blueprint, found anywhere in it.
 *
 * @param  array<array-key, mixed>  $node  A parsed YAML node, walked recursively.
 * @return list<array<array-key, mixed>> Every entry with the `photo` handle.
 */
function facilityPhotoEntries(array $node): array
{
    // Collect the node when it is a photo field entry
    if (($node['handle'] ?? null) === 'photo' && array_key_exists('field', $node)) {
        return [$node];
    }

    // Walk the nested nodes
    $found = [];
    foreach ($node as $child) {
        if (is_array($child)) {
            $found = [...$found, ...facilityPhotoEntries($child)];
        }
    }

    return $found;
}

it('gives the facility the same optional single-image photo field', function (string $handle): void {
    // Parse the blueprint and resolve its photo entry the way Statamic does
    /** @var array<array-key, mixed> $parsed */
    $parsed = Yaml::parseFile(ServiceProvider::collectionBlueprintPath('points_of_interest')."/{$handle}.yaml");
    $entries = facilityPhotoEntries($parsed);
    expect($entries)->toHaveCount(1);
    $field = new Fields($entries)->all()->get('photo');
    throw_unless($field instanceof Field, RuntimeException::class, "No photo field in {$handle}.");

    // Expect one image from the `images` container, with the size rule and no requirement
    expect($field->type())->toBe('assets')
        ->and($field->get('container'))->toBe('images')
        ->and($field->get('max_files'))->toBe(1)
        ->and($field->get('validate'))->toBe(['dimensions:min_width=1200,min_height=675,ratio=16/9'])
        ->and($field->get('display'))->toBe('Photo of the Facility Exterior')
        ->and($field->get('instructions'))->toContain('minimum dimension of 1200x675')
        ->and($field->get('localizable'))->toBeFalse()
        ->and($field->isRequired())->toBeFalse();
})->with(['building', 'building_complex', 'building_division']);
