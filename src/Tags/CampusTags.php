<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Campus\Tags;

use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Campus\Services\BuildingEntranceService;

/**
 * The `campus` tag: `{{ campus:entrances building="<entry id>" step_free="true" }}`.
 */
final class CampusTags extends Tags
{
    /**
     * @var string
     */
    protected static $handle = 'campus';

    /**
     * The entrances of one building, step-free first.
     *
     * Parameters: `building` (the building's entry id) and `step_free` (`true`, `false` or `unknown`).
     * A building with no entrances, an unknown id and an entry that is not a building all give an empty list.
     *
     * @return list<array<string, mixed>>
     */
    public function entrances(): array
    {
        // Load the building the tag names
        $id = $this->params->get('building');
        $building = is_string($id) && $id !== '' ? EntryFacade::find($id) : null;

        // Return nothing for a missing building rather than raising an error
        if (! $building instanceof Entry) {
            return [];
        }

        // Read the building's ordered entrances, then apply the step-free filter
        $service = app(BuildingEntranceService::class);

        return $service->filterStepFree($service->resolveEntrances($building) ?? [], $this->stepFreeFilter());
    }

    /**
     * The `step_free` parameter as the filter text the service reads.
     *
     * Antlers hands `step_free="true"` and `step_free="false"` to a tag as booleans, so both are
     * turned back into their words; any other type is not a filter.
     */
    private function stepFreeFilter(): ?string
    {
        $value = $this->params->get('step_free');

        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_string($value) => $value,
            default => null,
        };
    }
}
