<?php

declare(strict_types=1);

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Event\Content\BeforeDisplayEvent;
use Joomla\CMS\Event\Module\AfterCleanModuleListEvent;
use Joomla\CMS\Language\Multilanguage;
use MaintenanceMode\Joomla\Gate;
use MaintenanceMode\Tests\FakeDatabase;
use MaintenanceMode\Tests\FakeDispatcher;
use MaintenanceMode\Tests\FakeInput;
use MaintenanceMode\Tests\FakeMenu;
use MaintenanceMode\Tests\FakeParams;

require_once __DIR__ . '/../doubles/joomla.php';

/**
 * Whether com_ajax refuses this request while the site is offline.
 *
 * @param array<string, mixed> $query
 * @param list<array<string, string>> $rules added by the site's developer
 */
function refusesAjax(array $query, array $rules = []): bool
{
    $app = new SiteApplication(new FakeInput(['option' => 'com_ajax'] + $query));
    ob_start();
    (new Gate($app, new FakeDatabase(), new FakeDispatcher($rules)))->handle();

    return str_contains((string) ob_get_clean(), 'yoolab_maintenance');
}

it('lets YOOtheme routes through', function (array $query) {
    expect(refusesAjax($query))->toBeFalse();
})->with([
    'image' => [['p' => 'cache/a1/photo.jpg', 'src' => 'images/photo.jpg']],
    'newsletter' => [['p' => 'theme/newsletter/subscribe']],
    'empty module' => [['p' => 'cache/a.jpg', 'module' => '']],
]);

it('refuses an address YOOtheme does not take, whatever it says in p', function (array $query) {
    expect(refusesAjax($query))->toBeTrue();
})->with([
    'no p' => [[]],
    'p that YOOtheme reads as empty' => [['p' => '!']],
    'p=0' => [['p' => '0']],
    'p as a list' => [['p' => ['x']]],
    'p=! with a module' => [['p' => '!', 'module' => 'articles_latest']],
    'route with a module' => [['p' => 'cache/a.jpg', 'module' => 'articles_latest']],
    'route with a list of modules' => [['p' => 'cache/a.jpg', 'module' => ['articles_latest']]],
    'route with a plugin' => [['p' => 'cache/a.jpg', 'plugin' => 'foo', 'group' => 'system']],
    'route with a template' => [['p' => 'cache/a.jpg', 'template' => 'cassiopeia']],
]);

it('matches a rule a developer adds only against the handler com_ajax runs', function (array $query, bool $refused) {
    $rules = [['channel' => 'api', 'param' => 'plugin', 'equals' => 'mygateway']];

    expect(refusesAjax($query, $rules))->toBe($refused);
})->with([
    'the plugin' => [['plugin' => 'mygateway', 'group' => 'system'], false],
    'another plugin' => [['plugin' => 'foo'], true],
    'the plugin named next to a module: com_ajax runs the module' => [['plugin' => 'mygateway', 'module' => 'articles_latest'], true],
]);

it('hides the modules around the article, unless the owner keeps the header and footer', function (array $settings, array $query, array $left) {
    $gate = new Gate(new SiteApplication(new FakeInput($query)), new FakeDatabase($settings), new FakeDispatcher());
    ob_start();
    $gate->handle();
    ob_end_clean();
    $event = new AfterCleanModuleListEvent(array_map(static fn(string $position): object => (object) ['position' => $position], ['top', 'navbar', 'sidebar', 'builder-1', 'bottom']));
    $gate->hideModules($event);

    expect(array_column($event->getModules(), 'position'))->toBe($left);
})->with([
    'hidden by default' => [[], ['option' => 'com_content'], ['navbar', 'builder-1']],
    'kept' => [['show_chrome' => true], ['option' => 'com_content'], ['top', 'navbar', 'sidebar', 'builder-1', 'bottom']],
    'a request that does not get the article' => [[], ['option' => 'com_ajax'], ['top', 'navbar', 'sidebar', 'builder-1', 'bottom']],
]);

it('serves the article only when com_content would show it to this visitor', function (?array $article, bool $served, ?string $warned, bool $multilingual = false) {
    Multilanguage::$enabled = $multilingual;
    $db = new FakeDatabase([], $article);
    $app = new SiteApplication(new FakeInput(['option' => 'com_content']));
    $gate = new Gate($app, $db, new FakeDispatcher());
    $gate->handle();
    $warning = Gate::adminWarning($db, $app);
    Multilanguage::$enabled = false;

    expect($gate->serving() !== null)->toBe($served)
        ->and(match (true) {
            $warning === null => null,
            str_contains($warning, 'cannot open the chosen article') => 'nobody sees it',
            str_contains($warning, 'in one language') => 'one language',
        })->toBe($warned);
})->with([
    'everyone may read it' => [[], true, null],
    'within its dates' => [['publish_up' => '2020-01-01 00:00:00', 'publish_down' => '2999-01-01 00:00:00'], true, null],
    'any language on a site with one language' => [['language' => 'de-DE'], true, null],
    'the language this visitor reads' => [['language' => 'en-GB'], true, 'one language', true],
    'another language' => [['language' => 'de-DE'], false, 'one language', true],
    'deleted' => [null, false, 'nobody sees it'],
    'unpublished' => [['state' => '0'], false, 'nobody sees it'],
    'not published yet' => [['publish_up' => '2999-01-01 00:00:00'], false, 'nobody sees it'],
    'no longer published' => [['publish_down' => '2020-01-01 00:00:00'], false, 'nobody sees it'],
    'for registered users' => [['access' => '2'], false, 'nobody sees it'],
    'category unpublished' => [['category_state' => '0'], false, 'nobody sees it'],
    'category for registered users' => [['category_access' => '2'], false, 'nobody sees it'],
]);

it('shows nothing of the menu item, page number or neighbours the address belongs to', function () {
    $input = new FakeInput(['option' => 'com_content', 'view' => 'category', 'id' => '3', 'Itemid' => '7', 'limitstart' => '1', 'print' => '1']);
    $menu = new FakeMenu((object) ['id' => 7, 'home' => 0, 'query' => []]);
    $gate = new Gate(new SiteApplication($input, $menu), new FakeDatabase(), new FakeDispatcher());
    $params = new FakeParams();
    $gate->hideNavigation(new BeforeDisplayEvent($params));
    expect($params->values)->toBe([]);

    $gate->handle();
    $gate->hideNavigation(new BeforeDisplayEvent($params));

    expect(array_filter($input->data))->toEqual(['option' => 'com_content', 'view' => 'article', 'id' => 9, 'format' => 'html'])
        ->and($menu->active->id)->toBe(101)
        ->and($params->values)->toBe(['show_item_navigation' => 0]);
});
