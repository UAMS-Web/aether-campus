<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Campus\Services;

use Statamic\Entries\Entry;
use Statamic\Fields\Blueprint;
use UAMSWeb\Aether\Campus\Support\MapPoint;

/**
 * Reads the pedestrian exits stored on a parking facility or a parking area, normalizes them
 * and answers the question a walking route asks: where do people leave on foot.
 *
 * The entry's own `map` point stays where vehicles enter. An exit is a separate row with its
 * own point. `step_free` and `automatic_door` hold `yes`, `no` or `unknown`; anything else
 * stored, or nothing at all, reads as `unknown`, so a missing or damaged value is never
 * mistaken for an accessible one. The values match a building's entrances.
 *
 * @phpstan-type PedestrianExit array{id: string|null, label: string, step_free: string, automatic_door: string, map: array{lat: float, lng: float, zoom?: int|float}|null}
 */
final class ParkingPedestrianExitService
{
    private const string EXITS = 'pedestrian_exits';

    /** @var list<string> */
    private const array BLUEPRINTS = ['parking_facility', 'parking_division'];

    /**
     * The entry's pedestrian exits, step-free first, then unknown, then not step-free, and stored
     * order within each group; null when the entry is not a parking facility or a parking area.
     *
     * @return list<PedestrianExit>|null
     */
    public function resolveExits(Entry $entry): ?array
    {
        // Leave every entry that is not a parking facility or area empty
        if (! $this->isParking($entry)) {
            return null;
        }

        return $this->ordered($this->exits($entry));
    }

    /**
     * Whether the entry uses the `parking_facility` or the `parking_division` blueprint.
     */
    private function isParking(Entry $entry): bool
    {
        // Read the entry's blueprint (untyped on the entry contract)
        $blueprint = $entry->blueprint();

        return $blueprint instanceof Blueprint
            && in_array($blueprint->handle(), self::BLUEPRINTS, true);
    }

    /**
     * The normalized exits in stored order.
     *
     * @return list<PedestrianExit>
     */
    private function exits(Entry $entry): array
    {
        // An entry with no stored list has no exits
        $stored = $entry->get(self::EXITS);
        if (! is_array($stored)) {
            return [];
        }

        // Normalize each row, dropping any that is not a record
        $exits = [];
        foreach ($stored as $row) {
            if (is_array($row)) {
                $exits[] = $this->normalize($row);
            }
        }

        return $exits;
    }

    /**
     * Normalize one stored row.
     *
     * @param  array<mixed>  $row
     * @return PedestrianExit
     */
    private function normalize(array $row): array
    {
        $label = $row['label'] ?? null;

        return [
            'id' => is_string($row['id'] ?? null) ? $row['id'] : null,
            'label' => is_string($label) ? trim($label) : '',
            'step_free' => $this->access($row['step_free'] ?? null),
            'automatic_door' => $this->access($row['automatic_door'] ?? null),
            'map' => MapPoint::fromStored($row['map'] ?? null),
        ];
    }

    /**
     * Read a `yes`, `no` or `unknown` value; anything else is `unknown`.
     */
    private function access(mixed $value): string
    {
        return is_string($value) && in_array($value, [BuildingEntranceService::YES, BuildingEntranceService::NO], true)
            ? $value
            : BuildingEntranceService::UNKNOWN;
    }

    /**
     * Order exits step-free first, then unknown, then not step-free, keeping stored order
     * within a group.
     *
     * @param  list<PedestrianExit>  $exits
     * @return list<PedestrianExit>
     */
    private function ordered(array $exits): array
    {
        // Walk each access group in order
        $ordered = [];
        foreach ([BuildingEntranceService::YES, BuildingEntranceService::UNKNOWN, BuildingEntranceService::NO] as $access) {
            foreach ($exits as $exit) {
                if ($exit['step_free'] === $access) {
                    $ordered[] = $exit;
                }
            }
        }

        return $ordered;
    }
}
