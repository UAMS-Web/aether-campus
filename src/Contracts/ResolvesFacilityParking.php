<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Campus\Contracts;

use Statamic\Entries\Entry;

/**
 * Resolves the effective parking of an entry that inherits parking from a facility.
 *
 * The entry may be a `points_of_interest` entry or an entry of another collection (a clinical
 * location) that names a facility or a parking facility; the resolver reads it by handle
 * only, so the add-on works when that other collection does not exist. A value the entry
 * does not override comes from the resolved parking facility. Every method returns null
 * when no parking facility resolves.
 */
interface ResolvesFacilityParking
{
    /**
     * Resolve the effective parking facility entry, or null.
     */
    public function resolveParkingFacility(Entry $entry): ?Entry;

    /**
     * Resolve the effective parking facility's title, or null when blank.
     */
    public function resolveParkingFacilityName(Entry $entry): ?string;

    /**
     * Resolve the effective parking instructions.
     */
    public function resolveParkingInstructions(Entry $entry): mixed;

    /**
     * Resolve the effective directions from parking.
     */
    public function resolveDirectionsFromParking(Entry $entry): mixed;

    /**
     * Resolve whether the effective parking is free, or null.
     */
    public function resolveParkingFree(Entry $entry): ?bool;

    /**
     * Resolve whether the effective parking offers validation, or null.
     */
    public function resolveParkingValidated(Entry $entry): ?bool;
}
