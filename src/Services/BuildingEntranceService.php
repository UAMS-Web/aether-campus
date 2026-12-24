<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Campus\Services;

use Illuminate\Support\Facades\Log;
use Statamic\Entries\Entry;
use Statamic\Fields\Blueprint;
use UAMSWeb\Aether\Campus\Support\MapPoint;

/**
 * Reads the entrances stored on a building, normalizes them and answers the questions
 * routes and templates ask: the ordered list, the main entrance point, a step-free filter.
 *
 * `step_free` and `automatic_door` hold `yes`, `no` or `unknown`. Anything else that is
 * stored, or nothing at all, reads as `unknown`, so a missing or damaged value is never
 * mistaken for an accessible one.
 *
 * @phpstan-type Entrance array{id: string|null, label: string, is_main: bool, step_free: string, automatic_door: string, opens_by: string|null, hours_note: string|null, arrival_description: string|null, map: array{lat: float, lng: float, zoom?: int|float}|null}
 */
final class BuildingEntranceService
{
    public const string YES = 'yes';

    public const string NO = 'no';

    public const string UNKNOWN = 'unknown';

    private const string BUILDING = 'building';

    private const string ENTRANCES = 'entrances';

    private const string MAP = 'map';

    /** @var list<string> */
    private const array OPENS_BY = ['push', 'button', 'staff'];

    /**
     * The building's entrances, step-free first, then main entrances, then stored order;
     * null when the entry is not a building.
     *
     * @return list<Entrance>|null
     */
    public function resolveEntrances(Entry $entry): ?array
    {
        // Leave every entry that is not a building empty
        if (! $this->isBuilding($entry)) {
            return null;
        }

        return $this->ordered($this->entrances($entry));
    }

    /**
     * The point to use as the building's main entrance, as `lat`, `lng` and, when stored, `zoom`;
     * null when the entry is not a building or no point exists.
     *
     * @return array{lat: float, lng: float, zoom?: int|float}|null
     */
    public function resolveMainEntranceCoordinate(Entry $entry): ?array
    {
        // Leave every entry that is not a building empty
        if (! $this->isBuilding($entry)) {
            return null;
        }

        return $this->mainEntrancePoint($entry);
    }

    /**
     * The point of the first entrance flagged main that has one, otherwise the building's
     * own `map` point (the GPS location of the main facility entrance).
     *
     * @return array{lat: float, lng: float, zoom?: int|float}|null
     */
    public function mainEntrancePoint(Entry $building): ?array
    {
        // Read the flagged entrances in stored order
        foreach ($this->entrances($building) as $entrance) {
            if ($entrance['is_main'] && $entrance['map'] !== null) {
                return $entrance['map'];
            }
        }

        // Fall back to the building's own point
        return MapPoint::fromStored($building->get(self::MAP));
    }

    /**
     * Keep the entrances that match a step-free filter.
     *
     * The filter takes `true` or `yes`, `false` or `no`, and `unknown`; `unknown` matches only
     * entrances recorded as unknown, never step-free ones. A null or blank filter keeps everything;
     * a value that is not recognized keeps nothing and logs a warning, so a typo cannot present
     * every entrance as step-free.
     *
     * @param  list<Entrance>  $entrances
     * @return list<Entrance>
     */
    public function filterStepFree(array $entrances, ?string $filter): array
    {
        // A missing filter keeps every entrance
        $filter = $filter === null ? '' : strtolower(trim($filter));
        if ($filter === '') {
            return $entrances;
        }

        // Map the accepted spellings to a stored value
        $wanted = match ($filter) {
            'true', self::YES => self::YES,
            'false', self::NO => self::NO,
            self::UNKNOWN => self::UNKNOWN,
            default => null,
        };

        // Keep nothing for a value that is not recognized, and say so
        return $wanted === null
            ? $this->rejectFilter($filter)
            : array_values(array_filter($entrances, static fn (array $entrance): bool => $entrance['step_free'] === $wanted));
    }

    /**
     * Log an unrecognized step-free filter and keep no entrances.
     *
     * @return list<Entrance>
     */
    private function rejectFilter(string $filter): array
    {
        Log::warning('The step_free filter value is not recognized, so no entrances are returned.', ['step_free' => $filter]);

        return [];
    }

    /**
     * Whether the entry uses the `building` blueprint.
     */
    private function isBuilding(Entry $entry): bool
    {
        // Read the entry's blueprint (untyped on the entry contract)
        $blueprint = $entry->blueprint();

        return $blueprint instanceof Blueprint
            && $blueprint->handle() === self::BUILDING;
    }

    /**
     * The normalized entrances in stored order.
     *
     * @return list<Entrance>
     */
    private function entrances(Entry $building): array
    {
        // A building with no stored list has no entrances
        $stored = $building->get(self::ENTRANCES);
        if (! is_array($stored)) {
            return [];
        }

        // Normalize each row, dropping any that is not a record
        $entrances = [];
        foreach ($stored as $row) {
            if (is_array($row)) {
                $entrances[] = $this->normalize($row);
            }
        }

        return $entrances;
    }

    /**
     * Normalize one stored row.
     *
     * @param  array<mixed>  $row
     * @return Entrance
     */
    private function normalize(array $row): array
    {
        return [
            'id' => is_string($row['id'] ?? null) ? $row['id'] : null,
            'label' => $this->text($row['label'] ?? null) ?? '',
            'is_main' => ($row['is_main'] ?? false) === true,
            'step_free' => $this->access($row['step_free'] ?? null),
            'automatic_door' => $this->access($row['automatic_door'] ?? null),
            'opens_by' => is_string($row['opens_by'] ?? null) && in_array($row['opens_by'], self::OPENS_BY, true) ? $row['opens_by'] : null,
            'hours_note' => $this->text($row['hours_note'] ?? null),
            'arrival_description' => $this->text($row['arrival_description'] ?? null),
            'map' => MapPoint::fromStored($row['map'] ?? null),
        ];
    }

    /**
     * Read a `yes`, `no` or `unknown` value; anything else is `unknown`.
     */
    private function access(mixed $value): string
    {
        return is_string($value) && in_array($value, [self::YES, self::NO], true) ? $value : self::UNKNOWN;
    }

    /**
     * Read a trimmed string; null when the value is not a string or is blank.
     */
    private function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * Order entrances step-free first, then unknown, then not step-free; main entrances first
     * within each group, and stored order within a tie.
     *
     * @param  list<Entrance>  $entrances
     * @return list<Entrance>
     */
    private function ordered(array $entrances): array
    {
        // Walk each access group in order, main entrances before the rest
        $ordered = [];
        foreach ([self::YES, self::UNKNOWN, self::NO] as $access) {
            foreach ([true, false] as $main) {
                foreach ($entrances as $entrance) {
                    if ($entrance['step_free'] === $access && $entrance['is_main'] === $main) {
                        $ordered[] = $entrance;
                    }
                }
            }
        }

        return $ordered;
    }
}
