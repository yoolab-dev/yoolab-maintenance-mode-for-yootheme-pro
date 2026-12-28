<?php

declare(strict_types=1);

use MaintenanceMode\AllowList;
use MaintenanceMode\Channel;
use MaintenanceMode\Mode;
use MaintenanceMode\Outcome;
use MaintenanceMode\Policy;
use MaintenanceMode\Request;
use MaintenanceMode\Settings;

function maintenance(): Settings
{
    return new Settings(enabled: true, mode: Mode::Maintenance, page: 7, retryAfter: 1800);
}

function comingSoon(bool $index = false): Settings
{
    return new Settings(enabled: true, mode: Mode::ComingSoon, page: 7, indexComingSoon: $index);
}

function decideWp(Request $request, ?Settings $settings = null, bool $active = true, bool $bypass = false, bool $page = true)
{
    return Policy::decide($settings ?? maintenance(), $request, $active, $bypass, $page, AllowList::wordpress());
}

it('leaves the site alone while the mode is off', function () {
    expect(decideWp(new Request(Channel::Page), active: false)->outcome)->toBe(Outcome::Pass);
});

it('lets people with the bypass see the real site, API included', function (Channel $channel) {
    expect(decideWp(new Request($channel), bypass: true)->outcome)->toBe(Outcome::Pass);
})->with([Channel::Page, Channel::Api]);

it('never touches the administrator, sign-in, robots.txt or favicon', function (Channel $channel) {
    expect(decideWp(new Request($channel))->outcome)->toBe(Outcome::Pass);
})->with([Channel::Admin, Channel::Login, Channel::Asset]);

it('serves the page with 503, Retry-After and noindex in maintenance mode', function () {
    $decision = decideWp(new Request(Channel::Page));

    expect($decision->outcome)->toBe(Outcome::ServePage)
        ->and($decision->status)->toBe(503)
        ->and($decision->headers)->toBe(['Retry-After' => '1800'])
        ->and($decision->noindex)->toBeTrue();
});

it('serves the page with 200 and no Retry-After in coming-soon mode', function () {
    $decision = decideWp(new Request(Channel::Page, home: true), comingSoon());

    expect($decision->outcome)->toBe(Outcome::ServePage)
        ->and($decision->status)->toBe(200)
        ->and($decision->headers)->toBe([])
        ->and($decision->noindex)->toBeTrue();
});

it('lets only the home address be indexed, and only when the owner allows it', function (bool $index, bool $home, bool $noindex) {
    expect(decideWp(new Request(Channel::Page, home: $home), comingSoon($index))->noindex)->toBe($noindex);
})->with([
    'allowed, home' => [true, true, false],
    'allowed, other address' => [true, false, true],
    'not allowed, home' => [false, true, true],
]);

it('refuses API requests with 503 and no content', function (Settings $settings, array $headers) {
    $decision = decideWp(new Request(Channel::Api, ['rest_route' => '/wp/v2/posts']), $settings);

    expect($decision->outcome)->toBe(Outcome::Refuse)
        ->and($decision->status)->toBe(503)
        ->and($decision->headers)->toBe($headers);
})->with([
    'maintenance' => [fn() => maintenance(), ['Retry-After' => '1800']],
    'coming soon' => [fn() => comingSoon(), []],
]);

it('keeps YOOtheme routes working on WordPress (Newsletter element, Bridged Forms, images)', function () {
    expect(decideWp(new Request(Channel::Api, ['action' => 'yootheme']))->outcome)->toBe(Outcome::Pass)
        ->and(decideWp(new Request(Channel::Api, ['action' => 'yootheme_other']))->outcome)->toBe(Outcome::Refuse)
        ->and(decideWp(new Request(Channel::Api, ['action' => 'heartbeat']))->outcome)->toBe(Outcome::Refuse);
});

it('keeps YOOtheme front-end routes working on WordPress', function () {
    expect(decideWp(new Request(Channel::Page, ['yootheme' => 'theme/newsletter/subscribe']))->outcome)->toBe(Outcome::Pass);
});

it('keeps WooCommerce payment notifications working, or paid orders would be lost', function () {
    expect(decideWp(new Request(Channel::Page, ['wc-api' => 'wc_stripe']))->outcome)->toBe(Outcome::Pass)
        ->and(decideWp(new Request(Channel::Page, ['wc-api' => '']))->outcome)->toBe(Outcome::ServePage);
});

it('keeps YOOtheme routes working on Joomla, where they go through com_ajax', function () {
    $joomla = fn(array $params) => Policy::decide(maintenance(), new Request(Channel::Api, $params), true, false, true, AllowList::joomla());

    expect($joomla(['option' => 'com_ajax', 'p' => 'theme/image'])->outcome)->toBe(Outcome::Pass)
        ->and($joomla(['option' => 'com_ajax', 'plugin' => 'other', 'group' => 'system'])->outcome)->toBe(Outcome::Refuse);
});

it('stays online when the chosen page is missing (fail open)', function (Channel $channel) {
    $decision = decideWp(new Request($channel), page: false);

    expect($decision->outcome)->toBe(Outcome::Pass)->and($decision->why)->toBe('page_unavailable');
})->with([Channel::Page, Channel::Api]);

it('shows a preview to people with the bypass, even while the mode is off', function () {
    $decision = decideWp(new Request(Channel::Page, preview: true), active: false, bypass: true);

    expect($decision->outcome)->toBe(Outcome::ServePage)
        ->and($decision->status)->toBe(200)
        ->and($decision->noindex)->toBeTrue()
        ->and($decision->why)->toBe('preview');
});

it('ignores the preview parameter without the bypass, or without a page', function () {
    expect(decideWp(new Request(Channel::Page, preview: true), active: false)->outcome)->toBe(Outcome::Pass)
        ->and(decideWp(new Request(Channel::Page, preview: true), bypass: true, page: false)->outcome)->toBe(Outcome::Pass)
        ->and(decideWp(new Request(Channel::Page, preview: true))->why)->toBe('maintenance');
});
