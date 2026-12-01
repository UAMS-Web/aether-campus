<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use UAMSWeb\Aether\Campus\Support\AncestorIds;

uses(MockeryPHPUnitIntegration::class);

/**
 * Unit tests for `AncestorIds` entry and term ancestor walks.
 *
 * @covers AMSWEB\AETHER\CAMPUS\Support\AncestorIds
 *
 * Mutation: 100% on UAMSWeb\Aether\Campus\Support\AncestorIds (50 mutants, without --covered-only).
 * The type-narrowing `assert()` lines and the `isset()`-only seen-set value carry
 * `@pest-mutate-ignore` annotations with their reasons in the source.
 *
 * @command  php artisan test --compact tests/Feature/Support/AncestorIdsTest.php
 */
it('returns ordered ancestors for a linear entry chain', function (): void {
    $pageP1 = Mockery::mock();
    $pageP1->shouldReceive('id')->andReturn('p1');

    $pageP2 = Mockery::mock();
    $pageP2->shouldReceive('id')->andReturn('p2');

    $child = Mockery::mock(Entry::class);
    $child->shouldReceive('id')->andReturn('child');
    $child->shouldReceive('parent')->andReturn($pageP1);

    $entryP1 = Mockery::mock(Entry::class);
    $entryP1->shouldReceive('id')->andReturn('p1');
    $entryP1->shouldReceive('parent')->andReturn($pageP2);

    $entryP2 = Mockery::mock(Entry::class);
    $entryP2->shouldReceive('id')->andReturn('p2');
    $entryP2->shouldReceive('parent')->andReturn(null);

    EntryFacade::shouldReceive('findOrFail')->once()->with('child')->andReturn($child);
    EntryFacade::shouldReceive('find')->with('p1')->once()->andReturn($entryP1);
    EntryFacade::shouldReceive('find')->with('p2')->once()->andReturn($entryP2);

    expect(AncestorIds::forEntry('child'))->toBe(['p1', 'p2']);
});

it('stops the entry walk on a self-parent and logs a warning', function (): void {
    Log::shouldReceive('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => ($context['reason'] ?? null) === 'self_parent'
            && ($context['entry_id'] ?? null) === 'same');

    $pageSelf = Mockery::mock();
    $pageSelf->shouldReceive('id')->andReturn('same');

    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('id')->andReturn('same');
    $entry->shouldReceive('parent')->andReturn($pageSelf);

    EntryFacade::shouldReceive('findOrFail')->once()->with('same')->andReturn($entry);

    expect(AncestorIds::forEntry('same'))->toBe([]);
});

it('stops the entry walk on a cycle and logs a warning', function (): void {
    Log::shouldReceive('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => ($context['reason'] ?? null) === 'cycle'
            && ($context['parent_id'] ?? null) === 'b');

    $pageB = Mockery::mock();
    $pageB->shouldReceive('id')->andReturn('b');

    $pageA = Mockery::mock();
    $pageA->shouldReceive('id')->andReturn('a');

    $entryA = Mockery::mock(Entry::class);
    $entryA->shouldReceive('id')->andReturn('a');
    $entryA->shouldReceive('parent')->andReturn($pageB);

    $entryB = Mockery::mock(Entry::class);
    $entryB->shouldReceive('id')->andReturn('b');
    $entryB->shouldReceive('parent')->andReturn($pageA);

    EntryFacade::shouldReceive('findOrFail')->once()->with('a')->andReturn($entryA);
    EntryFacade::shouldReceive('find')->with('b')->once()->andReturn($entryB);
    EntryFacade::shouldReceive('find')->with('a')->once()->andReturn($entryA);

    expect(AncestorIds::forEntry('a'))->toBe(['b', 'a']);
});

it('logs the hop limit when the cap truncates the entry chain', function (): void {
    Log::shouldReceive('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => ($context['reason'] ?? null) === 'hop_limit'
            && ($context['max_hops'] ?? null) === 1);

    $pageP1 = Mockery::mock();
    $pageP1->shouldReceive('id')->andReturn('p1');

    $pageP2 = Mockery::mock();
    $pageP2->shouldReceive('id')->andReturn('p2');

    $child = Mockery::mock(Entry::class);
    $child->shouldReceive('id')->andReturn('child');
    $child->shouldReceive('parent')->andReturn($pageP1);

    $entryP1 = Mockery::mock(Entry::class);
    $entryP1->shouldReceive('id')->andReturn('p1');
    $entryP1->shouldReceive('parent')->andReturn($pageP2);

    EntryFacade::shouldReceive('findOrFail')->once()->with('child')->andReturn($child);
    EntryFacade::shouldReceive('find')->with('p1')->once()->andReturn($entryP1);

    expect(AncestorIds::forEntry('child', 1))->toBe(['p1']);
});

/**
 * Build a linear entry chain `e0` (the start) up to `e<length>` (the root) and register it on the facade.
 *
 * @param  int  $length  Number of ancestors above the start entry
 */
function ancestorChain(int $length): void
{
    $entries = [];

    for ($index = 0; $index <= $length; $index++) {
        $entry = Mockery::mock(Entry::class);
        $entry->shouldReceive('id')->andReturn('e'.$index);

        if ($index < $length) {
            $page = Mockery::mock();
            $page->shouldReceive('id')->andReturn('e'.($index + 1));
            $entry->shouldReceive('parent')->andReturn($page);
        } else {
            $entry->shouldReceive('parent')->andReturn(null);
        }

        $entries['e'.$index] = $entry;
    }

    EntryFacade::shouldReceive('findOrFail')->once()->with('e0')->andReturn($entries['e0']);
    EntryFacade::shouldReceive('find')->andReturnUsing(fn (string $id) => $entries[$id] ?? null);
}

it('returns a full chain of exactly the default hop cap without a warning', function (): void {
    Log::shouldReceive('warning')->never();

    ancestorChain(500);

    $ids = AncestorIds::forEntry('e0');

    expect($ids)->toHaveCount(500)
        ->and($ids[0])->toBe('e1')
        ->and($ids[499])->toBe('e500');
});

it('truncates a chain longer than the default hop cap and logs the cap', function (): void {
    Log::shouldReceive('warning')
        ->once()
        ->with('Ancestor walk stopped: hop cap reached for entry chain.', [
            'entry_id' => 'e500',
            'reason' => 'hop_limit',
            'max_hops' => 500,
        ]);

    ancestorChain(501);

    expect(AncestorIds::forEntry('e0'))->toHaveCount(500);
});

it('stops quietly at the hop cap when the last followed entry has no parent', function (): void {
    Log::shouldReceive('warning')->never();

    ancestorChain(1);

    expect(AncestorIds::forEntry('e0', 1))->toBe(['e1']);
});

it('stops quietly at the hop cap when the parent past the cap has an empty id', function (): void {
    Log::shouldReceive('warning')->never();

    $emptyPage = Mockery::mock();
    $emptyPage->shouldReceive('id')->andReturn('');

    $parentPage = Mockery::mock();
    $parentPage->shouldReceive('id')->andReturn('p1');

    $child = Mockery::mock(Entry::class);
    $child->shouldReceive('id')->andReturn('child');
    $child->shouldReceive('parent')->andReturn($parentPage);

    $entryP1 = Mockery::mock(Entry::class);
    $entryP1->shouldReceive('id')->andReturn('p1');
    $entryP1->shouldReceive('parent')->andReturn($emptyPage);

    EntryFacade::shouldReceive('findOrFail')->once()->with('child')->andReturn($child);
    EntryFacade::shouldReceive('find')->with('p1')->once()->andReturn($entryP1);

    expect(AncestorIds::forEntry('child', 1))->toBe(['p1']);
});

it('treats a parent with an empty id as the root', function (): void {
    Log::shouldReceive('warning')->never();

    $emptyPage = Mockery::mock();
    $emptyPage->shouldReceive('id')->andReturn('');

    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('id')->andReturn('child');
    $entry->shouldReceive('parent')->andReturn($emptyPage);

    EntryFacade::shouldReceive('findOrFail')->once()->with('child')->andReturn($entry);

    expect(AncestorIds::forEntry('child'))->toBe([]);
});

it('logs the hop cap entry id as a string when the id is an integer', function (): void {
    Log::shouldReceive('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => $message === 'Ancestor walk stopped: hop cap reached for entry chain.'
            && $context === [
                'entry_id' => '7',
                'reason' => 'hop_limit',
                'max_hops' => 1,
            ]);

    $pageSeven = Mockery::mock();
    $pageSeven->shouldReceive('id')->andReturn(7);

    $pageEight = Mockery::mock();
    $pageEight->shouldReceive('id')->andReturn(8);

    $child = Mockery::mock(Entry::class);
    $child->shouldReceive('id')->andReturn(1);
    $child->shouldReceive('parent')->andReturn($pageSeven);

    $entrySeven = Mockery::mock(Entry::class);
    $entrySeven->shouldReceive('id')->andReturn(7);
    $entrySeven->shouldReceive('parent')->andReturn($pageEight);

    EntryFacade::shouldReceive('findOrFail')->once()->with(1)->andReturn($child);
    EntryFacade::shouldReceive('find')->with(7)->once()->andReturn($entrySeven);

    expect(AncestorIds::forEntry(1, 1))->toBe([7]);
});

it('detects a self-parent when the entry id is a string and the parent id an integer', function (): void {
    Log::shouldReceive('warning')
        ->once()
        ->with('Ancestor walk stopped: entry parent points to self.', [
            'entry_id' => '5',
            'reason' => 'self_parent',
        ]);

    $page = Mockery::mock();
    $page->shouldReceive('id')->andReturn(5);

    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('id')->andReturn('5');
    $entry->shouldReceive('parent')->andReturn($page);

    EntryFacade::shouldReceive('findOrFail')->once()->with('5')->andReturn($entry);

    expect(AncestorIds::forEntry('5'))->toBe([]);
});

it('detects a self-parent when the entry id is an integer and the parent id a string', function (): void {
    Log::shouldReceive('warning')
        ->once()
        ->with('Ancestor walk stopped: entry parent points to self.', [
            'entry_id' => '5',
            'reason' => 'self_parent',
        ]);

    $page = Mockery::mock();
    $page->shouldReceive('id')->andReturn('5');

    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('id')->andReturn(5);
    $entry->shouldReceive('parent')->andReturn($page);

    EntryFacade::shouldReceive('findOrFail')->once()->with(5)->andReturn($entry);

    expect(AncestorIds::forEntry(5))->toBe([]);
});

it('logs the full context when a cycle is found', function (): void {
    Log::shouldReceive('warning')
        ->once()
        ->with('Ancestor walk stopped: cycle in entry parent chain.', [
            'entry_id' => 'a',
            'parent_id' => 'b',
            'reason' => 'cycle',
        ]);

    $pageB = Mockery::mock();
    $pageB->shouldReceive('id')->andReturn('b');

    $pageA = Mockery::mock();
    $pageA->shouldReceive('id')->andReturn('a');

    $entryA = Mockery::mock(Entry::class);
    $entryA->shouldReceive('id')->andReturn('a');
    $entryA->shouldReceive('parent')->andReturn($pageB);

    $entryB = Mockery::mock(Entry::class);
    $entryB->shouldReceive('id')->andReturn('b');
    $entryB->shouldReceive('parent')->andReturn($pageA);

    EntryFacade::shouldReceive('findOrFail')->once()->with('a')->andReturn($entryA);
    EntryFacade::shouldReceive('find')->with('b')->once()->andReturn($entryB);
    EntryFacade::shouldReceive('find')->with('a')->once()->andReturn($entryA);

    expect(AncestorIds::forEntry('a'))->toBe(['b', 'a']);
});
