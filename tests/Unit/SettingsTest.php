<?php

declare(strict_types=1);

use MaintenanceMode\Mode;
use MaintenanceMode\Settings;

it('falls back to safe defaults for anything that is not an array', function (mixed $raw) {
    $settings = Settings::fromArray($raw);

    expect($settings->enabled)->toBeFalse()
        ->and($settings->mode)->toBe(Mode::Maintenance)
        ->and($settings->page)->toBe(0)
        ->and($settings->retryAfter)->toBe(Settings::RETRY_DEFAULT)
        ->and($settings->indexComingSoon)->toBeFalse();
})->with([null, 'on', 1, true]);

it('reads the customizer values', function () {
    $settings = Settings::fromArray(['enabled' => '1', 'mode' => 'coming_soon', 'page' => '42', 'retry_after' => '7200', 'index' => true]);

    expect($settings->enabled)->toBeTrue()
        ->and($settings->mode)->toBe(Mode::ComingSoon)
        ->and($settings->page)->toBe(42)
        ->and($settings->retryAfter)->toBe(7200)
        ->and($settings->indexComingSoon)->toBeTrue();
});

it('rejects invalid values', function () {
    $settings = Settings::fromArray(['enabled' => 'maybe', 'mode' => 'closed', 'page' => '-3', 'retry_after' => 'soon', 'index' => []]);

    expect($settings->enabled)->toBeFalse()
        ->and($settings->mode)->toBe(Mode::Maintenance)
        ->and($settings->page)->toBe(0)
        ->and($settings->retryAfter)->toBe(Settings::RETRY_DEFAULT)
        ->and($settings->indexComingSoon)->toBeFalse();
});

it('keeps Retry-After between one minute and one week', function (mixed $in, int $out) {
    expect(Settings::fromArray(['retry_after' => $in])->retryAfter)->toBe($out);
})->with([[0, 60], [59, 60], [60, 60], [604800, 604800], [9999999, 604800]]);

it('hides the header and footer unless the owner keeps them', function () {
    expect(Settings::fromArray([])->showChrome)->toBeFalse()
        ->and(Settings::fromArray(['show_chrome' => true])->showChrome)->toBeTrue();
});

it('has theme defaults that validate to the same settings as nothing stored', function () {
    expect(Settings::fromArray(Settings::defaults()))->toEqual(Settings::fromArray(null));
});
