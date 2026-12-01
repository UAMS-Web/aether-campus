Written against v0.1.1.

One entry per symptom, as you meet it: the message or behavior, its cause, and the fix.

- [The facilities collection fails with "Undefined array key 0"](#the-facilities-collection-fails-with-undefined-array-key-0)
- [A wing shows parking instructions but no parking facility](#a-wing-shows-parking-instructions-but-no-parking-facility)
- [A building has no parking although parking_facility is set](#a-building-has-no-parking-although-parking_facility-is-set)
- [Contained locations is always empty](#contained-locations-is-always-empty)
- [Fixed](#fixed)

## The facilities collection fails with "Undefined array key 0"

The Control Panel or a template fails while listing the `facilities` collection's blueprints, with:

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

## Fixed

Problems fixed in a release stay here, with the release that fixed them, instead of being deleted. No problem has been fixed in a release yet.
