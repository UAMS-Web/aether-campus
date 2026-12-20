The add-on serves five blueprints for the `facilities` collection, as `collections.facilities.<blueprint>`, with every handle unchanged so stored content keeps resolving. This page lists what each blueprint is for and the fields that decide how an address or parking value is inherited.

## The blueprints

| Blueprint (title) | Handle | Address | Parking |
| --- | --- | --- | --- |
| Building | `building` | Stores its own. | Links a parking entity behind `parking_query`. |
| Building Complex | `building_complex` | Stores its own. | None. |
| Building Division | `building_division` | None; inherits from its parent. | Inherits from its parent building, with per-field overrides. |
| Parking Facility | `parking_facility` | Stores its own. | Is a parking entity. |
| Parking Area | `parking_division` | Stores its own only while `streetaddress_query` is on. | Is a parking entity. |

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
