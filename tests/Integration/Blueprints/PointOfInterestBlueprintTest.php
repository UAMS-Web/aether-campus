<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Taxonomy;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Stache\Stache;
use Statamic\Stache\Stores\TaxonomiesStore;
use Symfony\Component\Yaml\Yaml;
use UAMSWeb\Aether\Campus\ServiceProvider;
use UAMSWeb\Aether\Campus\Taxonomies\PointOfInterestCategoryTaxonomy;

uses(MockeryPHPUnitIntegration::class);

/*
|--------------------------------------------------------------------------
| The point of interest blueprint and its category taxonomy (#136)
|--------------------------------------------------------------------------
|
| @command vendor/bin/pest tests/Integration/Blueprints/PointOfInterestBlueprintTest.php
*/

/**
 * The parsed `point_of_interest` blueprint.
 *
 * @return array<array-key, mixed>
 */
function poiBlueprintYaml(): array
{
    /** @var array<array-key, mixed> $parsed */
    $parsed = Yaml::parseFile(ServiceProvider::collectionBlueprintPath('points_of_interest').'/point_of_interest.yaml');

    return $parsed;
}

/**
 * The Stache store that holds taxonomies.
 */
function poiTaxonomyStore(): TaxonomiesStore
{
    /** @var TaxonomiesStore $store */
    $store = app(Stache::class)->store('taxonomies');

    return $store;
}

/**
 * The `field` configuration of a blueprint field entry.
 *
 * @return array<string, mixed>
 */
function poiFieldConfig(string $handle): array
{
    /** @var array<string, mixed> $field */
    $field = poiFieldEntry(poiBlueprintYaml(), $handle)['field'] ?? [];

    return $field;
}

/**
 * Find a field entry by handle anywhere in a parsed blueprint.
 *
 * @param  array<array-key, mixed>  $node  A parsed YAML node, walked recursively.
 * @return ?array<array-key, mixed> The entry, or null when absent.
 */
function poiFieldEntry(array $node, string $handle): ?array
{
    // Return the node when it is the entry being looked for
    if (($node['handle'] ?? null) === $handle && array_key_exists('field', $node)) {
        return $node;
    }

    // Walk the nested nodes
    foreach ($node as $child) {
        if (is_array($child) && ($found = poiFieldEntry($child, $handle)) !== null) {
            return $found;
        }
    }

    return null;
}

it('resolves through the collections.points_of_interest namespace with the documented fields', function (): void {
    // Resolve the blueprint the way a host's collection would
    $blueprint = Blueprint::find('collections.points_of_interest::point_of_interest');

    // Expect a blueprint carrying every field of the ticket's model
    $contents = $blueprint?->contents() ?? [];
    expect($blueprint?->handle())->toBe('point_of_interest');
    foreach (['title', 'short_description', 'search_keywords', 'category', 'building', 'floor_label', 'map', 'accessibility_notes', 'slug', 'resolved_coordinate_source'] as $handle) {
        expect(poiFieldEntry($contents, $handle))->not->toBeNull("Missing {$handle}");
    }
});

it('reuses the shared map field buildings use', function (): void {
    // Expect the same shared field reference as the building blueprint
    expect(poiFieldEntry(poiBlueprintYaml(), 'map')['field'] ?? null)->toBe('aether-shared::uamsweb_common_address.map');
});

it('points the building field at the points_of_interest collection and allows one', function (): void {
    $field = poiFieldConfig('building');

    expect($field['type'] ?? null)->toBe('entries')
        ->and($field['collections'] ?? null)->toBe(['points_of_interest'])
        ->and($field['max_items'] ?? null)->toBe(1)
        ->and($field)->not->toHaveKey('validate');
});

it('stores one category term from the category taxonomy', function (): void {
    $field = poiFieldConfig('category');

    expect($field['type'] ?? null)->toBe('terms')
        ->and($field['taxonomies'] ?? null)->toBe([PointOfInterestCategoryTaxonomy::HANDLE])
        ->and($field['max_items'] ?? null)->toBe(1);
});

it('requires a title and a category and nothing else', function (): void {
    // Validate an empty submission against every field that carries a rule
    $required = [];
    foreach (['title', 'short_description', 'search_keywords', 'category', 'building', 'floor_label', 'map', 'accessibility_notes'] as $handle) {
        $entry = poiFieldEntry(poiBlueprintYaml(), $handle);
        /** @var array{field?: array{validate?: mixed}, config?: array{validate?: mixed}} $entry */
        $rules = $entry['field']['validate'] ?? ($entry['config']['validate'] ?? []);
        if (in_array('required', is_array($rules) ? $rules : [], true)) {
            $required[] = $handle;
        }
    }

    // Expect the two required fields the ticket names
    expect($required)->toBe(['title', 'category']);
});

it('rejects a submission with no title or category', function (): void {
    // Build the two required fields from the blueprint and validate an empty value
    $fields = new Fields([
        poiFieldEntry(poiBlueprintYaml(), 'title') ?? [],
        poiFieldEntry(poiBlueprintYaml(), 'category') ?? [],
    ]);
    $fields = $fields->addValues(['title' => '', 'category' => []]);
    throw_unless($fields instanceof Fields, RuntimeException::class, 'No field set.');

    try {
        $fields->validate();
        $messages = [];
    } catch (ValidationException $validationException) {
        $messages = array_keys($validationException->errors());
    }

    expect($messages)->toBe(['title', 'category']);
});

it('serves the category term blueprint through the taxonomies namespace', function (): void {
    $blueprint = Blueprint::find('taxonomies.'.PointOfInterestCategoryTaxonomy::HANDLE.'::default');
    $handles = [];
    foreach ($blueprint?->fields()->all() ?? [] as $field) {
        /** @var Field $field */
        $handles[] = $field->handle();
    }

    expect($blueprint)->not->toBeNull()
        ->and($handles)->toContain('title', 'description', 'slug');
});

it('creates the category taxonomy when the host has none and keeps an existing one', function (): void {
    // Point the taxonomy store at a directory of its own, so no worker shares it
    $directory = sys_get_temp_dir().'/aether-campus-taxonomies-'.uniqid('', true);
    mkdir($directory);
    poiTaxonomyStore()->directory($directory);

    try {
        // Expect no taxonomy, then one created and saved under the handle
        expect(Taxonomy::handleExists(PointOfInterestCategoryTaxonomy::HANDLE))->toBeFalse();
        new PointOfInterestCategoryTaxonomy()->ensureExists();
        $file = $directory.'/'.PointOfInterestCategoryTaxonomy::HANDLE.'.yaml';
        expect($file)->toBeFile();

        // Edit the file as a host would, then expect a second call to leave that edit alone
        file_put_contents($file, "title: 'Host edited'\n");
        new PointOfInterestCategoryTaxonomy()->ensureExists();
        expect(file_get_contents($file))->toBe("title: 'Host edited'\n");
    } finally {
        File::deleteDirectory($directory);
    }
});

it('writes nothing when the taxonomy directory does not exist', function (): void {
    // Point the store at a directory that is not there
    $directory = sys_get_temp_dir().'/aether-campus-missing-'.uniqid('', true);
    poiTaxonomyStore()->directory($directory);

    new PointOfInterestCategoryTaxonomy()->ensureExists();

    expect($directory)->not->toBeDirectory();
});

it('logs one warning naming the handle and the directory when the taxonomy cannot be created (#178)', function (): void {
    $directory = sys_get_temp_dir().'/aether-campus-missing-'.uniqid('', true);
    poiTaxonomyStore()->directory($directory);
    // The store keeps the directory with a trailing slash, so read back what it holds
    $stored = poiTaxonomyStore()->directory();
    Log::shouldReceive('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => str_contains($message, 'not created')
            && $context === ['taxonomy' => PointOfInterestCategoryTaxonomy::HANDLE, 'directory' => $stored]);

    new PointOfInterestCategoryTaxonomy()->ensureExists();
});

it('logs nothing when the taxonomy is created or already exists (#178)', function (): void {
    $directory = sys_get_temp_dir().'/aether-campus-taxonomies-'.uniqid('', true);
    mkdir($directory);
    poiTaxonomyStore()->directory($directory);
    Log::shouldReceive('warning')->never();

    try {
        // Created on the first call, found on the second
        new PointOfInterestCategoryTaxonomy()->ensureExists();
        new PointOfInterestCategoryTaxonomy()->ensureExists();
    } finally {
        File::deleteDirectory($directory);
    }
});
