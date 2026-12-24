<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Statamic\Fields\Fields;
use Symfony\Component\Yaml\Yaml;
use UAMSWeb\Aether\Campus\ServiceProvider;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\Address;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\Subsection;

/*
|--------------------------------------------------------------------------
| Facility and parking addresses use the `address` fieldtype (#124)
|--------------------------------------------------------------------------
|
| Each affected blueprint holds one `address` field in place of the four flat
| fields. A parking area shows the street line only, and only while its
| `streetaddress_query` toggle is on.
|
| @command php vendor/bin/pest tests/Integration/Blueprints/FacilitiesAddressFieldTest.php
*/

/**
 * Collect every field entry of a parsed facility blueprint.
 *
 * @param  array<array-key, mixed>  $node  A parsed YAML node, walked recursively.
 * @return list<array<array-key, mixed>> The entries, each with a `handle` and a `field`.
 */
function facilityEntries(array $node): array
{
    // Collect a node that is a field entry
    $entries = isset($node['handle']) && is_string($node['handle']) && array_key_exists('field', $node) ? [$node] : [];

    // Walk the nested nodes
    foreach ($node as $child) {
        if (is_array($child)) {
            $entries = [...$entries, ...facilityEntries($child)];
        }
    }

    return $entries;
}

/**
 * The field handles of one facility blueprint.
 *
 * @return list<string> Every handle, repeated when the blueprint repeats it.
 */
function facilityHandles(string $blueprint): array
{
    /** @var array<array-key, mixed> $parsed */
    $parsed = Yaml::parseFile(ServiceProvider::collectionBlueprintPath('points_of_interest')."/{$blueprint}.yaml");

    return array_values(array_filter(array_column(facilityEntries($parsed), 'handle'), is_string(...)));
}

/**
 * The `address` entry of a facility blueprint.
 *
 * @return array<array-key, mixed> The entry as the blueprint writes it.
 */
function facilityAddressEntry(string $blueprint): array
{
    /** @var array<array-key, mixed> $parsed */
    $parsed = Yaml::parseFile(ServiceProvider::collectionBlueprintPath('points_of_interest')."/{$blueprint}.yaml");
    $entry = array_find(facilityEntries($parsed), fn (array $candidate): bool => $candidate['handle'] === 'address');

    // Fail loudly rather than validate an empty field set
    throw_if($entry === null, RuntimeException::class, "No address field in {$blueprint}.");

    return $entry;
}

/**
 * The `address` field of a facility blueprint, holding a submitted value.
 */
function facilityAddressFields(string $blueprint, mixed $value, bool $ownStreet = true): Fields
{
    // The toggle is set so a conditional field is validated as the Control Panel would
    $fields = new Fields([facilityAddressEntry($blueprint), ['handle' => 'streetaddress_query', 'field' => ['type' => 'toggle']]])
        ->addValues(['address' => $value, 'streetaddress_query' => $ownStreet]);
    throw_unless($fields instanceof Fields, RuntimeException::class, "No field set for {$blueprint}.");

    return $fields;
}

beforeEach(function (): void {
    // Register the fieldtype the address field names, and the one its subfield settings use
    Address::register();
    Subsection::register();
});

dataset('full address blueprints', ['building', 'building_complex', 'parking_facility']);

it('holds one address field and none of the flat fields', function (string $blueprint): void {
    $handles = facilityHandles($blueprint);

    expect(array_keys($handles, 'address', true))->toHaveCount(1)
        ->and(array_intersect(['streetaddress', 'city', 'state', 'zip'], $handles))->toBe([]);
})->with('full address blueprints')->with(['parking_division']);

it('gives no address field to a building division', function (): void {
    expect(facilityHandles('building_division'))->not->toContain('address');
});

it('accepts a complete address', function (string $blueprint): void {
    $address = ['preset' => 'american', 'street_address' => '4301 W. Markham St.', 'city' => 'Little Rock', 'state_province_region' => 'AR', 'postal_code' => '72205'];

    facilityAddressFields($blueprint, $address)->validate();
})->with('full address blueprints')->throwsNoExceptions();

it('rejects an empty or incomplete address', function (string $blueprint, mixed $value): void {
    expect(fn (): mixed => facilityAddressFields($blueprint, $value)->validate())->toThrow(ValidationException::class);
})->with('full address blueprints')->with([
    'nothing' => [null],
    'no street' => [['city' => 'Little Rock', 'state_province_region' => 'AR', 'postal_code' => '72205']],
    'no city' => [['street_address' => '4301 W. Markham St.', 'state_province_region' => 'AR', 'postal_code' => '72205']],
    'no state' => [['street_address' => '4301 W. Markham St.', 'city' => 'Little Rock', 'postal_code' => '72205']],
    'no postal code' => [['street_address' => '4301 W. Markham St.', 'city' => 'Little Rock', 'state_province_region' => 'AR']],
]);

it('asks a parking area for the street line alone', function (): void {
    facilityAddressFields('parking_division', ['street_address' => '4401 Shuffield Drive'])->validate();
})->throwsNoExceptions();

it('rejects a parking area with its own address turned on and no street', function (): void {
    expect(fn (): mixed => facilityAddressFields('parking_division', null)->validate())->toThrow(ValidationException::class);
});

it('keeps the parking area street condition and hides the other subfields', function (): void {
    $config = facilityAddressEntry('parking_division')['field'] ?? null;

    expect($config)->toBeArray()
        ->toMatchArray([
            'if' => ['streetaddress_query' => 'equals true'],
            'city_include' => false,
            'state_province_region_american_include' => false,
            'postal_code_include' => false,
        ]);
});
