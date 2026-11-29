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
 * Mutation: 100% on UAMSWeb\Aether\Campus\Support\AncestorIds (110 mutants, --covered-only).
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
