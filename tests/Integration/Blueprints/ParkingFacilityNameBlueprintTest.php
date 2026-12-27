<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Symfony\Component\Yaml\Yaml;
use UAMSWeb\Aether\Campus\ServiceProvider;

/*
|--------------------------------------------------------------------------
| The parking facility's schema name is required only while it is shown (#181)
|--------------------------------------------------------------------------
|
| @command vendor/bin/pest tests/Integration/Blueprints/ParkingFacilityNameBlueprintTest.php
*/

/**
 * The validation rules the `parking_facility` blueprint sets on its `name` field.
 *
 * @return array<int, mixed>
 */
function parkingFacilityNameRules(): array
{
    /** @var array<array-key, mixed> $parsed */
    $parsed = Yaml::parseFile(ServiceProvider::collectionBlueprintPath('points_of_interest').'/parking_facility.yaml');

    // Walk the tabs and sections to the `name` field entry
    $stack = [$parsed];
    while ($stack !== []) {
        /** @var array<array-key, mixed> $node */
        $node = array_pop($stack);
        $field = $node['field'] ?? null;
        if (($node['handle'] ?? null) === 'name' && is_array($field)) {
            $rules = $field['validate'] ?? [];

            return is_array($rules) ? array_values($rules) : [];
        }

        foreach ($node as $child) {
            if (is_array($child)) {
                $stack[] = $child;
            }
        }
    }

    return [];
}

it('accepts a parking facility with a schema object and no name sent', function (): void {
    // The Control Panel leaves a hidden field out of what it sends
    $validator = Validator::make([], ['name' => parkingFacilityNameRules()]);

    expect($validator->passes())->toBeTrue();
});

it('still requires the name when it is sent empty or left out of a form that shows it', function (mixed $sent): void {
    $validator = Validator::make(['name' => $sent], ['name' => parkingFacilityNameRules()]);

    expect($validator->fails())->toBeTrue();
})->with([
    'an empty string' => [''],
    'nothing' => [null],
]);

it('accepts a name that is sent', function (): void {
    $validator = Validator::make(['name' => 'Garage A'], ['name' => parkingFacilityNameRules()]);

    expect($validator->passes())->toBeTrue();
});

it('keeps `required` beside `sometimes` on the name', function (): void {
    expect(parkingFacilityNameRules())->toContain('required', 'sometimes');
});
