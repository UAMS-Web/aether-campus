<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Fields\Blueprint;
use UAMSWeb\Aether\Campus\ServiceProvider;
use UAMSWeb\Aether\Campus\Tags\CampusTags;

uses(MockeryPHPUnitIntegration::class);

/**
 * A `campus` tag carrying the given parameters.
 *
 * @param  array<array-key, mixed>  $params
 */
function campusTag(array $params): CampusTags
{
    $tag = new CampusTags;
    $tag->setProperties([
        'parser' => null,
        'content' => '',
        'context' => [],
        'params' => $params,
        'tag' => 'campus:entrances',
        'tag_method' => 'entrances',
    ]);

    return $tag;
}

/**
 * A mocked entry of the given blueprint holding the given entrances.
 *
 * @param  list<array<string, mixed>>  $entrances
 */
function tagEntry(string $blueprintHandle, array $entrances): Entry
{
    $blueprint = Mockery::mock(Blueprint::class);
    $blueprint->shouldReceive('handle')->andReturn($blueprintHandle);
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('blueprint')->andReturn($blueprint);
    $entry->shouldReceive('get')->with('entrances')->andReturn($entrances);

    return $entry;
}

/**
 * Tests for `{{ campus:entrances }}` (#137).
 *
 * @command  vendor/bin/pest tests/Integration/Tags/CampusTagsTest.php
 */
it('is registered under the campus handle', function (): void {
    expect(CampusTags::handle())->toBe('campus')
        ->and(app('statamic.tags')->get('campus'))->toBe(CampusTags::class);
});

it('is the only tag the provider registers', function (): void {
    // Subclass the provider to read its protected tag list
    $probe = new class(app()) extends ServiceProvider
    {
        /**
         * The provider's tag list.
         *
         * @return list<string>
         */
        public function registeredTags(): array
        {
            return $this->tags;
        }
    };

    expect($probe->registeredTags())->toBe([CampusTags::class]);
});

it("lists a building's entrances with step-free ones first", function (): void {
    EntryFacade::shouldReceive('find')->with('b1')->andReturn(tagEntry('building', [
        ['label' => 'Back', 'step_free' => 'no'],
        ['label' => 'Front', 'step_free' => 'yes'],
    ]));

    $result = campusTag(['building' => 'b1'])->entrances();

    expect(array_column($result, 'label'))->toBe(['Front', 'Back']);
});

it('filters by step-free status', function (): void {
    EntryFacade::shouldReceive('find')->with('b1')->andReturn(tagEntry('building', [
        ['label' => 'Back', 'step_free' => 'no'],
        ['label' => 'Front', 'step_free' => 'yes'],
        ['label' => 'Side'],
    ]));

    // Antlers hands the words "true" and "false" to a tag as booleans
    expect(array_column(campusTag(['building' => 'b1', 'step_free' => true])->entrances(), 'label'))->toBe(['Front'])
        ->and(array_column(campusTag(['building' => 'b1', 'step_free' => false])->entrances(), 'label'))->toBe(['Back'])
        ->and(array_column(campusTag(['building' => 'b1', 'step_free' => 'yes'])->entrances(), 'label'))->toBe(['Front'])
        ->and(array_column(campusTag(['building' => 'b1', 'step_free' => 'unknown'])->entrances(), 'label'))->toBe(['Side']);
});

it('returns an empty result, not an error, for a building with no entrances', function (): void {
    EntryFacade::shouldReceive('find')->with('b1')->andReturn(tagEntry('building', []));

    expect(campusTag(['building' => 'b1', 'step_free' => 'true'])->entrances())->toBe([]);
});

it('returns an empty result for a missing, unknown or non-building entry', function (array $params): void {
    EntryFacade::shouldReceive('find')->with('gone')->andReturn(null);
    EntryFacade::shouldReceive('find')->with('poi')->andReturn(tagEntry('point_of_interest', [['label' => 'A']]));

    expect(campusTag($params)->entrances())->toBe([]);
})->with([
    'no building parameter' => [[]],
    'a blank building' => [['building' => '']],
    'an id that finds nothing' => [['building' => 'gone']],
    'an entry that is not a building' => [['building' => 'poi']],
]);

it('ignores a step-free parameter that is neither a word nor a boolean', function (): void {
    EntryFacade::shouldReceive('find')->with('b1')->andReturn(tagEntry('building', [['label' => 'A', 'step_free' => 'no']]));

    expect(array_column(campusTag(['building' => 'b1', 'step_free' => 3])->entrances(), 'label'))->toBe(['A']);
});
