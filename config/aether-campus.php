<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Add-on configuration
|--------------------------------------------------------------------------
|
| Statamic merges this file into the application's config under the add-on's
| handle (the package name without its vendor: `aether-campus`), so
| `config('aether-campus.some_key')` reads it. The host publishes it
| to its own `config/` directory with:
|
|     php artisan vendor:publish --tag=aether-campus-config
|
| Rename this file to `config/<handle>.php` when the package is renamed. Delete
| it, and the config test in `tests/Integration/ServiceProviderTest.php`, if the
| add-on has no settings.
|
| Give every setting a comment saying what it does and which values it takes,
| and a default that is safe to leave unset.
|
*/

return [

    // Keep serving the collection under its old handle, `facilities`, beside `points_of_interest`: the
    // blueprints, and every computed value. Takes true or false. On for one release so a host can rename
    // its collection on its own schedule; set it to false once the host has renamed it, and expect the
    // option to go in the release after.
    'legacy_handle_fallback' => true,

];
