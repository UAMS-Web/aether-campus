By the end of this page you will have a building with a street address and a wing inside it that shows the building's address without storing one of its own.

It assumes the add-on is installed (see [Installation (README)](https://github.com/UAMS-Web/aether-campus#installation)) in a Statamic site that has a `points_of_interest` collection and the host patch the README names.

## 1. Create a building

In the Control Panel, open the `points_of_interest` collection and add an entry with the `Building` blueprint. Give it a title, then fill in the **Address** field: street address, city, state and postal code. Save and publish it.

The entry now stores its own address, and its computed `resolved_street_address` equals the street address you typed.

## 2. Create a wing inside it

Add a second entry with the `Building Division` blueprint, and place it under the building in the collection's structure. A building division has no `address` field. Save and publish it.

## 3. Read the wing's address

In a template or a tinker session, read `resolved_street_address` on the wing. It returns the building's street address: the add-on found that the wing stores none, walked up the structure to its parent, and took the first address it found.

```antlers
{{ resolved_street_address }}
```

**Note:** the walk starts at the entry itself and stops at the nearest entry that provides a non-blank value. If the building sits inside a complex that has an address too, the wing still shows the building's address, because the building is nearer.

## 4. Change the building and read again

Edit the building's street address and save. Read the wing again: it shows the new address. Nothing was copied to the wing, so there is nothing to keep in step.

## Go further

- [Giving a building parking](Giving-a-building-parking.md): parking resolves the same way, with toggles that let a wing override what it inherits.
- [Computed values](Computed-values.md): every value the add-on computes, and the rule behind each.
