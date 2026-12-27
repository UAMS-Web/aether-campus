<?php

declare(strict_types=1);

use UAMSWeb\Aether\Campus\Support\MapPoint;

/**
 * Unit tests for `MapPoint` (#165).
 *
 * @command  vendor/bin/pest tests/Unit/MapPointTest.php
 */
it('reads `lat, lng` text as a point', function (string $stored, array $expected): void {
    expect(MapPoint::fromStored($stored))->toBe($expected);
})->with([
    'the form the content store holds' => ['34.74828, -92.32145', ['lat' => 34.74828, 'lng' => -92.32145]],
    'no space after the comma' => ['34.74828,-92.32145', ['lat' => 34.74828, 'lng' => -92.32145]],
    'space around the comma and the numbers' => ['  34.74828 ,  -92.32145  ', ['lat' => 34.74828, 'lng' => -92.32145]],
    'whole numbers' => ['34, -92', ['lat' => 34.0, 'lng' => -92.0]],
]);

it('reads text that is not two numbers as no point', function (string $stored): void {
    expect(MapPoint::fromStored($stored))->toBeNull();
})->with([
    'an empty string' => [''],
    'one number' => ['34.74828'],
    'three numbers' => ['34.7, -92.3, 17'],
    'a non-numeric latitude' => ['north, -92.3'],
    'a non-numeric longitude' => ['34.7, west'],
    'an empty longitude' => ['34.7,'],
    'an empty latitude' => [', -92.3'],
    'words' => ['the north entrance'],
]);

it('reads the array form as before, with and without a zoom', function (array $stored, array $expected): void {
    expect(MapPoint::fromStored($stored))->toBe($expected);
})->with([
    'no zoom' => [['lat' => 34.7, 'lng' => -92.3], ['lat' => 34.7, 'lng' => -92.3]],
    'a whole zoom' => [['lat' => 34.7, 'lng' => -92.3, 'zoom' => 17], ['lat' => 34.7, 'lng' => -92.3, 'zoom' => 17]],
    'a decimal zoom' => [['lat' => '34.7', 'lng' => '-92.3', 'zoom' => 16.5], ['lat' => 34.7, 'lng' => -92.3, 'zoom' => 16.5]],
    'a zoom that is not a number' => [['lat' => 1, 'lng' => 2, 'zoom' => '16'], ['lat' => 1.0, 'lng' => 2.0]],
]);

it('reads a value that is neither text nor an array as no point', function (mixed $stored): void {
    expect(MapPoint::fromStored($stored))->toBeNull();
})->with([
    'nothing stored' => [null],
    'a number' => [34.7],
    'a boolean' => [true],
    'an empty array' => [[]],
    'an array with no longitude' => [['lat' => 34.7]],
]);

it('reads a coordinate outside its range or not finite as no point (#177)', function (mixed $stored): void {
    expect(MapPoint::fromStored($stored))->toBeNull();
})->with([
    'a latitude above 90' => [['lat' => 90.1, 'lng' => 0]],
    'a latitude below -90' => [['lat' => -90.1, 'lng' => 0]],
    'a longitude above 180' => [['lat' => 0, 'lng' => 180.1]],
    'a longitude below -180' => [['lat' => 0, 'lng' => -180.1]],
    'a longitude stored as the latitude' => [['lat' => -92.3, 'lng' => 134.7, 'zoom' => 17]],
    'a latitude of 340' => [['lat' => '340', 'lng' => '10']],
    'text with a latitude above 90' => ['91, 10'],
    'text with a longitude above 180' => ['10, 181'],
    'a latitude that is not a number' => [['lat' => NAN, 'lng' => 0]],
    'an infinite longitude' => [['lat' => 0, 'lng' => INF]],
]);

it('keeps a coordinate on the edge of its range', function (array $stored, array $expected): void {
    expect(MapPoint::fromStored($stored))->toBe($expected);
})->with([
    'the north pole' => [['lat' => 90, 'lng' => 0], ['lat' => 90.0, 'lng' => 0.0]],
    'the south pole' => [['lat' => -90, 'lng' => 0], ['lat' => -90.0, 'lng' => 0.0]],
    'the date line east' => [['lat' => 0, 'lng' => 180], ['lat' => 0.0, 'lng' => 180.0]],
    'the date line west' => [['lat' => 0, 'lng' => -180], ['lat' => 0.0, 'lng' => -180.0]],
]);
