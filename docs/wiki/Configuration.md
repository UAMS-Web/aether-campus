The one setting the add-on reads, and how to change it.

Statamic merges `config/aether-campus.php` under the `aether-campus` key. To change a value, publish the file with `php artisan vendor:publish --tag=aether-campus-config`, which copies it to `config/aether-campus.php` in the host, and edit the copy.

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `aether-campus.legacy_handle_fallback` | `true`, `false` | `true` | Keeps the collection working under its old handle, `facilities`, beside `points_of_interest`. |

## legacy_handle_fallback

The collection was `facilities` before v0.7.0. While the setting is `true`, the add-on serves its blueprints as `collections.facilities.<blueprint>` as well, and registers every [computed value](Computed-values.md) on both collections. `areas_served_for_parking` also searches both. Any value other than `true` turns the fallback off.

The fallback does not reach the `entries` fields inside the blueprints: they list `points_of_interest` only, so their pickers list nothing until the host renames the collection. See [An entries picker in a blueprint lists nothing](Troubleshooting.md#an-entries-picker-in-a-blueprint-lists-nothing).

Set it to `false` once the host has renamed the collection, as the README's [Renaming the collection from `facilities`](https://github.com/UAMS-Web/aether-campus#renaming-the-collection-from-facilities) section describes. The setting is temporary and is due to be removed in a later release.
