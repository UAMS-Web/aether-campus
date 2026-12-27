<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use Statamic\Entries\EntryCollection;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\Campus\Computeds\Reverse\FacilitiesReverseReferenceComputedValues;
use UAMSWeb\Aether\Campus\Computeds\Reverse\ReverseEntryReferenceResolver;

uses(MockeryPHPUnitIntegration::class);

covers(FacilitiesReverseReferenceComputedValues::class);

/*
|--------------------------------------------------------------------------
| FacilitiesReverseReferenceComputedValues (#1372)
|--------------------------------------------------------------------------
|
| The `points_of_interest` reverse-reference computeds are thin wiring over the shared
| ReverseEntryReferenceResolver (whose real-Stache behavior — scalar/array/multi
| storage matching — is proved in ReverseEntryReferenceResolverTest). These mock
| the resolver to pin the exact (collections, field, id) each reverse resolves,
| which is what encodes the direct-only parking semantics (the raw
| `parking_facility` field, not an inheritance walk) and the containment reverse.
|
| @covers AMSWEB\AETHER\CAMPUS\Services\ComputedFields\Reverse\FacilitiesReverseReferenceComputedValues
|
| @command php artisan test --compact tests/Feature/Services/ComputedFields/Reverse/FacilitiesReverseReferenceComputedValuesTest.php
*/

function facReverseEntry(?string $id): Entry
{
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('id')->andReturn($id);

    return $entry;
}

// Serve the collection under its own handle only, so each test reads one registration
beforeEach(fn () => config()->set('aether-campus.legacy_handle_fallback', false));

it('resolves areas served for parking from the direct parking_facility field across locations and facilities', function (): void {
    $expected = EntryCollection::make();
    $entry = facReverseEntry('fac-1');

    $resolver = Mockery::mock(ReverseEntryReferenceResolver::class);
    $resolver->shouldReceive('resolve')
        ->once()
        ->with(['clinical_locations', 'points_of_interest'], 'parking_facility', 'fac-1')
        ->andReturn($expected);

    expect(new FacilitiesReverseReferenceComputedValues($resolver)->resolveAreasServedForParking($entry))
        ->toBe($expected);
});

it('resolves contained locations from the clinical_locations containment field', function (): void {
    $expected = EntryCollection::make();
    $entry = facReverseEntry('fac-2');

    $resolver = Mockery::mock(ReverseEntryReferenceResolver::class);
    $resolver->shouldReceive('resolve')
        ->once()
        ->with('clinical_locations', 'facility', 'fac-2')
        ->andReturn($expected);

    expect(new FacilitiesReverseReferenceComputedValues($resolver)->resolveContainedLocations($entry))
        ->toBe($expected);
});

it('passes the entry id straight through, including a null id for an unsaved facility', function (): void {
    // The resolver owns the id-less short-circuit; the service must forward whatever
    // id() returns without pre-filtering, so an unsaved facility still delegates.
    $parking = EntryCollection::make();
    $contained = EntryCollection::make();
    $entry = facReverseEntry(null);

    $resolver = Mockery::mock(ReverseEntryReferenceResolver::class);
    $resolver->shouldReceive('resolve')->once()->with(['clinical_locations', 'points_of_interest'], 'parking_facility', null)->andReturn($parking);
    $resolver->shouldReceive('resolve')->once()->with('clinical_locations', 'facility', null)->andReturn($contained);

    $service = new FacilitiesReverseReferenceComputedValues($resolver);

    expect($service->resolveAreasServedForParking($entry))->toBe($parking)
        ->and($service->resolveContainedLocations($entry))->toBe($contained);
});

/**
 * A mocked clinical location with the title and id the coterminous pick orders by.
 */
function facCoterminousLocation(?string $id, mixed $title): Entry
{
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('id')->andReturn($id);
    $entry->shouldReceive('get')->with('title')->andReturn($title);

    return $entry;
}

it('resolves the coterminous location from the coterminous_facility field of the clinical locations', function (): void {
    $location = facCoterminousLocation('loc-1', 'Main Clinic');

    $resolver = Mockery::mock(ReverseEntryReferenceResolver::class);
    $resolver->shouldReceive('resolve')
        ->once()
        ->with('clinical_locations', 'coterminous_facility', 'b-1')
        ->andReturn(EntryCollection::make([$location]));

    expect(new FacilitiesReverseReferenceComputedValues($resolver)->resolveCoterminousLocation(facReverseEntry('b-1')))
        ->toBe($location);
});

it('resolves no coterminous location when none names the building', function (): void {
    $resolver = Mockery::mock(ReverseEntryReferenceResolver::class);
    $resolver->shouldReceive('resolve')->once()->andReturn(EntryCollection::make());

    expect(new FacilitiesReverseReferenceComputedValues($resolver)->resolveCoterminousLocation(facReverseEntry('b-1')))
        ->toBeNull();
});

it('passes a null id through to the resolver for an unsaved building', function (): void {
    $resolver = Mockery::mock(ReverseEntryReferenceResolver::class);
    $resolver->shouldReceive('resolve')->once()->with('clinical_locations', 'coterminous_facility', null)->andReturn(EntryCollection::make());

    expect(new FacilitiesReverseReferenceComputedValues($resolver)->resolveCoterminousLocation(facReverseEntry(null)))
        ->toBeNull();
});

it('picks the same coterminous location whichever order two locations come back in', function (): void {
    $alpha = facCoterminousLocation('loc-b', 'Alpha Clinic');
    $zulu = facCoterminousLocation('loc-a', 'Zulu Clinic');

    $picked = [];

    foreach ([[$alpha, $zulu], [$zulu, $alpha]] as $order) {
        $resolver = Mockery::mock(ReverseEntryReferenceResolver::class);
        $resolver->shouldReceive('resolve')->once()->andReturn(EntryCollection::make($order));
        $picked[] = new FacilitiesReverseReferenceComputedValues($resolver)->resolveCoterminousLocation(facReverseEntry('b-1'));
    }

    // The title decides, not the id: the first title sorts ahead although its id sorts behind
    expect($picked[0])->toBe($alpha)
        ->and($picked[1])->toBe($alpha);
});

it('orders the coterminous pick by title ignoring case, then by id', function (): void {
    $lower = facCoterminousLocation('loc-2', 'clinic annex');
    $upper = facCoterminousLocation('loc-3', 'Clinic Zeta');
    $sameTitleHigherId = facCoterminousLocation('loc-9', 'Clinic Annex');

    $resolver = Mockery::mock(ReverseEntryReferenceResolver::class);
    $resolver->shouldReceive('resolve')->once()->andReturn(EntryCollection::make([$upper, $sameTitleHigherId, $lower]));

    // `clinic annex` and `Clinic Annex` tie once case is ignored, so the lower id wins
    expect(new FacilitiesReverseReferenceComputedValues($resolver)->resolveCoterminousLocation(facReverseEntry('b-1')))
        ->toBe($lower);
});

it('keeps the contained locations and the coterminous location on their own fields', function (): void {
    $location = facCoterminousLocation('loc-1', 'Main Clinic');
    $contained = EntryCollection::make();

    $resolver = Mockery::mock(ReverseEntryReferenceResolver::class);
    $resolver->shouldReceive('resolve')->once()->with('clinical_locations', 'facility', 'b-1')->andReturn($contained);
    $resolver->shouldReceive('resolve')->once()->with('clinical_locations', 'coterminous_facility', 'b-1')->andReturn(EntryCollection::make([$location]));

    $service = new FacilitiesReverseReferenceComputedValues($resolver);
    $entry = facReverseEntry('b-1');

    // A location naming the building only as coterminous is not in the contained set
    expect($service->resolveContainedLocations($entry))->toBe($contained)
        ->and($service->resolveCoterminousLocation($entry))->toBe($location);
});

it('resolves no coterminous location and raises no error on a site without the clinical_locations collection', function (): void {
    // The real resolver, over the minimal Stache this suite boots, which has no clinical collection
    $values = new FacilitiesReverseReferenceComputedValues(new ReverseEntryReferenceResolver);

    expect(Collection::findByHandle('clinical_locations'))->toBeNull()
        ->and($values->resolveCoterminousLocation(facReverseEntry('b-1')))->toBeNull()
        ->and($values->resolveContainedLocations(facReverseEntry('b-1'))->all())->toBe([]);
});

it('orders a location with no title ahead of a titled one, and one with no id behind an identified one, so the pick stays fixed', function (): void {
    $untitled = facCoterminousLocation('loc-5', null);
    $titled = facCoterminousLocation('loc-1', 'Alpha Clinic');
    $noId = facCoterminousLocation(null, 'Beta Clinic');
    $withId = facCoterminousLocation('loc-2', 'Beta Clinic');

    $pick = function (array $order): ?Entry {
        $resolver = Mockery::mock(ReverseEntryReferenceResolver::class);
        $resolver->shouldReceive('resolve')->once()->andReturn(EntryCollection::make($order));

        return new FacilitiesReverseReferenceComputedValues($resolver)->resolveCoterminousLocation(facReverseEntry('b-1'));
    };

    // A missing title reads as empty text, which sorts first; a missing id reads as empty text too
    expect($pick([$titled, $untitled]))->toBe($untitled)
        ->and($pick([$untitled, $titled]))->toBe($untitled)
        ->and($pick([$withId, $noId]))->toBe($noId)
        ->and($pick([$noId, $withId]))->toBe($noId);
});
