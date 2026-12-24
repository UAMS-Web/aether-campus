<?php

declare(strict_types=1);

use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\Campus\CampusCollection;
use UAMSWeb\Aether\Campus\ServiceProvider;

/**
 * The collection handle and the one-release fallback for the old `facilities` handle.
 *
 * @command  vendor/bin/pest tests/Integration/CampusCollectionTest.php
 */
it('serves the new handle alone when the fallback is off', function (): void {
    // Turn the fallback off
    config()->set('aether-campus.legacy_handle_fallback', false);

    // Expect only the collection's own handle
    expect(CampusCollection::handles())->toBe(['points_of_interest']);
});

it('serves the old handle beside the new one when the fallback is on', function (): void {
    // Turn the fallback on
    config()->set('aether-campus.legacy_handle_fallback', true);

    // Expect the new handle first, then the old one
    expect(CampusCollection::handles())->toBe(['points_of_interest', 'facilities']);
});

it('ships with the fallback on', function (): void {
    // Read the add-on's own config file, not the test application's
    $defaults = require __DIR__.'/../../config/aether-campus.php';
    throw_unless(is_array($defaults), RuntimeException::class, 'The config file did not return an array.');

    // Expect the fallback on, as a boolean
    expect($defaults['legacy_handle_fallback'] ?? null)->toBeTrue();
});

it('registers the computed values and the blueprints under the old handle while the fallback is on', function (): void {
    // Turn the fallback on and boot the add-on again
    config()->set('aether-campus.legacy_handle_fallback', true);
    new ServiceProvider(app())->bootAddon();

    // Expect the same computed handles on both collections, and the blueprints under both namespaces
    expect(Collection::getComputedCallbacks('facilities')->keys()->sort()->values()->all())
        ->toBe(Collection::getComputedCallbacks('points_of_interest')->keys()->sort()->values()->all())
        ->and(Blueprint::find('collections.facilities::building')?->handle())->toBe('building')
        ->and(Blueprint::find('collections.points_of_interest::building')?->handle())->toBe('building');
});

it('names no collection in a blueprint the host may not have', function (): void {
    // Read the blueprints' `entries` collection lists
    $lists = [];
    foreach (glob(ServiceProvider::collectionBlueprintPath('points_of_interest').'/*.yaml') ?: [] as $file) {
        preg_match_all('/^\s+collections:\n((?:\s+- .+\n)+)/m', (string) file_get_contents($file), $matches);
        foreach ($matches[1] as $block) {
            $lists = [...$lists, ...array_map(trim(...), explode("\n", trim($block)))];
        }
    }

    // Expect the new handle in every list and the old one in none
    expect($lists)->not->toBeEmpty()
        ->and($lists)->toContain('- points_of_interest')
        ->and($lists)->not->toContain('- facilities');
});

it('leaves no source or blueprint naming the old handle outside the fallback', function (): void {
    // Walk the add-on's source, blueprints and config
    $root = dirname(__DIR__, 2);
    $files = [];
    foreach (['src', 'resources/collection-blueprints', 'config'] as $directory) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$directory}", FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            throw_unless($file instanceof SplFileInfo, RuntimeException::class, 'Unexpected directory entry.');
            $files[] = $file->getPathname();
        }
    }

    // Collect the files that name the old handle as a quoted string or a list item
    $offenders = [];
    foreach ($files as $path) {
        if (preg_match('/([\'"]facilities[\'"]|-\s+facilities\s*$)/m', (string) file_get_contents($path)) === 1) {
            $offenders[] = str_replace('\\', '/', substr($path, strlen($root) + 1));
        }
    }

    // Expect only the file that defines the fallback
    expect($files)->not->toBeEmpty()
        ->and($offenders)->toBe(['src/CampusCollection.php']);
});
