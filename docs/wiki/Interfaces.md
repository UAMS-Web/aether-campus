Two interfaces let another add-on read a facility's resolved address and parking without reaching into this add-on's services. Both are bound in the container, so a class asks for the interface and receives the implementation. The dependency runs one way: the other add-on requires this one, never the reverse.

## ResolvesFacilityAddress

`UAMSWeb\Aether\Campus\Contracts\ResolvesFacilityAddress`

| Method | Returns | Effect |
| --- | --- | --- |
| `resolveStreetAddress(Entry $entry)` | `?string` | The street address of the entry or its nearest ancestor that provides one. |
| `resolveCity(Entry $entry)` | `?string` | The city, resolved the same way. |
| `resolveState(Entry $entry)` | `?string` | The state, resolved the same way. |
| `resolvePostalCode(Entry $entry)` | `?string` | The ZIP code (`postal_code` in the `address` field), resolved the same way. A Parking Area with its own street address inherits only the first five digits of a ZIP+4. |

Only the street address is gated by a blueprint rule (the Parking Area toggle); the other three read their field on each entry and take the first non-blank value on the way up. Each returns `null` when nothing provides a value, or when the entry has no usable id to walk from.

## ResolvesFacilityParking

`UAMSWeb\Aether\Campus\Contracts\ResolvesFacilityParking`

| Method | Returns | Effect |
| --- | --- | --- |
| `resolveParkingFacility(Entry $entry)` | `?Entry` | The effective parking entity. |
| `resolveParkingFacilityName(Entry $entry)` | `?string` | The parking entity's title, or `null` when it is blank. |
| `resolveParkingInstructions(Entry $entry)` | `mixed` | The entry's own instructions when its inherit toggle is off, otherwise the parking entity's. |
| `resolveDirectionsFromParking(Entry $entry)` | `mixed` | The entry's own directions when its inherit toggle is off, otherwise the parking entity's. |
| `resolveParkingFree(Entry $entry)` | `?bool` | The parking entity's free flag, or `null`. |
| `resolveParkingValidated(Entry $entry)` | `?bool` | The parking entity's validated flag, or `null`. |

The rules behind each answer are the ones in [Computed values](Computed-values.md). The same methods accept a `clinical_locations` entry, which this add-on reads by handle only.

## Example

```php
use UAMSWeb\Aether\Campus\Contracts\ResolvesFacilityAddress;

final class LocationAddress
{
    public function __construct(private ResolvesFacilityAddress $address) {}

    public function line(\Statamic\Entries\Entry $facility): string
    {
        return (string) $this->address->resolveStreetAddress($facility);
    }
}
```
