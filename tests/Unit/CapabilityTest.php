<?php

declare(strict_types=1);

use MaintenanceMode\Wordpress\Capability;

require_once __DIR__ . '/../doubles/wordpress.php';

it('gives the bypass to the roles each site has, on one site or on the whole network', function (bool $network, array $granted) {
    $GLOBALS['mm_site'] = 1;
    $GLOBALS['mm_granted'] = [];
    Capability::grant($network);

    expect($GLOBALS['mm_granted'])->toBe(array_map(static fn(string $role): string => $role . ':' . Capability::NAME, $granted))
        ->and($GLOBALS['mm_site'])->toBe(1);
})->with([
    'one site' => [false, ['1:administrator']],
    'network' => [true, ['1:administrator', '2:administrator', '3:administrator', '3:editor']],
]);
