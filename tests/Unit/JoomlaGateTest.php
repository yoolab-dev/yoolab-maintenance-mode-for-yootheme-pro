<?php

declare(strict_types=1);

use Joomla\CMS\Application\SiteApplication;
use MaintenanceMode\Joomla\Gate;
use MaintenanceMode\Tests\FakeDatabase;
use MaintenanceMode\Tests\FakeDispatcher;
use MaintenanceMode\Tests\FakeInput;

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
