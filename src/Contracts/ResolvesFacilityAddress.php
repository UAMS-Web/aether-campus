<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Campus\Contracts;

use Statamic\Entries\Entry;

/**
 * Resolves the effective street address of an entry in the `points_of_interest` collection.
 *
 * An entry's own value wins; otherwise the nearest structural ancestor that provides one
 * answers. Every method returns null when nothing in the chain provides the component.
 * A consumer in another add-on (for example a clinical location that sits inside a
 * facility) depends on this interface and never on the implementing class.
 */
interface ResolvesFacilityAddress
{
    /**
     * Resolve the effective street address line, or null.
     */
    public function resolveStreetAddress(Entry $entry): ?string;

    /**
     * Resolve the effective city, or null.
     */
    public function resolveCity(Entry $entry): ?string;

    /**
     * Resolve the effective state, or null.
     */
    public function resolveState(Entry $entry): ?string;

    /**
     * Resolve the effective postal code, or null.
     */
    public function resolvePostalCode(Entry $entry): ?string;
}
