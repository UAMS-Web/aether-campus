The add-on registers computed values on the `points_of_interest` collection. A computed value is read like a field, is never stored, and is worked out when the entry is read, so it follows whatever the entry and its structure hold at that moment. The two groups below differ in where they look: the address and parking values walk up the structure, and the reverse values search other entries.

## Address

| Handle | Returns | Effect |
| --- | --- | --- |
| `resolved_street_address` | `?string` | The street address of the entry, or of the nearest ancestor that provides one. |

The street address is gated by blueprint. A `Building`, `Building Complex` or `Parking Facility` provides its own street line in its `address` field. A `Parking Area` provides its own only while `streetaddress_query` is on, and otherwise inherits. A `Building Division` has no `address` field and always inherits. A blank or whitespace-only value counts as not provided, and the value is `null` when no ancestor provides one.

The city, state and ZIP code resolve the same way without the toggle, but they are not computed values: read them through [`resolveCity`, `resolveState` and `resolvePostalCode`](Interfaces.md).

## Parking

| Handle | Returns | Effect |
| --- | --- | --- |
| `resolved_parking_facility` | id or `null` | The id of the effective parking entity. |
| `resolved_parking_facility_name` | `?string` | The effective parking entity's title, or `null` when it is blank. |
| `resolved_parking_instructions` | `mixed` | The entry's own instructions when its inherit toggle is off, otherwise the parking entity's. |
| `resolved_directions_from_parking` | `mixed` | The entry's own directions when its inherit toggle is off, otherwise the parking entity's. |
| `resolved_parking_free` | `?bool` | The parking entity's `parking_free_query`, or `null` when no entity resolves or the stored value is not a boolean. |
| `resolved_parking_validated` | `?bool` | The parking entity's `parking_validated_query`, with the same rule. |

The effective parking entity is found by blueprint:

- A `Parking Facility` and a `Parking Area` are their own parking entity.
- A `Building` links one only while `parking_query` is on, through `parking_facility`.
- A `Building Division` takes its parent building's parking entity, unless `parking_facility_inherit_query` is off, in which case it uses its own `parking_facility`.
- A `Building Complex` has no parking and resolves to `null`.

A reference cycle in the chain ends the walk with `null` instead of looping.

An overridden instructions or directions value is returned even when no parking entity resolves, so gate their output on a non-null `resolved_parking_facility`.

## Points of interest

| Handle | Returns | Effect |
| --- | --- | --- |
| `resolved_coordinate` | `?array` | The `lat`, `lng` and, when stored, `zoom` of the place: its own `map` point, otherwise the `map` point of its building (the main entrance). |
| `resolved_coordinate_source` | `?string` | `own`, `building` or `missing`. |

Both are `null` on every entry that is not a `point_of_interest`. A point counts only when it has a numeric `lat` from -90 to 90 and `lng` from -180 to 180 (the ranges are newer than v0.8.0, and a value outside them is no point), stored as the map field stores them or, since v0.8.0, as `lat, lng` text such as `34.7492, -92.3198`. The same rule holds for the points of entrances and pedestrian exits. A place with neither its own point nor a building with one resolves to no coordinate and the source `missing`, which the Control Panel shows in the read-only Computed tab so an editor can fix it.

## Entrances

| Handle | Returns | Effect |
| --- | --- | --- |
| `resolved_entrances` | `?array` | The building's entrances, each as `id`, `label`, `is_main`, `step_free`, `automatic_door`, `opens_by`, `hours_note`, `arrival_description` and `map`. |
| `resolved_main_entrance_coordinate` | `?array` | The `lat`, `lng` and, when stored, `zoom` of the first entrance flagged main that has a point, otherwise of the building's own `map`. |

Both are `null` on every entry that is not a `building`; a building with no entrances gives an empty list. The list is ordered on read: step-free entrances first, then unknown, then not step-free, with main entrances ahead of the rest of each group and the stored order kept within a tie. `step_free` and `automatic_door` are `yes`, `no` or `unknown`, and a missing or unrecognized stored value reads as `unknown`.

The `campus:entrances` tag returns the same list for one building:

```antlers
{{ campus:entrances building="{id}" step_free="true" }}
  {{ label }}{{ if is_main }} (main){{ /if }}
{{ /campus:entrances }}
```

`building` is the building's entry id. `step_free` takes `true` or `yes`, `false` or `no`, and `unknown`; `unknown` matches only entrances recorded as unknown, never step-free ones. Leave it out to list every entrance. A building with no entrances, an id that finds nothing and an entry that is not a building all give an empty result. A `step_free` value that is not recognized also gives an empty result and logs a warning, so a typo cannot show every entrance as step-free.

## Pedestrian exits

| Handle | Returns | Effect |
| --- | --- | --- |
| `resolved_pedestrian_exits` | `?array` | The parking facility's or parking area's exits, each as `id`, `label`, `step_free`, `automatic_door` and `map`. |

It is `null` on every entry that is not a `parking_facility` or a `parking_division`; an entry with no exits gives an empty list. The list is ordered on read: step-free exits first, then unknown, then not step-free, with the stored order kept within a group. Values and defaults follow the building entrances above: `step_free` and `automatic_door` are `yes`, `no` or `unknown`, and a missing or unrecognized stored value reads as `unknown`. The entry's own point stays the vehicle entrance and is not added to the list.

## Reverse references

| Handle | Returns | Effect |
| --- | --- | --- |
| `areas_served_for_parking` | entries | Published `clinical_locations` and `points_of_interest` entries whose `parking_facility` names this facility directly. |
| `contained_locations` | entries | Published `clinical_locations` entries whose `facility` field names this facility. |
| `coterminous_location` | entry or `null` | The published `clinical_locations` entry whose `coterminous_facility` field names this building: the clinical location that is the same place as the building. |

`areas_served_for_parking` counts direct references only: an entry that merely inherits parking from another facility is not listed. Draft entries are left out of all three. When the `clinical_locations` collection does not exist, `contained_locations` is empty.

`coterminous_location` is `null` when no published location names the building, and when the host has no `clinical_locations` collection. A location that names the building only in `coterminous_facility` is not in `contained_locations`, which reads `facility` alone. When two published locations name the same building, one entry is still returned, and it is the same one on every read: the location whose title sorts first, ignoring case, with the lower entry id winning a tie. Nothing is stored on the building.

A computed value is registered on the whole `points_of_interest` collection, so it exists on an entry of any blueprint, but it returns a useful answer only where the blueprint carries the fields it reads.
