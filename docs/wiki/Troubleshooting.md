One entry per symptom, as you meet it: the message or behavior, its cause, and the fix.

- [The points_of_interest collection fails with "Undefined array key 0"](#the-points_of_interest-collection-fails-with-undefined-array-key-0)
- [A wing shows parking instructions but no parking facility](#a-wing-shows-parking-instructions-but-no-parking-facility)
- [A building has no parking although parking_facility is set](#a-building-has-no-parking-although-parking_facility-is-set)
- [Contained locations is always empty](#contained-locations-is-always-empty)
- [An entries picker in a blueprint lists nothing](#an-entries-picker-in-a-blueprint-lists-nothing)
- [Fixed](#fixed)
  - [A place whose map point is stored as text has no coordinate](#a-place-whose-map-point-is-stored-as-text-has-no-coordinate)
  - [Saving a facility fails on the map field](#saving-a-facility-fails-on-the-map-field)

## The points_of_interest collection fails with "Undefined array key 0"

The Control Panel or a template fails while listing the `points_of_interest` collection's blueprints, with:

```text
Undefined array key 0
```

**Cause:** the add-on serves its blueprints from an added blueprint namespace, and Statamic fails when a collection lists its blueprints from an added namespace unless the host carries a patch for it.

**Fix:** install the `statamic-blueprint-namespace-slash` patch from `uams-web/patches-statamic-cms` in the host application, as the [README](https://github.com/UAMS-Web/aether-campus#requirements) requires, then clear the caches.

## A wing shows parking instructions but no parking facility

A `Building Division` returns `resolved_parking_instructions` text while `resolved_parking_facility` is `null`.

**Cause:** the wing's `parking_instructions_inherit_query` toggle is off, so its own instructions are returned whether or not a parking entity resolves. The parking entity is `null` because the parent building has `parking_query` off or no `parking_facility`, or because a reference cycle ended the walk.

**Fix:** link the building to a parking entity, or hide the instructions in the template when `resolved_parking_facility` is null.

## A building has no parking although parking_facility is set

`resolved_parking_facility` is `null` on a `Building` that names a parking entity.

**Cause:** the building's `parking_query` toggle is off. The field is read only while the toggle is on.

**Fix:** turn `parking_query` on and save the building. If it is already on, check that the parking entity exists and is the one you meant: a reference to a deleted entry resolves to `null`.

## Contained locations is always empty

`contained_locations` on a facility returns no entries.

**Cause:** the value lists published `clinical_locations` entries whose `facility` field names the facility. It is empty when the host has no `clinical_locations` collection, and draft locations are left out.

**Fix:** publish the locations and confirm each one's `facility` field points at this facility.

## An entries picker in a blueprint lists nothing

The `parking_facility` or `building` picker shows no entries, or a blueprint reports a missing collection.

**Cause:** the add-on's blueprints list the `points_of_interest` collection, and the host still has the collection under its old handle, `facilities`. The fallback keeps the blueprints and computed values working under the old handle, but it cannot change the collections a field lists.

**Fix:** rename the collection to `points_of_interest` in the host, keeping every entry ID, as the README's "Renaming the collection from `facilities`" section describes.

## Fixed

Problems fixed in a release stay here, with the release that fixed them, instead of being deleted.

### A place whose map point is stored as text has no coordinate

`resolved_coordinate` was `null`, and `resolved_coordinate_source` was `missing`, for a place whose `map` value was stored as `lat, lng` text. The points of buildings, entrances and pedestrian exits stored that way were left out too.

**Fixed in v0.8.0:** both forms are read. Upgrade to v0.8.0 or later; no entry needs to be saved again.

### Saving a facility fails on the map field

Saving a facility failed on the `map` field with:

```text
The value must be a string, not an array
```

**Fixed in v0.3.0:** the blueprints no longer apply a rule written for the old text field. Upgrade to v0.3.0 or later.
