<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Facade;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Contracts\Entries\EntryRepository;
use Statamic\Entries\EntryCollection;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Campus\Computeds\Reverse\ReverseEntryReferenceResolver;

uses(MockeryPHPUnitIntegration::class);

/*
|--------------------------------------------------------------------------
| ReverseEntryReferenceResolver (#1372/#1373/#1374 shared reverse engine)
|--------------------------------------------------------------------------
|
| Proves the reverse-query idiom against the REAL Stache with real saved
| entries — not a mock — because the whole risk is storage-shape: the same
| `entries` handle is stored as a scalar string by the CP and as a JSON array
| by the WordPress import, and on the flat-file Stache `whereJsonContains` misses
| the scalar shape while `where()` crashes on the array shape (neither is safe for
| both). The resolver sidesteps that by loading candidates and matching membership
| in PHP, so these assert it matches an id stored as a scalar, a single-element
| array, AND a multi-element array, honors the published filter, spans multiple
| source collections, and memoizes per request. `resolveNested` additionally
| matches an id nested inside a group value (the `creator` group pattern), which a
| shallow `resolve` deliberately does not.
|
| Serial + self-cleaning: writes prefixed entries into two existing FLAT
| collections (reusable_content, tables) — no structured-tree setup, no
| collection create/delete churn — and deletes them by slug prefix afterward.
| Skipped when the content/ submodule (and thus those collections) is absent.
|
| @covers AMSWEB\AETHER\CAMPUS\Services\ComputedFields\Reverse\ReverseEntryReferenceResolver
|
| @command php artisan test --compact tests/Feature/Services/ComputedFields/Reverse/ReverseEntryReferenceResolverTest.php
*/

const REV_PREFIX = 'zz-rev-';

const REV_PROBE_FIELD = 'zz_reverse_probe';

const REV_NESTED_PROBE_FIELD = 'zz_reverse_nested_probe';

const REV_SEGMENTS_PROBE_FIELD = 'zz_reverse_segments_probe';

const REV_COLLECTION_A = 'reusable_content';

const REV_COLLECTION_B = 'tables';

function revTearDown(): void
{
    foreach ([REV_COLLECTION_A, REV_COLLECTION_B] as $handle) {
        if (! Collection::find($handle)) {
            continue;
        }

        /** @var EntryQueryBuilder $query */
        $query = Entry::query();
        $query->where('collection', $handle);

        /** @var Illuminate\Support\Collection<int, Statamic\Entries\Entry> $entries */
        $entries = $query->get();
        $entries
            ->filter(function (Statamic\Entries\Entry $entry): bool {
                /** @var string|null $slug */
                $slug = $entry->slug();

                return str_starts_with((string) $slug, REV_PREFIX);
            })
            ->each(fn (Statamic\Entries\Entry $entry) => $entry->delete());
    }
}

/**
 * Save an entry into a flat collection carrying the probe field set to the given
 * raw value (scalar, array, or null), published unless told otherwise.
 */
function revMakeEntry(string $collection, string $suffix, mixed $probeValue, bool $published = true): Statamic\Entries\Entry
{
    $data = ['title' => 'Rev '.$suffix];

    if ($probeValue !== null) {
        $data[REV_PROBE_FIELD] = $probeValue;
    }

    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection($collection);
    $entry->locale('default');
    $entry->slug(REV_PREFIX.$suffix);
    $entry->published($published);
    $entry->data($data);
    $entry->save();

    return $entry;
}

/**
 * Save an entry into a flat collection carrying the NESTED probe field set to the
 * given (associative / multi-level) value — modelling a `creator`-style group whose
 * per-role sub-fields each hold entry ids.
 */
function revMakeNestedEntry(string $collection, string $suffix, mixed $nestedValue, bool $published = true): Statamic\Entries\Entry
{
    $data = ['title' => 'Rev nested '.$suffix];

    if ($nestedValue !== null) {
        $data[REV_NESTED_PROBE_FIELD] = $nestedValue;
    }

    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection($collection);
    $entry->locale('default');
    $entry->slug(REV_PREFIX.$suffix);
    $entry->published($published);
    $entry->data($data);
    $entry->save();

    return $entry;
}

/**
 * The sorted slugs of a resolved reverse set.
 *
 * @param  iterable<Statamic\Entries\Entry>  $set
 * @return array<int, string>
 */
function revSlugs(iterable $set): array
{
    $slugs = [];
    foreach ($set as $entry) {
        /** @var string $slug */
        $slug = $entry->slug();
        $slugs[] = $slug;
    }

    sort($slugs);

    return $slugs;
}

beforeEach(function (): void {
    // Testbench ships no content, so create the two flat source collections the cases write into
    foreach ([REV_COLLECTION_A, REV_COLLECTION_B] as $handle) {
        if (! Collection::find($handle)) {
            Collection::make($handle)->save();
        }
    }

    Blink::flush();
    revTearDown();
});

afterEach(fn () => revTearDown());

it('matches a reference stored as a scalar, a single-element array, and a multi-element array', function (): void {
    $targetId = 'zz-target-facility-id';

    // Three pointing entries, each storing the SAME target id in a different YAML shape.
    revMakeEntry(REV_COLLECTION_A, 'scalar', $targetId);                      // probe: <id>
    revMakeEntry(REV_COLLECTION_A, 'single-array', [$targetId]);             // probe:\n  - <id>
    revMakeEntry(REV_COLLECTION_A, 'multi-array', ['other-id', $targetId]);  // probe:\n  - other\n  - <id>

    // A non-matching entry (different id) must be excluded.
    revMakeEntry(REV_COLLECTION_A, 'unrelated', ['some-other-id']);

    $resolved = app(ReverseEntryReferenceResolver::class)
        ->resolve(REV_COLLECTION_A, REV_PROBE_FIELD, $targetId);

    expect(revSlugs($resolved))->toBe([
        REV_PREFIX.'multi-array',
        REV_PREFIX.'scalar',
        REV_PREFIX.'single-array',
    ]);
})->group('serial');

it('spans multiple source collections in one reverse', function (): void {
    $targetId = 'zz-shared-target';

    revMakeEntry(REV_COLLECTION_A, 'a', $targetId);
    revMakeEntry(REV_COLLECTION_B, 'b', [$targetId]);

    $resolved = app(ReverseEntryReferenceResolver::class)
        ->resolve([REV_COLLECTION_A, REV_COLLECTION_B], REV_PROBE_FIELD, $targetId);

    expect(revSlugs($resolved))->toBe([REV_PREFIX.'a', REV_PREFIX.'b']);
})->group('serial');

it('restricts to published pointing entries by default and includes drafts when asked', function (): void {
    $targetId = 'zz-pub-target';

    revMakeEntry(REV_COLLECTION_A, 'published', $targetId, published: true);
    revMakeEntry(REV_COLLECTION_A, 'draft', $targetId, published: false);

    $resolver = app(ReverseEntryReferenceResolver::class);

    // Default: published only.
    expect(revSlugs($resolver->resolve(REV_COLLECTION_A, REV_PROBE_FIELD, $targetId)))
        ->toBe([REV_PREFIX.'published']);

    // Same request, no flush: the draft-inclusive reverse must not reuse the published-only set.
    // Explicitly include drafts.
    expect(revSlugs($resolver->resolve(REV_COLLECTION_A, REV_PROBE_FIELD, $targetId, publishedOnly: false)))
        ->toBe([REV_PREFIX.'draft', REV_PREFIX.'published']);
})->group('serial');

it('returns an empty set for a target that nothing references', function (): void {
    revMakeEntry(REV_COLLECTION_A, 'unrelated', ['some-other-id']);

    $resolved = app(ReverseEntryReferenceResolver::class)
        ->resolve(REV_COLLECTION_A, REV_PROBE_FIELD, 'zz-nobody-points-here');

    expect(revSlugs($resolved))->toBe([]);
})->group('serial');

it('skips a source collection that does not exist but still queries the real ones (#1458)', function (): void {
    // A configured source collection can be absent from the current Stache (e.g. a
    // minimal/isolated test root that provisions only some collections). Querying
    // it made `whereStatus('published')` apply per-collection status logic over a
    // handle with no live collection and fatal ("Call to a member function handle()
    // on null"). The resolver must skip the missing handle — a collection that does
    // not exist holds no reverse references — and still query the real ones.
    $targetId = 'zz-mixed-target';
    revMakeEntry(REV_COLLECTION_A, 'real-match', $targetId);

    $resolver = app(ReverseEntryReferenceResolver::class);

    // A missing handle alone: empty set, no fatal.
    expect(revSlugs($resolver->resolve('zz_no_such_collection', REV_PROBE_FIELD, $targetId)))
        ->toBe([]);

    Blink::flush();

    // A missing handle mixed with a real one: the real match still resolves (the
    // missing collection is dropped, not allowed to crash or void the whole query).
    expect(revSlugs($resolver->resolve([REV_COLLECTION_A, 'zz_no_such_collection'], REV_PROBE_FIELD, $targetId)))
        ->toBe([REV_PREFIX.'real-match']);
})->group('serial');

it('returns an empty set (and no query) for a null or empty target id', function (): void {
    // A not-yet-saved target has no id to be referenced by; must short-circuit.
    $resolver = app(ReverseEntryReferenceResolver::class);

    Entry::shouldReceive('query')->never();

    expect($resolver->resolve(REV_COLLECTION_A, REV_PROBE_FIELD, null)->all())->toBe([])
        ->and($resolver->resolve(REV_COLLECTION_A, REV_PROBE_FIELD, '')->all())->toBe([])
        ->and($resolver->resolveNested(REV_COLLECTION_A, REV_NESTED_PROBE_FIELD, '')->all())->toBe([]);

    // Restore the real facade so the suite teardown can query entries.
    app()->forgetInstance(EntryRepository::class);
    Facade::clearResolvedInstance(EntryRepository::class);
})->group('serial');

it('reads the source entries once for every target of the same reverse (#176)', function (): void {
    $first = Mockery::mock(Statamic\Entries\Entry::class);
    $first->shouldReceive('get')->with(REV_PROBE_FIELD)->andReturn(['zz-one', 'zz-two']);
    $second = Mockery::mock(Statamic\Entries\Entry::class);
    $second->shouldReceive('get')->with(REV_PROBE_FIELD)->andReturn('zz-one');

    $builder = Mockery::mock(EntryQueryBuilder::class);
    $builder->shouldReceive('whereIn')->once();
    $builder->shouldReceive('whereStatus')->once();
    $builder->shouldReceive('get')->once()->andReturn(new EntryCollection([$first, $second]));
    Entry::shouldReceive('query')->once()->andReturn($builder);

    $resolver = app(ReverseEntryReferenceResolver::class);

    // Each target gets its own entries, in the order the query returned them
    expect($resolver->resolve(REV_COLLECTION_A, REV_PROBE_FIELD, 'zz-one')->all())->toBe([$first, $second])
        ->and($resolver->resolve(REV_COLLECTION_A, REV_PROBE_FIELD, 'zz-two')->all())->toBe([$first])
        ->and($resolver->resolve(REV_COLLECTION_A, REV_PROBE_FIELD, 'zz-none')->all())->toBe([]);

    // Restore the real facade so the suite teardown can query entries.
    app()->forgetInstance(EntryRepository::class);
    Facade::clearResolvedInstance(EntryRepository::class);
})->group('serial');

it('lists an entry once when a nested value names the same target twice (#176)', function (): void {
    revMakeNestedEntry(REV_COLLECTION_A, 'twice', ['writer' => ['zz-twice'], 'editor' => ['zz-twice']]);

    $resolved = app(ReverseEntryReferenceResolver::class)
        ->resolveNested(REV_COLLECTION_A, REV_NESTED_PROBE_FIELD, 'zz-twice');

    expect(revSlugs($resolved))->toBe([REV_PREFIX.'twice']);
})->group('serial');

it('reads the entries again after one is saved or deleted (#176)', function (): void {
    $resolver = app(ReverseEntryReferenceResolver::class);
    expect(revSlugs($resolver->resolve(REV_COLLECTION_A, REV_PROBE_FIELD, 'zz-late')))->toBe([]);

    // Saved after the index was built, and for a target not asked about yet and one already asked about
    $entry = revMakeEntry(REV_COLLECTION_A, 'late', ['zz-late', 'zz-later']);
    expect(revSlugs($resolver->resolve(REV_COLLECTION_A, REV_PROBE_FIELD, 'zz-later')))->toBe([REV_PREFIX.'late'])
        ->and(revSlugs($resolver->resolve(REV_COLLECTION_A, REV_PROBE_FIELD, 'zz-late')))->toBe([REV_PREFIX.'late']);

    $entry->delete();
    expect(revSlugs($resolver->resolve(REV_COLLECTION_A, REV_PROBE_FIELD, 'zz-late')))->toBe([]);
})->group('serial');

it('resolveNested matches an id nested anywhere inside a group value, spanning roles', function (): void {
    $targetId = 'zz-nested-person';

    // A `creator`-style group: the target id appears under one role sub-field.
    revMakeNestedEntry(REV_COLLECTION_A, 'as-writer', ['writer' => [$targetId], 'editor' => ['someone-else']]);
    // Same target under a different role, stored as a scalar rather than an array.
    revMakeNestedEntry(REV_COLLECTION_A, 'as-host', ['host' => $targetId, 'guest' => null]);
    // A group that never names the target must be excluded.
    revMakeNestedEntry(REV_COLLECTION_A, 'no-match', ['writer' => ['other-1'], 'editor' => ['other-2']]);

    $resolved = app(ReverseEntryReferenceResolver::class)
        ->resolveNested(REV_COLLECTION_A, REV_NESTED_PROBE_FIELD, $targetId);

    expect(revSlugs($resolved))->toBe([REV_PREFIX.'as-host', REV_PREFIX.'as-writer']);
})->group('serial');

it('keeps shallow and nested matching distinct within one request (no cache-key collision)', function (): void {
    $targetId = 'zz-mode-distinct';

    // The id is buried inside a group value — only the nested matcher should find it.
    revMakeNestedEntry(REV_COLLECTION_A, 'nested-only', ['writer' => [$targetId]]);

    $resolver = app(ReverseEntryReferenceResolver::class);

    // Shallow resolve over the same field sees an array-of-arrays and matches nothing,
    // memoizing the empty set under its key.
    expect(revSlugs($resolver->resolve(REV_COLLECTION_A, REV_NESTED_PROBE_FIELD, $targetId)))
        ->toBe([]);

    // In the SAME request (no Blink flush): the nested resolve must still deep-collect
    // and match. This only holds because resolveNested namespaces its memo key ('nested:'
    // discriminator) distinctly from the shallow resolve — without that namespace the
    // nested call would reuse the shallow empty set cached above and wrongly return [].
    expect(revSlugs($resolver->resolveNested(REV_COLLECTION_A, REV_NESTED_PROBE_FIELD, $targetId)))
        ->toBe([REV_PREFIX.'nested-only']);
})->group('serial');

it('unions multiple nested fields, matching an id nested under a replicator field only', function (): void {
    $targetId = 'zz-segment-person';

    // Model a video post: NO top-level `creator` group, the credit is nested inside a
    // `segments`-style replicator (each set carries its own creator group). Only a scan
    // that unions the segments field reaches it.
    /** @var Statamic\Entries\Entry $segmentEntry */
    $segmentEntry = Entry::make();
    $segmentEntry->collection(REV_COLLECTION_A);
    $segmentEntry->locale('default');
    $segmentEntry->slug(REV_PREFIX.'segment-credit');
    $segmentEntry->published(true);
    $segmentEntry->data([
        'title' => 'Rev segment',
        REV_SEGMENTS_PROBE_FIELD => [
            ['type' => 'box', 'url' => 'https://app.box.com/x', 'creator' => ['videographer' => [$targetId]]],
            ['type' => 'youtube', 'url' => 'https://youtu.be/x', 'creator' => ['host' => ['someone-else']]],
        ],
    ]);
    $segmentEntry->save();

    // A segments entry that never credits the target must be excluded.
    revMakeNestedEntry(REV_COLLECTION_A, 'no-credit', ['writer' => ['other']]);

    $resolved = app(ReverseEntryReferenceResolver::class)
        ->resolveNested(REV_COLLECTION_A, [REV_NESTED_PROBE_FIELD, REV_SEGMENTS_PROBE_FIELD], $targetId);

    expect(revSlugs($resolved))->toBe([REV_PREFIX.'segment-credit']);
})->group('serial');

it('memoizes the index per request (one Stache query for repeated reads)', function (): void {
    $builder = Mockery::mock(EntryQueryBuilder::class);
    $builder->shouldReceive('whereIn')->once();
    $builder->shouldReceive('whereStatus')->once();
    $builder->shouldReceive('get')->once()->andReturn(new EntryCollection);
    Entry::shouldReceive('query')->once()->andReturn($builder);

    $resolver = app(ReverseEntryReferenceResolver::class);

    expect($resolver->resolve(REV_COLLECTION_A, REV_PROBE_FIELD, 'zz-memo-target')->all())->toBe([])
        ->and($resolver->resolve(REV_COLLECTION_A, REV_PROBE_FIELD, 'zz-memo-target')->all())->toBe([]);

    // Restore the real facade so the suite teardown can query entries.
    app()->forgetInstance(EntryRepository::class);
    Facade::clearResolvedInstance(EntryRepository::class);
})->group('serial');

it('excludes draft pointing entries from a nested reverse by default', function (): void {
    $targetId = 'zz-nested-draft-target';

    revMakeNestedEntry(REV_COLLECTION_A, 'nested-live', ['writer' => [$targetId]], published: true);
    revMakeNestedEntry(REV_COLLECTION_A, 'nested-draft', ['writer' => [$targetId]], published: false);

    $resolver = app(ReverseEntryReferenceResolver::class);

    expect(revSlugs($resolver->resolveNested(REV_COLLECTION_A, REV_NESTED_PROBE_FIELD, $targetId)))
        ->toBe([REV_PREFIX.'nested-live'])
        ->and(revSlugs($resolver->resolveNested(REV_COLLECTION_A, REV_NESTED_PROBE_FIELD, $targetId, publishedOnly: false)))
        ->toBe([REV_PREFIX.'nested-draft', REV_PREFIX.'nested-live']);
})->group('serial');

it('keeps nested reverses over different fields apart within one request', function (): void {
    $targetId = 'zz-nested-fields-target';

    revMakeNestedEntry(REV_COLLECTION_A, 'nested-field-hit', ['writer' => [$targetId]]);

    $resolver = app(ReverseEntryReferenceResolver::class);

    expect(revSlugs($resolver->resolveNested(REV_COLLECTION_A, REV_NESTED_PROBE_FIELD, $targetId)))
        ->toBe([REV_PREFIX.'nested-field-hit'])
        ->and(revSlugs($resolver->resolveNested(REV_COLLECTION_A, REV_SEGMENTS_PROBE_FIELD, $targetId)))
        ->toBe([]);
})->group('serial');

it('does not let a shallow reverse over a look-alike field handle answer for a nested one', function (): void {
    $targetId = 'zz-lookalike-target';

    revMakeNestedEntry(REV_COLLECTION_A, 'nested-lookalike', ['writer' => [$targetId]]);

    $resolver = app(ReverseEntryReferenceResolver::class);

    // The shallow handle spells the nested key's tail, so only the key's shape keeps the two apart.
    expect(revSlugs($resolver->resolve(REV_COLLECTION_A, REV_NESTED_PROBE_FIELD.'nested:', $targetId)))
        ->toBe([])
        ->and(revSlugs($resolver->resolveNested(REV_COLLECTION_A, REV_NESTED_PROBE_FIELD, $targetId)))
        ->toBe([REV_PREFIX.'nested-lookalike']);
})->group('serial');

it('ignores entries in collections outside the requested sources', function (): void {
    $targetId = 'zz-source-scope-target';

    revMakeEntry(REV_COLLECTION_A, 'in-scope', $targetId);
    revMakeEntry(REV_COLLECTION_B, 'out-of-scope', $targetId);

    expect(revSlugs(app(ReverseEntryReferenceResolver::class)->resolve(REV_COLLECTION_A, REV_PROBE_FIELD, $targetId)))
        ->toBe([REV_PREFIX.'in-scope']);
})->group('serial');

it('skips an entry that does not carry the pointer field at all', function (): void {
    $targetId = 'zz-missing-field-target';

    revMakeEntry(REV_COLLECTION_A, 'has-field', $targetId);
    revMakeEntry(REV_COLLECTION_A, 'lacks-field', null);

    expect(revSlugs(app(ReverseEntryReferenceResolver::class)->resolve(REV_COLLECTION_A, REV_PROBE_FIELD, $targetId)))
        ->toBe([REV_PREFIX.'has-field']);
})->group('serial');
