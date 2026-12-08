Written against v0.2.2.

A building should show where visitors park, and one of its wings should show different instructions from the rest of the building.

## Steps

1. Create the parking entity. Add an entry with the `Parking Facility` blueprint (or `Parking Area` for a division of one), and fill in its title, whether parking is free or validated, its parking instructions and its directions from parking. Publish it.
2. Link the building. On the `Building` entry, turn on `parking_query` and pick the parking entity in `parking_facility`. Save and publish.
3. Read the result. On the building, `resolved_parking_facility` is the parking entity's id, and `resolved_parking_instructions` and `resolved_directions_from_parking` are the entity's own text. `resolved_parking_free` and `resolved_parking_validated` come from the entity's flags.
4. Let a wing inherit. A `Building Division` under the building resolves to the same parking entity with no further setup, because the wing walks up to its parent building.
5. Override on one wing. On the wing, turn the matching toggle off and fill in the field: `parking_facility_inherit_query` for another parking entity, `parking_instructions_inherit_query` for its own instructions, or `directions_from_parking_inherit_query` for its own directions. Each toggle overrides only its own field.

**Note:** an overridden instructions or directions value is returned even when no parking entity resolves. Check that `resolved_parking_facility` is not null before showing either one.

**Note:** turning `parking_query` off on a building gives it no parking facility, whatever `parking_facility` holds.

## Reference

- [Computed values](Computed-values.md): the six parking values and how each one resolves.
- [Blueprints](Blueprints.md): the toggles and fields used above.
