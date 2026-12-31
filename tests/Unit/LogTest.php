<?php

declare(strict_types=1);

use MaintenanceMode\Log;

beforeEach(function () {
    $this->dir = sys_get_temp_dir() . '/mm-log-' . bin2hex(random_bytes(4));
    mkdir($this->dir);
    $this->before = ini_set('error_log', $this->dir . '/php.log');
    // What was written, without the time PHP puts in front of each line.
    $this->lines = fn(): array => array_map(
        static fn(string $line): string => (string) preg_replace('/^\[[^\]]+\] /', '', $line),
        is_file($this->dir . '/php.log') ? (file($this->dir . '/php.log', FILE_IGNORE_NEW_LINES) ?: []) : [],
    );
});
afterEach(function () {
    ini_set('error_log', (string) $this->before);
    array_map('unlink', glob($this->dir . '/*') ?: []);
    rmdir($this->dir);
});

it('writes one JSON line: the plugin, the level, the event, then its fields', function () {
    Log::write('WARN', 'page_unavailable', ['page' => 7, 'url' => 'https://example.test/a']);

    expect(($this->lines)())->toBe(['{"plugin":"maintenancemode","level":"WARN","event":"page_unavailable","page":7,"url":"https://example.test/a"}']);
});

it('writes a throttled event at most once per window', function () {
    expect(Log::throttled($this->dir, 3600, 'WARN', 'page_unavailable', [], 1000))->toBeTrue()
        ->and(Log::throttled($this->dir, 3600, 'WARN', 'page_unavailable', [], 2000))->toBeFalse()
        ->and(Log::throttled($this->dir, 3600, 'WARN', 'page_unavailable', [], 4601))->toBeTrue();

    $lines = ($this->lines)();
    expect($lines)->toHaveCount(2)->and($lines[0])->toContain('"event":"page_unavailable"');
});

it('opens the window again exactly when it ends, whatever the clock says', function () {
    $start = 1_800_000_000; // a real time: far more than the window itself

    expect(Log::throttled($this->dir, 3600, 'WARN', 'page_unavailable', [], $start))->toBeTrue()
        ->and(Log::throttled($this->dir, 3600, 'WARN', 'page_unavailable', [], $start + 3599))->toBeFalse()
        ->and(Log::throttled($this->dir, 3600, 'WARN', 'page_unavailable', [], $start + 3600))->toBeTrue();
});

it('keeps one marker per event in the folder it is given, named with plain letters only', function () {
    Log::throttled($this->dir . '/', 3600, 'WARN', 'page/../un_available 2', [], 1000);
    Log::throttled($this->dir, 3600, 'WARN', 'other', [], 1000);

    expect(array_map(basename(...), glob($this->dir . '/*') ?: []))
        ->toBe(['php.log', 'yoolab-maintenance-other.log-marker', 'yoolab-maintenance-pageun_available2.log-marker']);
});
