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
