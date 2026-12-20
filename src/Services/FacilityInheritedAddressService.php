<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Campus\Services;

use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Fields\Blueprint;
use UAMSWeb\Aether\Campus\Contracts\ResolvesFacilityAddress;
use UAMSWeb\Aether\Campus\Support\AncestorIds;

/**
 * Resolves the effective address components for a `facilities` collection entry.
 *
 * Building / building-complex / parking-facility entries carry their own address.
 * A wing (`building_division`) carries none and a parking division
 * (`parking_division`) carries one only when its `streetaddress_query` toggle is
 * on; both otherwise inherit the address of the nearest structural ancestor that
 * provides one. The ancestor walk reuses {@see AncestorIds::forEntry},
 * which is cycle-safe by construction.
 *
 * The CITY, STATE and postal code follow the same walk with one difference, which is a
 * property of the blueprints rather than a choice here: none is gated behind a toggle.
 * `building`, `building_complex` and `parking_facility` carry them in their `address`
 * value; `building_division` has no `address` field and `parking_division` shows only
 * the street line, so both always inherit the others (#1225).
 */
final class FacilityInheritedAddressService implements ResolvesFacilityAddress
{
    /**
     * Blueprint handle whose own street address is gated behind a toggle.
     */
    private const string TOGGLED_ADDRESS_BLUEPRINT = 'parking_division';

    /**
     * Toggle field handle enabling a parking division's own street address.
     */
    private const string ADDRESS_TOGGLE_HANDLE = 'streetaddress_query';

    /**
     * Handle of the `address` field, stored as a map of subfield values.
     */
    private const string ADDRESS_HANDLE = 'address';

    /**
     * Street address subfield handle.
     */
    private const string STREET_ADDRESS_SUBFIELD = 'street_address';

    /**
     * City subfield handle.
     */
    private const string CITY_SUBFIELD = 'city';

    /**
     * Subfield handle the Address fieldtype stores every preset's state under.
     */
    private const string STATE_SUBFIELD = 'state_province_region';

    /**
     * Subfield handle naming the preset the address was entered under.
     */
    private const string PRESET_SUBFIELD = 'preset';

    /**
     * Preset an address with no stored preset was entered under: the fieldtype's first option.
     */
    private const string DEFAULT_PRESET = 'american';

    /**
     * Postal code subfield handle.
     */
    private const string POSTAL_CODE_SUBFIELD = 'postal_code';

    /**
     * Resolve the effective street address: the entry's own when it provides one,
     * otherwise the nearest structural ancestor that provides one. Null when none.
     */
    public function resolveStreetAddress(
        Entry $entry
    ): ?string {
        // Walk for the street address, which a parking division gates behind a toggle
        return $this->resolveInherited($entry, fn (Entry $candidate): ?string => $this->providedStreetAddress($candidate));
    }

    /**
     * Resolve the effective city: the entry's own when it provides one, otherwise the
     * nearest structural ancestor that provides one. Null when none (#1225).
     */
    public function resolveCity(
        Entry $entry
    ): ?string {
        // Walk for the city, which no blueprint gates behind a toggle
        return $this->resolveInherited($entry, fn (Entry $candidate): ?string => $this->providedSubfield($candidate, self::CITY_SUBFIELD));
    }

    /**
     * Resolve the effective state, or null when none resolves (#2389).
     */
    public function resolveState(
        Entry $entry
    ): ?string {
        // Walk for the state, ungated like the city
        return $this->resolveInherited($entry, fn (Entry $candidate): ?string => $this->providedState($candidate));
    }

    /**
     * Resolve the effective postal code, or null when none resolves (#2389).
     */
    public function resolvePostalCode(
        Entry $entry
    ): ?string {
        // Walk for the postal code, ungated like the city
        return $this->resolveInherited($entry, fn (Entry $candidate): ?string => $this->providedSubfield($candidate, self::POSTAL_CODE_SUBFIELD));
    }

    /**
     * Walk self-then-ancestors for the first entry providing a component.
     *
     * The two public resolvers differ only in what counts as "provided", so the walk is
     * shared rather than written twice: a second copy would be a second place for the
     * ancestor ordering, the missing-ancestor skip and the id narrowing to drift.
     *
     * @param  callable(Entry): ?string  $provided  Returns the candidate's own value, or null when it inherits
     */
    private function resolveInherited(
        Entry $entry,
        callable $provided
    ): ?string {
        // Return the entry's own value when it provides one
        $own = $provided($entry);

        // Stop when the entry supplies its own
        if ($own !== null) {
            return $own;
        }

        // Narrow the entry id to a scalar usable by the ancestor walk
        $entryId = $entry->id();

        // Stop when the entry has no usable id (cannot resolve ancestors)
        if (
            ! is_int($entryId)
            && ! is_string($entryId)
        ) {
            return null;
        }

        // Walk structural ancestors (immediate parent first), returning the first
        // ancestor that provides a usable value.
        foreach (AncestorIds::forEntry($entryId) as $ancestorId) {
            // Load the ancestor entry (a missing ancestor is skipped)
            $ancestor = EntryFacade::find($ancestorId);

            // Skip ancestors that cannot be loaded as an entry
            // AncestorIds ends its walk at the first id that does not load, so an id that fails here is always the last one
            // and `break` would behave exactly like `continue`.
            // @pest-mutate-ignore: ContinueToBreak
            if (! $ancestor instanceof Entry) {
                continue;
            }

            // Resolve whether this ancestor provides its own value
            $ancestorValue = $provided($ancestor);

            // Return the nearest ancestor's provided value
            if ($ancestorValue !== null) {
                return $ancestorValue;
            }
        }

        // No ancestor provides a value
        return null;
    }

    /**
     * The entry's own usable state: the shared state subfield, or the variant for the
     * stored preset, which is how an import writes it.
     */
    private function providedState(
        Entry $entry
    ): ?string {
        // Prefer the shared subfield the Control Panel saves
        $state = $this->providedSubfield($entry, self::STATE_SUBFIELD);

        // Stop when the shared subfield holds it
        if ($state !== null) {
            return $state;
        }

        // Read the preset the address was entered under, when the value is the expected map
        $address = $entry->get(self::ADDRESS_HANDLE);
        $preset = is_array($address) ? ($address[self::PRESET_SUBFIELD] ?? null) : null;

        // Read the variant for that preset
        return $this->providedSubfield($entry, self::STATE_SUBFIELD.'_'.(is_string($preset) ? $preset : self::DEFAULT_PRESET));
    }

    /**
     * The entry's own usable value for an address subfield, or null when it stores
     * nothing usable.
     */
    private function providedSubfield(
        Entry $entry,
        string $subfield
    ): ?string {
        // Read the stored address, which the Address fieldtype persists as a subfield map
        $address = $entry->get(self::ADDRESS_HANDLE);

        // Stop when the value is not the expected map
        if (! is_array($address)) {
            return null;
        }

        // Read the requested subfield
        $value = $address[$subfield] ?? null;

        // Only a non-empty string counts as provided
        if (
            ! is_string($value)
            || trim($value) === ''
        ) {
            return null;
        }

        // Return the entry's own value
        return $value;
    }

    /**
     * The entry's own usable street address, or null when it inherits (a wing, or
     * a parking division with its address toggle off) or stores nothing usable.
     */
    private function providedStreetAddress(
        Entry $entry
    ): ?string {
        // A parking division provides its own address only when the toggle is on
        if (
            $this->blueprintHandle($entry) === self::TOGGLED_ADDRESS_BLUEPRINT
            && ! $entry->get(self::ADDRESS_TOGGLE_HANDLE)
        ) {
            return null;
        }

        // Read the street address subfield
        return $this->providedSubfield($entry, self::STREET_ADDRESS_SUBFIELD);
    }

    /**
     * Resolve the entry's blueprint handle, or an empty string when unavailable.
     */
    private function blueprintHandle(
        Entry $entry
    ): string {
        // Read the entry's blueprint (untyped on the entry contract)
        $blueprint = $entry->blueprint();

        // Treat a missing or unexpected blueprint as no handle
        if (! $blueprint instanceof Blueprint) {
            // The handle is only compared with a non-empty constant, so an empty string and any other non-matching string read the same.
            // @pest-mutate-ignore: EmptyStringToNotEmpty
            return '';
        }

        // Return the blueprint handle or an empty string when unavailable
        // The handle is only compared with a non-empty constant, so an empty string and any other non-matching string read the same.
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        return $blueprint->handle() ?? '';
    }
}
