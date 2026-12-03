Written against v0.2.0.

Another add-on, such as a clinical locations add-on, needs a facility's address or parking without reimplementing the structure walk.

## Steps

1. Require this add-on in the other add-on's `composer.json`. The dependency runs one way: this add-on never requires the other.
2. Type-hint the interface you need, and let the container supply it:

   ```php
   use UAMSWeb\Aether\Campus\Contracts\ResolvesFacilityAddress;
   use UAMSWeb\Aether\Campus\Contracts\ResolvesFacilityParking;

   public function __construct(
       private ResolvesFacilityAddress $address,
       private ResolvesFacilityParking $parking,
   ) {}
   ```

3. Pass the facility entry to a method:

   ```php
   $street = $this->address->resolveStreetAddress($facility);
   $lot = $this->parking->resolveParkingFacilityName($facility);
   ```

4. Handle `null`. Every address method returns `?string`, and a method returns `null` when nothing in the entry or its ancestors provides a value.

**Note:** the parking methods also accept a `clinical_locations` entry. This add-on reads that collection by handle only, so it works when the collection is absent.

## Reference

- [Interfaces](Interfaces.md): every method, its argument and its return type.
- [Computed values](Computed-values.md): the same answers as computed fields, for templates.
