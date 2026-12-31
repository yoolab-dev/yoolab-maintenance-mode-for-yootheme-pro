<?php

declare(strict_types=1);

use MaintenanceMode\Decision;
use MaintenanceMode\Mode;
use MaintenanceMode\Outcome;
use MaintenanceMode\Settings;

// Each answer whole: what happens, the status, the headers, whether search engines are kept away, and the reason for the log.
it('answers each case with one whole decision', function () {
    $all = static fn(Decision $decision): array => [$decision->outcome, $decision->status, $decision->headers, $decision->noindex, $decision->why];
    $maintenance = new Settings(enabled: true, mode: Mode::Maintenance, page: 5, retryAfter: 1800);
    $soon = new Settings(enabled: true, mode: Mode::ComingSoon, page: 5, indexComingSoon: true);
    $hidden = new Settings(enabled: true, mode: Mode::ComingSoon, page: 5);

    expect($all(Decision::pass('bypass')))->toBe([Outcome::Pass, 200, [], false, 'bypass'])
        ->and($all(Decision::preview()))->toBe([Outcome::ServePage, 200, [], true, 'preview'])
        ->and($all(Decision::servePage($maintenance, true)))->toBe([Outcome::ServePage, 503, ['Retry-After' => '1800'], true, 'maintenance'])
        ->and($all(Decision::servePage($soon, true)))->toBe([Outcome::ServePage, 200, [], false, 'coming_soon'])
        ->and($all(Decision::servePage($soon, false)))->toBe([Outcome::ServePage, 200, [], true, 'coming_soon'])
        ->and($all(Decision::servePage($hidden, true)))->toBe([Outcome::ServePage, 200, [], true, 'coming_soon'])
        ->and($all(Decision::refuse($maintenance)))->toBe([Outcome::Refuse, 503, ['Retry-After' => '1800'], true, 'api_closed'])
        ->and($all(Decision::refuse($soon)))->toBe([Outcome::Refuse, 503, [], true, 'api_closed']);
});
