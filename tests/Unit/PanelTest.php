<?php

declare(strict_types=1);

use MaintenanceMode\Listener\CustomizerPanel;
use MaintenanceMode\Listener\SaveListener;
use MaintenanceMode\Mode;
use MaintenanceMode\Settings;

it('offers the on/off switch on WordPress only', function () {
    $wordpress = CustomizerPanel::fields('wordpress', [], 'https://example.test/?p=1');
    $joomla = CustomizerPanel::fields('joomla', [], 'https://example.test/');

    expect($wordpress)->toHaveKey('yoolab_maintenance.enabled')
        ->and($joomla)->not->toHaveKey('yoolab_maintenance.enabled')
        ->and($joomla['_yoolab_maintenance_switch']['description'])->toContain('Site Offline');
});

it('stores every field under the yoolab_maintenance key that Settings reads', function () {
    $keys = array_keys(CustomizerPanel::fields('wordpress', [], 'x'));
    $settingKeys = array_map(fn(string $k) => 'yoolab_maintenance.' . $k, array_keys(Settings::defaults()));

    expect($keys)->toEqualCanonicalizing($settingKeys);
});

it('lists pages by title with their id, keeping equal titles apart', function () {
    $options = CustomizerPanel::fields('wordpress', [4 => 'Soon', 9 => 'Soon', 12 => ''], 'x')['yoolab_maintenance.page']['options'];

    expect($options)->toBe(['— Choose a page —' => '', 'Soon (#4)' => '4', 'Soon (#9)' => '9', '(no title) (#12)' => '12']);
});

it('calls the empty choice an article on Joomla', function () {
    $options = CustomizerPanel::fields('joomla', [1 => 'Soon'], 'x')['yoolab_maintenance.page']['options'];

    expect(array_key_first($options))->toBe('— Choose an article —');
});

it('escapes the preview link', function () {
    $description = CustomizerPanel::fields('wordpress', [], 'https://example.test/?a=1&b="x"')['yoolab_maintenance.page']['description'];

    expect($description)->toContain('href="https://example.test/?a=1&amp;b=&quot;x&quot;"');
});

// The whole panel, word for word: every control has a label, a kind and a help text, and the two controls that depend on
// the mode say when they show. A screen reader reads these texts, so a lost label is a control without a name.
it('describes every control of the panel, on WordPress and on Joomla', function () {
    $url = 'https://example.test/?a=1&b=2';
    $wordpress = [
        'yoolab_maintenance.enabled' => [
            'label' => 'Status',
            'type' => 'checkbox',
            'text' => 'Close the site to visitors',
            'description' => 'Visitors get the page below at every address. People with the bypass permission keep seeing the real site.',
        ],
        'yoolab_maintenance.mode' => [
            'label' => 'Mode',
            'type' => 'select',
            'attrs' => ['aria-label' => 'Mode'],
            'options' => [
                'Maintenance (site paused, HTTP 503)' => 'maintenance',
                'Coming soon (not launched yet, HTTP 200)' => 'coming_soon',
            ],
            'description' => 'Maintenance tells search engines to come back later. Use coming soon for a site that is not launched yet: a long maintenance pause makes search engines drop pages.',
        ],
        'yoolab_maintenance.page' => [
            'label' => 'Page',
            'type' => 'select',
            'attrs' => ['aria-label' => 'Page'],
            'options' => [
                '— Choose a page —' => '',
                'Soon (#4)' => '4',
            ],
            'description' => 'Design it with the YOOtheme builder. It may stay private: it is shown only through this mode. <a href="https://example.test/?a=1&amp;b=2" target="_blank" rel="noopener">Preview as visitors see it</a> (save first).',
        ],
        'yoolab_maintenance.retry_after' => [
            'label' => 'Expected return',
            'type' => 'select',
            'attrs' => ['aria-label' => 'Expected return'],
            'options' => [
                '15 minutes' => '900',
                '1 hour' => '3600',
                '6 hours' => '21600',
                '1 day' => '86400',
                '1 week' => '604800',
            ],
            'description' => 'Sent to search engines as Retry-After.',
            'show' => 'yoolab_maintenance.mode !== \'coming_soon\'',
        ],
        'yoolab_maintenance.index' => [
            'label' => 'Search engines',
            'type' => 'checkbox',
            'text' => 'Let search engines index the home page',
            'description' => 'Other addresses show the same page and stay out of search results.',
            'show' => 'yoolab_maintenance.mode === \'coming_soon\'',
        ],
        'yoolab_maintenance.show_chrome' => [
            'label' => 'Layout',
            'type' => 'checkbox',
            'text' => 'Show the header and footer',
            'description' => 'Hidden by default, together with the top, bottom and sidebar positions, so visitors see no menu, title or link of the closed site.',
        ],
    ];
    $joomla = [
        '_yoolab_maintenance_switch' => [
            'type' => 'description',
            'description' => 'Turn the mode on and off with Joomla\'s own switch: System → Global Configuration → Site Offline. Settings of the default site style apply.',
        ],
        'yoolab_maintenance.page' => [
            'label' => 'Article',
            'type' => 'select',
            'attrs' => ['aria-label' => 'Article'],
            'options' => [
                '— Choose an article —' => '',
                'Soon (#4)' => '4',
            ],
            'description' => 'A published article designed with the YOOtheme builder. <a href="https://example.test/?a=1&amp;b=2" target="_blank" rel="noopener">Preview as visitors see it</a> (save first).',
        ],
    ] + $wordpress;
    unset($joomla['yoolab_maintenance.enabled']);

    expect(CustomizerPanel::fields('wordpress', [4 => 'Soon'], $url))->toBe($wordpress);
    // Joomla has its own switch, so the first field explains where it is; the page is an article there.
    $onJoomla = CustomizerPanel::fields('joomla', [4 => 'Soon'], $url);
    expect(array_keys($onJoomla))->toBe(['_yoolab_maintenance_switch', 'yoolab_maintenance.mode', 'yoolab_maintenance.page', 'yoolab_maintenance.retry_after', 'yoolab_maintenance.index', 'yoolab_maintenance.show_chrome']);
    foreach ($onJoomla as $name => $field) {
        expect($field)->toBe($joomla[$name], $name);
    }
});

it('names every select for screen readers, with the label written above it', function (string $cms) {
    // YOOtheme gives a checkbox its text as a name and a select none: without this a screen reader says only "combo box".
    $selects = array_filter(CustomizerPanel::fields($cms, [4 => 'Soon'], 'https://example.test/'), static fn(array $field): bool => $field['type'] === 'select');

    expect($selects)->toHaveCount(3);
    foreach ($selects as $field) {
        expect($field['attrs'] ?? null)->toBe(['aria-label' => $field['label']]);
    }
})->with(['wordpress', 'joomla']);

it('offers only modes and durations that Settings accepts', function () {
    $fields = CustomizerPanel::fields('wordpress', [], 'x');

    foreach ($fields['yoolab_maintenance.mode']['options'] as $value) {
        expect(Mode::tryFrom($value))->not->toBeNull();
    }
    foreach ($fields['yoolab_maintenance.retry_after']['options'] as $value) {
        expect(Settings::fromArray(['retry_after' => $value])->retryAfter)->toBe((int) $value);
    }
});

it('detects a change only when the validated settings differ', function (mixed $before, mixed $after, bool $changed) {
    expect(SaveListener::changed($before, $after))->toBe($changed);
})->with([
    'nothing stored, nothing saved' => [null, null, false],
    'defaults saved for the first time' => [null, Settings::defaults(), false],
    'switched on' => [['enabled' => false], ['enabled' => true], true],
    'page string vs int' => [['page' => 4], ['page' => '4'], false],
    'mode changed' => [['mode' => 'maintenance'], ['mode' => 'coming_soon'], true],
]);
