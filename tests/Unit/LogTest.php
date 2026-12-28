<?php

declare(strict_types=1);

use MaintenanceMode\Log;

it('writes a throttled event at most once per window', function () {
    $dir = sys_get_temp_dir() . '/mm-log-' . bin2hex(random_bytes(4));
    mkdir($dir);
    $log = ini_set('error_log', $dir . '/php.log');

    try {
        expect(Log::throttled($dir, 3600, 'WARN', 'page_unavailable', [], 1000))->toBeTrue()
            ->and(Log::throttled($dir, 3600, 'WARN', 'page_unavailable', [], 2000))->toBeFalse()
            ->and(Log::throttled($dir, 3600, 'WARN', 'page_unavailable', [], 4601))->toBeTrue();

        $lines = file($dir . '/php.log', FILE_IGNORE_NEW_LINES) ?: [];
        expect($lines)->toHaveCount(2)->and($lines[0])->toContain('"event":"page_unavailable"');
    } finally {
        ini_set('error_log', (string) $log);
        array_map('unlink', glob($dir . '/*') ?: []);
        rmdir($dir);
    }
});
