<?php

declare(strict_types=1);

use MaintenanceMode\Settings;
use MaintenanceMode\Wordpress\Gate;
use MaintenanceMode\Wordpress\PageCaches;
use YOOtheme\Config;

require_once __DIR__ . '/../doubles/wordpress.php';

/**
 * Runs the gate on a front-end request and returns the query WordPress is left with.
 *
 * @param array<string, mixed> $vars what WordPress parsed from the address and the query string
 * @return array<string, mixed>
 */
function gateWp(array $vars, bool $enabled = true): array
{
    $wp = new WP();
    $wp->query_vars = $vars;
    $wp->request = isset($vars['name']) ? (string) $vars['name'] : '';
    $_GET = array_diff_key($vars, ['name' => true, 'error' => true]);

    (new Gate(new Config(['~theme.' . Settings::KEY => ['enabled' => $enabled, 'page' => 9]])))->onParseRequest($wp);

    return $wp->query_vars;
}

afterEach(function () {
    $_GET = [];
    unset($GLOBALS['mm_capabilities'], $GLOBALS['mm_actions'], $GLOBALS['mm_priorities'], $GLOBALS['mm_done']);
});

it('closes a page whose address carries a parameter nothing answers', function (array $extra) {
    expect(gateWp(['name' => 'secret-launch'] + $extra))->toBe(['page_id' => 9]);
})->with([
    'nothing' => [[]],
    'empty robots' => [['robots' => '']],
    'robots=0' => [['robots' => '0']],
    'robots as a list' => [['robots' => ['1']]],
    'empty favicon' => [['favicon' => '']],
    'favicon=0' => [['favicon' => '0']],
    'favicon as a list' => [['favicon' => ['1']]],
    'empty rest_route' => [['rest_route' => '']],
    'rest_route=0' => [['rest_route' => '0']],
    'rest_route WordPress did not answer' => [['rest_route' => '/wp/v2/posts']],
    'empty yootheme' => [['yootheme' => '']],
    'yootheme=0' => [['yootheme' => '0']],
    'yootheme as a list' => [['yootheme' => ['x']]],
    'wc-api without WooCommerce' => [['wc-api' => '1']],
]);

it('closes a page that asks for wc-api in the query string only', function () {
    $_GET['wc-api'] = '1';
    $wp = new WP();
    $wp->query_vars = ['name' => 'secret-launch'];
    (new Gate(new Config(['~theme.' . Settings::KEY => ['enabled' => true, 'page' => 9]])))->onParseRequest($wp);

    expect($wp->query_vars)->toBe(['page_id' => 9]);
});

it('lets robots.txt and the favicon through, and nothing else in the same request', function (array $vars, array $left) {
    expect(gateWp($vars))->toBe($left);
})->with([
    'robots.txt' => [['robots' => '1'], ['robots' => '1']],
    'favicon.ico' => [['favicon' => '1'], ['favicon' => '1']],
    'robots with a page' => [['name' => 'secret-launch', 'robots' => '1'], ['robots' => '1']],
    'robots with the sitemap' => [['sitemap' => 'posts', 'robots' => '1'], ['robots' => '1']],
    'favicon with the sitemap' => [['sitemap' => 'posts', 'favicon' => '1'], ['favicon' => '1']],
]);

it('lets a YOOtheme route through', function () {
    expect(gateWp(['yootheme' => 'cache/a.jpg']))->toBe(['yootheme' => 'cache/a.jpg']);
});

it('leaves the request alone while the site is open or for people with the bypass', function () {
    $vars = ['name' => 'secret-launch', 'robots' => '1', 'sitemap' => 'posts'];
    expect(gateWp($vars, enabled: false))->toBe($vars);

    $GLOBALS['mm_capabilities'] = ['manage_options'];
    expect(gateWp($vars))->toBe($vars);
});

it('lets a WooCommerce notification through once WooCommerce is loaded', function () {
    class_exists('WooCommerce', false) || class_alias(stdClass::class, 'WooCommerce');

    expect(gateWp(['wc-api' => 'wc_gateway']))->toBe(['wc-api' => 'wc_gateway'])
        ->and(gateWp(['name' => 'secret-launch', 'wc-api' => '0']))->toBe(['page_id' => 9])
        ->and(gateWp(['name' => 'secret-launch', 'wc-api' => '']))->toBe(['page_id' => 9]);
});

it('empties the page caches when the chosen page comes back or goes', function (string $new, string $old, int $id, bool $enabled, bool $purges) {
    $post = new WP_Post();
    $post->ID = $id;
    (new Gate(new Config(['~theme.' . Settings::KEY => ['enabled' => $enabled, 'page' => 9]])))->onPostStatus($new, $old, $post);

    expect($GLOBALS['mm_actions']['shutdown'] ?? [])->toBe($purges ? [[PageCaches::class, 'purge']] : []);
})->with([
    'restored' => ['private', 'trash', 9, true, true],
    'edited, same status' => ['private', 'private', 9, true, false],
    'another page' => ['publish', 'draft', 8, true, false],
    'site open' => ['publish', 'draft', 9, false, false],
]);

it('calls only the cache plugins that are active', function () {
    PageCaches::purge();
    expect($GLOBALS['mm_done'] ?? [])->toBe([]);

    define('BREEZE_VERSION', '2.6.9');
    PageCaches::purge();
    expect($GLOBALS['mm_done'])->toBe(['breeze_clear_all_cache']);
});

it('empties the page caches before LiteSpeed Cache sends its headers at shutdown', function () {
    PageCaches::purgeLater();

    expect(max($GLOBALS['mm_priorities']['shutdown']))->toBeLessThan(0);
});
