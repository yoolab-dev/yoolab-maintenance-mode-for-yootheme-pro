<?php

declare(strict_types=1);

// The WordPress package asks for the latest stable WordPress of the day of its release: look it up at every release
// (https://api.wordpress.org/core/version-check/1.7/), never copy it from the last one. WordPress reads the minimum
// from the plugin's header and refuses the package on an older site; bin/build.sh puts the same number into the update
// file, and tests/e2e/upgrade.sh proves the refusal on a real site one version below.

function wordpressHeader(string $name): string
{
    $entry = (string) file_get_contents(__DIR__ . '/../../build/wordpress/yoolab-maintenance-mode-for-yootheme-pro.php');

    return preg_match('/^ \* ' . preg_quote($name, '/') . ': *(.+)$/m', $entry, $found) === 1 ? trim($found[1]) : '';
}

it('asks for WordPress 7.2 and PHP 8.4 in the header that WordPress reads', function () {
    expect(wordpressHeader('Requires at least'))->toBe('7.2')
        ->and(wordpressHeader('Requires PHP'))->toBe('8.4');
});

it('says "tested up to" a WordPress that is not older than its minimum', function () {
    $build = (string) file_get_contents(__DIR__ . '/../../bin/build.sh');

    expect(preg_match('/^wp_tested="(\d+\.\d+)"/m', $build, $found))->toBe(1)
        ->and(version_compare($found[1], wordpressHeader('Requires at least'), '>='))->toBeTrue();
});

it('names the same minimum in the README', function () {
    expect((string) file_get_contents(__DIR__ . '/../../README.md'))
        ->toContain('| WordPress | ' . wordpressHeader('Requires at least') . ' |');
});
