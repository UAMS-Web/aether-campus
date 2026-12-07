<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use UAMSWeb\Aether\Campus\Services\FacilityInheritedParkingService;
use UAMSWeb\Aether\Campus\Support\AncestorIds;

/**
 * Structural rules the add-on's code keeps after the change that set them.
 *
 * Each kind of name the rules list (a function, a facade class) has a control
 * naming a class known to use one, so a matcher that sees nothing of that kind
 * fails its control instead of letting the rules pass. `arch()` is static and
 * reads direct references only: a name built in a string, or reached by
 * dynamic dispatch, is not seen. A class name counts only when the autoloader
 * maps its namespace, which is why no rule here names the host's `App\`
 * namespace: the autoloader maps nothing to it in this package, so such a rule
 * could not fail. The test namespace shares the add-on's prefix, so each
 * rule ignores it.
 *
 * @command  vendor/bin/pest tests/Unit/ArchitectureTest.php
 */
arch('the add-on leaves no debugging or process-ending calls')
    ->expect('UAMSWeb\Aether\Campus')
    ->not->toUse(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'var_export', 'die', 'exit', 'eval'])
    ->ignoring('UAMSWeb\Aether\Campus\Tests');

arch('the add-on makes no network calls and writes no files')
    ->expect('UAMSWeb\Aether\Campus')
    ->not->toUse([
        'curl_init',
        'curl_exec',
        'fsockopen',
        'stream_socket_client',
        'file_get_contents',
        'file_put_contents',
        'fopen',
        Http::class,
        File::class,
        Storage::class,
    ])
    ->ignoring('UAMSWeb\Aether\Campus\Tests');

// Controls: the matcher sees a function call and a facade class where each is used
arch('the checks see a function call where one is made')
    ->expect(FacilityInheritedParkingService::class)
    ->toUse('trim');

arch('the checks see a facade class where one is used')
    ->expect(AncestorIds::class)
    ->toUse(Log::class);
