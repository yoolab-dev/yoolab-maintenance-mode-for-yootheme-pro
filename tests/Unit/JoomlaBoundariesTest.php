<?php

declare(strict_types=1);

use Joomla\CMS\Application\OtherApplication;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\DI\Container;
use Joomla\Plugin\System\MaintenanceMode\Extension\MaintenanceMode;
use MaintenanceMode\Joomla\Db;
use MaintenanceMode\Joomla\Gate;
use MaintenanceMode\Joomla\JoomlaPlatform;
use MaintenanceMode\Tests\BareDatabase;
use MaintenanceMode\Tests\FakeDatabase;
use MaintenanceMode\Tests\FakeDispatcher;
use MaintenanceMode\Tests\FakeInput;

require_once __DIR__ . '/../doubles/joomla-plugin.php';
require_once __DIR__ . '/../../build/joomla/src/Extension/MaintenanceMode.php';

// Joomla's own code promises less than the plugin used to assume: what the container holds is "mixed", a quoted name is
// "array|string", rows are "mixed", a plugin's application is "any, or none", a request's language is "or none". Each is
// checked where it comes in. What is wrong there is a fault like any other: the request ends without the real site.

/** The plugin as Joomla's loader builds it from services/provider.php, for one request of this application. */
function joomlaPlugin(mixed $database, mixed $application): PluginInterface
{
    $GLOBALS['joomla_test'] = ['database' => $database, 'application' => $application];
    $container = new Container();
    (require __DIR__ . '/../../build/joomla/services/provider.php')->register($container);

    return $container->factories[PluginInterface::class]($container);
}

/** A visitor's request to an offline site. */
function offlineRequest(array $query): SiteApplication
{
    return new SiteApplication(new FakeInput($query));
}

beforeEach(fn() => ini_set('error_log', '/dev/null'));
afterEach(function () {
    unset($GLOBALS['joomla_test']);
});

describe('the database', function () {
    it('is the one Joomla hands out', function () {
        $GLOBALS['joomla_test'] = ['database' => $db = new FakeDatabase()];

        expect(Db::fromContainer())->toBe($db);
    });

    it('is refused when Joomla hands out anything else', function (mixed $other) {
        $GLOBALS['joomla_test'] = ['database' => $other];

        expect(Db::fromContainer(...))->toThrow(UnexpectedValueException::class, 'Joomla has no database');
    })->with(['nothing' => [null], 'another object' => [new stdClass()], 'a name' => ['db']]);

    it('makes a new query the way the site\'s Joomla line knows', function () {
        expect(Db::query(new FakeDatabase())->madeBy)->toBe('createQuery') // every driver, on 5.4 and 6
            ->and(Db::query(new BareDatabase())->madeBy)->toBe('getQuery(true)'); // all that the 5.4 interface promises
    });

    it('quotes one name as one string, and refuses anything else', function () {
        expect(Db::name(new FakeDatabase(), 'params'))->toBe('params')
            ->and(Db::name(new FakeDatabase(), '#__content', 'a'))->toBe('#__content AS a')
            ->and(fn() => Db::name(new BareDatabase(), 'params'))->toThrow(UnexpectedValueException::class, 'quoteName() gave no string for params');
    });

    it('lists the articles by id, and none when the answer is no list of rows', function (mixed $rows, array $pages) {
        $GLOBALS['joomla_test'] = ['database' => $db = new FakeDatabase()];
        $db->rows = $rows;

        expect((new JoomlaPlatform())->pages(500))->toBe($pages);
    })->with([
        'rows' => [[['id' => '9', 'title' => 'Back soon'], ['id' => 12, 'title' => 'Launch']], [9 => 'Back soon', 12 => 'Launch']],
        'no rows' => [[], []],
        'a failed query' => [null, []],
    ]);
});

it('ends the request with a fault when Joomla has no language for it', function () {
    $app = offlineRequest(['option' => 'com_content']);
    $app->language = null;
    // An article in one language on a site with several: only then the gate asks.
    Joomla\CMS\Language\Multilanguage::$enabled = true;
    $gate = new Gate($app, new FakeDatabase(), new FakeDispatcher());
    try {
        expect($gate->handle(...))->toThrow(UnexpectedValueException::class, 'Joomla has no language')
            ->and($gate->serving())->toBeNull();
    } finally {
        Joomla\CMS\Language\Multilanguage::$enabled = false;
    }
});

describe('the plugin Joomla loads', function () {
    it('is the plugin itself when Joomla hands out its database', function () {
        expect(joomlaPlugin(new FakeDatabase(), offlineRequest([])))->toBeInstanceOf(MaintenanceMode::class);
    });

    it('is a stand-in that keeps an offline site closed when Joomla hands out no database', function (mixed $database) {
        $app = offlineRequest(['option' => 'com_ajax', 'module' => 'articles_latest', 'format' => 'raw']);
        $plugin = joomlaPlugin($database, $app);
        ob_start();
        $plugin->onAfterRoute();

        expect($plugin)->not->toBeInstanceOf(MaintenanceMode::class)
            ->and((string) ob_get_clean())->toBe('{"code":"yoolab_maintenance","message":"The site is closed for now."}')
            ->and($app->headers)->toBe(['Status' => '503', 'Content-Type' => 'application/json; charset=utf-8', 'Retry-After' => '3600', 'X-Robots-Tag' => 'noindex'])
            ->and($app->closed)->toBeTrue();
    })->with(['nothing' => [null], 'another object' => [new stdClass()]]);

    it('ends the request with a fault when the request has no web application', function (mixed $application, mixed $database) {
        $plugin = joomlaPlugin($database, $application);

        expect($plugin->onAfterRoute(...))->toThrow(UnexpectedValueException::class, 'Joomla has no web application');
    })->with([
        'the plugin, no application' => [null, new FakeDatabase()],
        'the plugin, the command line' => [new OtherApplication(), new FakeDatabase()],
        'the stand-in, no application' => [null, null],
        'the stand-in, the command line' => [new OtherApplication(), null],
    ]);
});

describe('a damaged installation', function () {
    it('says so in the language of the page', function (string $tag, string $message) {
        $app = offlineRequest(['option' => 'com_ajax', 'plugin' => 'x', 'format' => 'json']);
        $app->language = new Joomla\CMS\Language\Language($tag);
        $plugin = joomlaPlugin(new FakeDatabase(), $app);
        $GLOBALS['joomla_test']['application'] = $app;
        ob_start();
        $plugin->onAfterRoute();

        expect((string) ob_get_clean())->toBe('{"code":"yoolab_maintenance","message":"' . $message . '"}');
    })->with([
        ['pt-BR', 'O site está fechado no momento.'],
        ['es-ES', 'El sitio está cerrado por ahora.'],
        ['de-DE', 'Die Website ist zurzeit geschlossen.'],
        ['fr-FR', 'The site is closed for now.'],
    ]);

    // In the repository the plugin class has no modules folder beside it, as after an update that stopped halfway.
    it('answers a request that is no page with "closed", and leaves a page to Joomla\'s own offline screen', function (array $query, bool $refused) {
        $app = offlineRequest($query);
        $plugin = joomlaPlugin(new FakeDatabase(), $app);
        ob_start();
        $plugin->onAfterRoute();
        $printed = (string) ob_get_clean();

        expect($plugin)->toBeInstanceOf(MaintenanceMode::class)
            ->and($app->closed)->toBe($refused)
            ->and($printed)->toBe($refused ? '{"code":"yoolab_maintenance","message":"The site is closed for now."}' : '')
            ->and($app->headers['Status'] ?? null)->toBe($refused ? '503' : null);
    })->with([
        'com_ajax' => [['option' => 'com_ajax', 'plugin' => 'x', 'format' => 'json'], true],
        'com_ajax that asks for a page' => [['option' => 'com_ajax', 'module' => 'x'], true],
        'a feed' => [['option' => 'com_content', 'view' => 'featured', 'format' => 'feed'], true],
        'JSON' => [['option' => 'com_content', 'view' => 'article', 'id' => '3', 'format' => 'json'], true],
        'a page' => [['option' => 'com_content', 'view' => 'article', 'id' => '3'], false],
        'a page that names its format' => [['option' => 'com_content', 'format' => 'html'], false],
    ]);

    it('leaves an open site and people who may see an offline site alone', function (bool $offline, bool $mayEnter) {
        $app = offlineRequest(['option' => 'com_ajax', 'plugin' => 'x', 'format' => 'json']);
        $app->config['offline'] = $offline;
        $app->identity = new class ($mayEnter) {
            public function __construct(private bool $mayEnter) {}

            public function authorise(string $action): bool
            {
                return $action === 'core.login.offline' && $this->mayEnter;
            }
        };
        ob_start();
        joomlaPlugin(new FakeDatabase(), $app)->onAfterRoute();

        expect((string) ob_get_clean())->toBe('')->and($app->closed)->toBeFalse()->and($app->headers)->toBe([]);
    })->with(['an open site' => [false, false], 'an offline site, someone who may enter' => [true, true]]);
});
