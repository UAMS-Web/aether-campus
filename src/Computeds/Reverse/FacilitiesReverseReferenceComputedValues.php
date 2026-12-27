<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Campus\Computeds\Reverse;

use Statamic\Entries\Entry;
use Statamic\Entries\EntryCollection;
use UAMSWeb\Aether\Campus\CampusCollection;

/**
 * The reverse-reference computeds for the `points_of_interest` collection (#1372).
 *
 * Two directional `entries` pointers aim at a facility but expose no reverse, so
 * a facility cannot answer "who depends on me?":
 *
 * - **Parking** — `parking_facility` (max 1) on `clinical_locations` locations and
 *   on `points_of_interest` buildings / building divisions names the facility that provides
 *   their parking. The reverse is the areas this facility serves for parking.
 * - **Containment** — `facility` (max 1) on a `clinical_locations` location names the
 *   building / wing it sits in. The reverse is the locations contained in this facility.
 *
 * A third reverse, **coterminous location**, is the one clinical location that is the same
 * place as this building: its `coterminous_facility` (max 1) names the building, so it is
 * the building itself rather than a location inside it, and it is not in the contained
 * set (#166).
 *
 * All three are derived on read via {@see ReverseEntryReferenceResolver}; nothing is
 * stored back on the facility.
 *
 * ## Parking semantics: direct-only
 *
 * A location or building division can *inherit* its parking from a parent (the
 * `parking_facility_inherit_query` / `parking_query` toggles), but "areas served for
 * parking" counts only entries that name **this** facility **directly** in their
 * `parking_facility` field — the simpler, documented default (#1372). An entry that
 * merely inherits parking from another facility is not counted here, because it does
 * not name this one. The direct field value is matched as-is; the inheritance walk in
 * `UAMSWeb\Aether\Campus\Services\FacilityInheritedParkingService` is deliberately not used.
 */
class FacilitiesReverseReferenceComputedValues
{
    /**
     * The direct parking-facility pointer matched for the parking reverse.
     */
    private const string PARKING_FIELD = 'parking_facility';

    /**
     * The collection whose entries name their containing facility.
     */
    private const string CONTAINMENT_SOURCE_COLLECTION = 'clinical_locations';

    /**
     * The containment pointer matched for the contained-locations reverse.
     */
    private const string CONTAINMENT_FIELD = 'facility';

    /**
     * The pointer matched for the coterminous-location reverse.
     */
    private const string COTERMINOUS_FIELD = 'coterminous_facility';

    /**
     * @param  ReverseEntryReferenceResolver  $resolver  Resolves each reverse pointer.
     */
    public function __construct(
        private ReverseEntryReferenceResolver $resolver
    ) {}

    /**
     * Published `clinical_locations` / `points_of_interest` entries that directly name this
     * facility as their parking facility (direct-only; inherited parking excluded).
     *
     * @return EntryCollection<int, Entry>
     */
    public function resolveAreasServedForParking(
        Entry $entry
    ): EntryCollection {
        return $this->resolver->resolve(
            ['clinical_locations', ...CampusCollection::handles()],
            self::PARKING_FIELD,
            $entry->id()
        );
    }

    /**
     * Published `clinical_locations` entries contained within this facility (their
     * `facility` containment pointer names this entry).
     *
     * @return EntryCollection<int, Entry>
     */
    public function resolveContainedLocations(
        Entry $entry
    ): EntryCollection {
        return $this->resolver->resolve(
            self::CONTAINMENT_SOURCE_COLLECTION,
            self::CONTAINMENT_FIELD,
            $entry->id()
        );
    }

    /**
     * The published `clinical_locations` entry that is the same place as this building (its
     * `coterminous_facility` names this entry), or null when there is none.
     *
     * When several locations name the same building the answer is still one entry and the
     * same on every read: the one whose title sorts first, ignoring case, with the entry id
     * breaking a tie. The resolver's own order follows the Stache and is not stable enough
     * to pick from.
     */
    public function resolveCoterminousLocation(
        Entry $entry
    ): ?Entry {
        $locations = $this->resolver->resolve(
            self::CONTAINMENT_SOURCE_COLLECTION,
            self::COTERMINOUS_FIELD,
            $entry->id()
        );

        // Order by title, then id, so two locations naming one building always pick the same one
        /** @var array<int, Entry> $ordered */
        $ordered = $locations->all();
        usort($ordered, fn (Entry $a, Entry $b): int => $this->sortKey($a) <=> $this->sortKey($b));

        return $ordered[0] ?? null;
    }

    /**
     * The title and id a coterminous location is ordered by.
     *
     * @return array{string, string}
     */
    private function sortKey(Entry $entry): array
    {
        return [strtolower($this->text($entry->get('title'))), $this->text($entry->id())];
    }

    /**
     * A stored value as text: a string as it is, anything else as the empty string, so a
     * location with no title or id still orders the same way on every read.
     */
    private function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
