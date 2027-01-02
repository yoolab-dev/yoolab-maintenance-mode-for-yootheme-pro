<?php

declare(strict_types=1);

use MaintenanceMode\Listener\CustomizerPanel;
use MaintenanceMode\Listener\SaveListener;
use MaintenanceMode\Listener\ThemeDefaults;
use MaintenanceMode\Platform;
use MaintenanceMode\Settings;
use MaintenanceMode\Tests\FakeTranslator;
use YOOtheme\Config;

require_once __DIR__ . '/../doubles/wordpress.php'; // YOOtheme's config, as far as the listeners use it

// The CMS, as the listeners see it: what is stored, and a count of how often the page caches were emptied.
function listenerPlatform(mixed $stored = null, ?Throwable $onRead = null, ?Throwable $onPurge = null): Platform
{
    return new class ($stored, $onRead, $onPurge) implements Platform {
        public int $purged = 0;

        public function __construct(private mixed $stored, private ?Throwable $onRead, private ?Throwable $onPurge) {}

        public function cms(): string
        {
            return 'joomla';
        }

        public function pages(int $limit): array
        {
            return $limit === 500 ? [3 => 'Soon'] : [];
        }

        public function previewUrl(): string
        {
            return 'https://example.test/?yoolab_maintenance_preview=1';
        }

        public function storedSettings(): mixed
        {
            return $this->onRead === null ? $this->stored : throw $this->onRead;
        }

        public function settingsChanged(): void
        {
            $this->purged++;
            $this->onPurge === null || throw $this->onPurge;
        }
    };
}

beforeEach(function () {
    $this->log = (string) tempnam(sys_get_temp_dir(), 'maintenancemode');
    $this->before = ini_set('error_log', $this->log);
    $this->lines = fn(): array => array_map(
        static fn(string $line): string => (string) preg_replace('/^\[[^\]]+\] /', '', $line),
        file($this->log, FILE_IGNORE_NEW_LINES) ?: [],
    );
});
afterEach(function () {
    ini_set('error_log', (string) $this->before);
    unlink($this->log);
});

// A page cache that keeps the open site after the owner closed it would show the real site to visitors.
it('empties the page caches when the saved settings differ from the stored ones, and says what was chosen', function () {
    $platform = listenerPlatform(['enabled' => false, 'page' => 7]);
    $config = ['style' => 'x', Settings::KEY => ['enabled' => true, 'mode' => 'coming_soon', 'page' => 7]];

    expect((new SaveListener($platform))->handle($config))->toBe($config)
        ->and($platform->purged)->toBe(1)
        ->and(($this->lines)())->toBe(['{"plugin":"maintenancemode","level":"INFO","event":"settings_changed","enabled":true,"mode":"coming_soon","page":7}']);
});

it('leaves the page caches alone when the same choices are saved again, or none are in the config', function (mixed $stored, array $config) {
    $platform = listenerPlatform($stored);

    expect((new SaveListener($platform))->handle($config))->toBe($config)
        ->and($platform->purged)->toBe(0)
        ->and(($this->lines)())->toBe([]);
})->with([
    'the same choices' => [['enabled' => true, 'page' => 7], ['style' => 'x', Settings::KEY => ['enabled' => '1', 'page' => '7', 'mode' => 'maintenance']]],
    'nothing stored, nothing saved' => [null, ['style' => 'x']],
]);

it('empties the page caches when it cannot read what was stored', function () {
    $platform = listenerPlatform(onRead: new RuntimeException('database is gone'));
    $config = [Settings::KEY => ['enabled' => true, 'page' => 7]];

    expect((new SaveListener($platform))->handle($config))->toBe($config)
        ->and($platform->purged)->toBe(1)
        ->and(($this->lines)()[0])->toContain('"event":"failed","level":"error","where":"save","error":"RuntimeException","message":"database is gone"');
});

it('lets the save go through when emptying the page caches fails, and logs it', function () {
    $platform = listenerPlatform(['enabled' => false], onPurge: new RuntimeException('cache plugin broke'));
    $config = ['style' => 'x', Settings::KEY => ['enabled' => true, 'page' => 7]];

    expect((new SaveListener($platform))->handle($config))->toBe($config)
        ->and($platform->purged)->toBe(1)
        ->and(($this->lines)()[1])->toContain('"where":"save","error":"RuntimeException","message":"cache plugin broke"');
});

it('fills in the defaults under its own key, and keeps what the owner stored', function (mixed $stored, array $shown) {
    $config = new Config(['~theme.' . Settings::KEY => $stored, '~theme.other' => 'kept']);
    (new ThemeDefaults($config))->handle();

    expect($config->get('~theme.' . Settings::KEY))->toBe($shown)->and($config->get('~theme.other'))->toBe('kept');
})->with([
    'nothing stored' => [null, ['enabled' => false, 'mode' => 'maintenance', 'page' => '', 'retry_after' => '3600', 'index' => false, 'show_chrome' => false]],
    'something that is not a list of settings' => ['on', ['enabled' => false, 'mode' => 'maintenance', 'page' => '', 'retry_after' => '3600', 'index' => false, 'show_chrome' => false]],
    'two choices stored' => [['enabled' => true, 'page' => 9], ['enabled' => true, 'mode' => 'maintenance', 'page' => 9, 'retry_after' => '3600', 'index' => false, 'show_chrome' => false]],
]);

it('lists the panel under Settings and hands it the fields of this site', function () {
    $config = new Config();
    $platform = listenerPlatform();
    (new CustomizerPanel($config, $platform, new FakeTranslator()))->handle();

    expect($config->get('customizer.sections.settings.fields.settings.items.yoolab-maintenance'))->toBe('Maintenance Mode')
        ->and($config->get('customizer.panels.yoolab-maintenance'))->toBe([
            'title' => 'Maintenance Mode',
            'width' => 400,
            'fields' => CustomizerPanel::fields('joomla', [3 => 'Soon'], 'https://example.test/?yoolab_maintenance_preview=1'),
        ]);
});
