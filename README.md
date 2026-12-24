# Aether Campus

Facilities, buildings and parking for UAMS Statamic sites, with address and parking resolvers. The add-on is part of the Aether ecosystem and lives under the `UAMSWeb\Aether\Campus` namespace.

## What it provides

- The `points_of_interest` collection's five blueprints (`building`, `building_complex`, `building_division`, `parking_division`, `parking_facility`), served as `collections.points_of_interest.<blueprint>` with every handle unchanged.
- A sixth `points_of_interest` blueprint, `point_of_interest`, for places that are not buildings (a clinic entrance, a pharmacy, a lobby desk, an accessible restroom, a bus stop), and the `point_of_interest_categories` taxonomy that groups them. Both handles are stable: stored entries and terms refer to them. The add-on creates the taxonomy when the host has none and its taxonomy directory is writable; otherwise the host adds `content/taxonomies/point_of_interest_categories.yaml` itself.
- An `entrances` grid on the `building` blueprint: each entrance has a name, a map point, a main-entrance flag, step-free access, an automatic door, how the door opens, an hours note and an arrival description. Step-free access and the automatic door each store `yes`, `no` or `unknown`; `unknown` is its own value and is never read as accessible. The grid sits on the building rather than in `point_of_interest` entries so the entrances travel with the building and every existing handle stays unchanged.
- A `pedestrian_exits` grid on the `parking_facility` and `parking_division` blueprints: where people leave on foot, each with a name, a map point, step-free access and an automatic door (`yes`, `no` or `unknown`). The entry's own `map` stays where vehicles enter.
- Computed values on `points_of_interest`: the resolved street address, the resolved parking values, the resolved coordinate of a point of interest (`resolved_coordinate`, `resolved_coordinate_source`), a building's entrances (`resolved_entrances`, `resolved_main_entrance_coordinate`), a parking entry's pedestrian exits (`resolved_pedestrian_exits`), and the reverse references (`areas_served_for_parking`, `contained_locations`).
- The `{{ campus:entrances building="<entry id>" step_free="true" }}` tag, which lists a building's entrances for templates and other add-ons, step-free first.
- Two interfaces for other add-ons, bound in the container:
  - `UAMSWeb\Aether\Campus\Contracts\ResolvesFacilityAddress`: `resolveStreetAddress`, `resolveCity`, `resolveState` and `resolvePostalCode`, each taking an `Entry` and returning `?string`.
  - `UAMSWeb\Aether\Campus\Contracts\ResolvesFacilityParking`: `resolveParkingFacility` (`?Entry`), `resolveParkingFacilityName` (`?string`), `resolveParkingInstructions` and `resolveDirectionsFromParking` (`mixed`), and `resolveParkingFree` and `resolveParkingValidated` (`?bool`).

The add-on reaches the `clinical_locations` collection by handle only and works without it.

## Renaming the collection from `facilities`

The collection was `facilities` and is now `points_of_interest`, because it holds more than facilities. Rename it in the host in one change: move the collection definition and its entry files to the new handle, and keep every entry ID, so references by ID keep resolving. Also move any `entries` field of the host's own that lists `facilities` as a collection.

For one release the old handle keeps working so a host can migrate on its own schedule. With `legacy_handle_fallback` on (the default in `config/aether-campus.php`), the blueprints are served under `collections.facilities` as well, and every computed value is registered on both collections. The fallback does not cover the `entries` fields inside the add-on's blueprints: they list `points_of_interest`, so on a host that still has only a `facilities` collection their pickers list nothing until the collection is renamed. Set the option to `false` once the host is migrated; the option is removed in the release after.

## Companion add-on

[`uams-web/aether-campus-wayfinding`](https://github.com/UAMS-Web/aether-campus-wayfinding) builds a campus map, a place directory and routes on the buildings and parking stored here. It requires this add-on; this add-on does not require it, and nothing here assumes it is installed. Buildings, addresses, parking, building entrances and the point-of-interest blueprint live here. The map, the place directory and routes live in the wayfinding add-on. Composer lists it under `suggest`.

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later
- A host that carries the `statamic-blueprint-namespace-slash` patch from `uams-web/patches-statamic-cms`: without it, a collection that lists its blueprints from an added namespace fails with "Undefined array key 0".

## Installation

Check the [requirements](#requirements) first, then:

```bash
composer require uams-web/aether-campus
```

The service provider is discovered through `extra.laravel.providers`. To publish the configuration file:

```bash
php artisan vendor:publish --tag=aether-campus-config
```

## License

MIT. See [`LICENSE`](LICENSE).

## Development

Developing against a host application is covered in [the development guide](docs/DEVELOPMENT.md), and the Packagist and Marketplace steps in [the submission checklist](docs/SUBMISSION.md). The gate is `composer ci`; `AGENTS.md` lists the commands.

Decisions are recorded in [`docs/DECISIONS.md`](docs/DECISIONS.md).
