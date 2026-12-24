<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Fields\Blueprint;
use UAMSWeb\Aether\Campus\Computeds\Registration\FacilitiesInheritedAddressComputedsRegistrar;
use UAMSWeb\Aether\Campus\Services\FacilityInheritedAddressService;

uses(MockeryPHPUnitIntegration::class);

covers(FacilitiesInheritedAddressComputedsRegistrar::class);

// Serve the collection under its own handle only, so each test reads one registration
beforeEach(fn () => config()->set('aether-campus.legacy_handle_fallback', false));

/**
 * @covers AMSWEB\AETHER\CAMPUS\Services\ComputedFields\Registration\FacilitiesInheritedAddressComputedsRegistrar
 *
 * @command  php artisan test --compact tests/Feature/Services/ComputedFields/Registration/FacilitiesInheritedAddressComputedsRegistrarTest.php
 */
it('registers the resolved_street_address computed on the points_of_interest collection', function (): void {
    // The service is final, so use a real instance and assert delegation through behavior.
    $registrar = new FacilitiesInheritedAddressComputedsRegistrar(new FacilityInheritedAddressService);

    $captured = null;
    Collection::shouldReceive('computed')
        ->once()
        ->withArgs(function ($collection, $key, $callback) use (&$captured): bool {
            $captured = $callback;

            return $collection === 'points_of_interest'
                && $key === 'resolved_street_address'
                && \is_callable($callback);
        });

    $registrar->register();

    // The registered callback must delegate to the service: a building entry with its
    // own address resolves to that address through the captured closure.
    $blueprint = Mockery::mock(Blueprint::class);
    $blueprint->shouldReceive('handle')->andReturn('building');

    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('blueprint')->andReturn($blueprint);
    $entry->shouldReceive('get')->with('address')->andReturn(['street_address' => '99 Elm St.']);

    expect($captured)->toBeCallable();

    // The second (stored) argument must be IGNORED — the service's own resolution wins,
    // so a non-null stored value cannot leak through (kills a `return $_stored` closure).
    /** @var callable $captured */
    expect(($captured)($entry, 'STORED-SHOULD-BE-IGNORED'))->toBe('99 Elm St.');
});
