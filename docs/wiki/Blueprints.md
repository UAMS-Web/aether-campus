The add-on serves five blueprints for the `points_of_interest` collection, as `collections.points_of_interest.<blueprint>`, with every handle unchanged so stored content keeps resolving. This page lists what each blueprint is for and the fields that decide how an address or parking value is inherited.

## The blueprints

| Blueprint (title) | Handle | Address | Parking |
| --- | --- | --- | --- |
| Building | `building` | Stores its own. | Links a parking entity behind `parking_query`. |
| Building Complex | `building_complex` | Stores its own. | None. |
| Building Division | `building_division` | None; inherits from its parent. | Inherits from its parent building, with per-field overrides. |
| Parking Facility | `parking_facility` | Stores its own. | Is a parking entity. |
| Parking Area | `parking_division` | Stores its own only while `streetaddress_query` is on. | Is a parking entity. |
| Point of Interest | `point_of_interest` | None. | None. |

A point of interest is a place people look for that is not a building: a clinic entrance, a pharmacy, a lobby desk, an accessible restroom, a bus stop. It stores a title, a short description, search keywords, one `category` term, an optional `building`, a `floor_label`, an optional `map` point and accessibility notes. Only the title and the category are required. It lives in the `points_of_interest` collection beside the other blueprints, so no collection is created. Its categories (Clinics, Services, Parking, Entrances, Restrooms, Transit are typical) are terms of the `point_of_interest_categories` taxonomy, whose term blueprint the add-on serves as `taxonomies.point_of_interest_categories::default`. The add-on creates the taxonomy when the host has none and its taxonomy directory is writable; on a read-only deployment the host adds `content/taxonomies/point_of_interest_categories.yaml` itself.

## Entrances

A building lists its entrances in an `entrances` grid. Each row stores a `label` (required), an `is_main` flag, a `map` point, `step_free` and `automatic_door` (each `yes`, `no` or `unknown`, starting at `unknown`), `opens_by` (`push`, `button` or `staff`), an `hours_note` and an `arrival_description`. A building with no rows validates and saves as before.

`unknown` is a stored value of its own. It means nobody has checked, and the add-on never reads it as accessible: a missing or unrecognized value also reads as `unknown`. The grid lives on the building, not in separate entries, so an entrance cannot outlive its building and the editor sees them together. The main entrance's point replaces the building's `map` point wherever a coordinate is looked up, and the building's `map` ("GPS Location of the Main Facility Entrance") remains the fallback when no main entrance has a point.

## Pedestrian exits

A parking facility and a parking area list where people leave on foot in a `pedestrian_exits` grid. Each row stores a `label` (required), a `map` point, and `step_free` and `automatic_door` (each `yes`, `no` or `unknown`, starting at `unknown`). An entry with no rows validates and saves as before.

The entry's own `map` keeps its meaning: it is where vehicles enter ("GPS Location of the Entrance to the Parking Facility" or "... Parking Area"), and its instructions now say so. The exits are separate rows because a walking route starts at an exit, not at the vehicle entrance. `unknown` is a stored value of its own and is never read as accessible, the same as for a building's entrances.

## Fields that drive inheritance

| Field | On | Effect |
| --- | --- | --- |
| `address` | Building, Building Complex, Parking Facility, Parking Area | The entry's own address, stored as `street_address`, `city`, `state_province_region` and `postal_code`. A Parking Area shows the street line only. A blank part counts as not provided. |
| `streetaddress_query` | Parking Area | When on, the area provides its own street address; when off, it inherits. |
| `parking_query` | Building | When on, the building links the parking entity named in `parking_facility`. |
| `parking_facility` | Building, Building Division | The parking entity to use. A division reads it only while `parking_facility_inherit_query` is off. |
| `parking_facility_inherit_query` | Building Division | Off means use the division's own `parking_facility`; otherwise inherit the parent building's. |
| `parking_instructions_inherit_query` | Building Division | Off means return the division's own `parking_instructions`; otherwise the parking entity's. |
| `directions_from_parking_inherit_query` | Building Division | Off means return the division's own `directions_from_parking`; otherwise the parking entity's. |
| `parking_instructions`, `directions_from_parking` | Parking Facility, Parking Area, Building Division | The text returned for the entry that holds it. |
| `parking_free_query`, `parking_validated_query` | Parking Facility, Parking Area | Booleans returned as `resolved_parking_free` and `resolved_parking_validated`. |

The blueprints carry more fields (schema.org subtypes, regions, a map, a photo and a business profile identifier) that the add-on does not read; they are there for the content the sites already hold.

## Reverse fields

`contained_locations` is carried on Building and Building Division, and `areas_served_for_parking` on Parking Facility and Parking Area. Both are computed, not stored: see [Computed values](Computed-values.md).
