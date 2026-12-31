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

    $gate = closedGate($enabled);
    $gate->onParseRequest($wp);
    $gate->onParsedRequest($wp);

    return $wp->query_vars;
}

function closedGate(bool $enabled = true, ?Closure $closed = null): Gate
{
    return new Gate(new Config(['~theme.' . Settings::KEY => ['enabled' => $enabled, 'page' => 9]]), $closed ?? static fn() => throw new LogicException('no fault expected'));
}

afterEach(function () {
    $_GET = [];
    unset($_SERVER['REQUEST_URI'], $GLOBALS['mm_doing_ajax'], $GLOBALS['mm_capabilities'], $GLOBALS['mm_actions'], $GLOBALS['mm_priorities'], $GLOBALS['mm_done'], $GLOBALS['wp_test'], $GLOBALS['mm_fault']);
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
    closedGate()->onParseRequest($wp);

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

it('stays closed when a plugin calls a front-end address an AJAX request', function () {
    $GLOBALS['mm_doing_ajax'] = true;

    expect(gateWp(['name' => 'secret-launch', 'wc-ajax' => ' ']))->toBe(['page_id' => 9]);
});

it('takes the address away from plugins that answer it themselves', function (array $vars, string $before, string $after) {
    $_SERVER['REQUEST_URI'] = $before;
    gateWp($vars);

    expect($_SERVER['REQUEST_URI'])->toBe($after);
})->with([
    'a sitemap' => [['name' => 'sitemap'], '/blog/sitemap.xml', '/blog/'],
    'the query string stays, forms use it' => [['name' => 'x'], '/blog/x/?utm_source=a', '/blog/?utm_source=a'],
    'a sitemap and robots.txt' => [['robots' => '1'], '/blog/sitemap.xml?robots=1', '/blog/?robots=1'],
    'a sitemap and a YOOtheme route' => [['yootheme' => 'x'], '/blog/sitemap.xml?yootheme=x', '/blog/?yootheme=x'],
]);

it('keeps the address while the site is open or for people with the bypass', function () {
    $_SERVER['REQUEST_URI'] = '/blog/sitemap.xml';
    gateWp(['name' => 'sitemap'], enabled: false);
    $GLOBALS['mm_capabilities'] = ['manage_options'];
    gateWp(['name' => 'sitemap']);

    expect($_SERVER['REQUEST_URI'])->toBe('/blog/sitemap.xml');
});

it('closes WooCommerce\'s own AJAX address', function () {
    class_exists('WooCommerce', false) || class_alias(stdClass::class, 'WooCommerce');

    expect(gateWp(['wc-ajax' => 'get_variation']))->toBe(['page_id' => 9])
        ->and($_GET)->toBe([]);
});

it('stays closed when another plugin changes the query after the gate', function () {
    $wp = new WP();
    $gate = closedGate();
    $gate->onParseRequest($wp);
    $wp->query_vars = ['name' => 'secret-launch'];
    $gate->onParsedRequest($wp);

    expect($wp->query_vars)->toBe(['page_id' => 9]);
});

it('refuses REST, also when a plugin has an answer ready', function (mixed $ready) {
    expect(closedGate()->onRestPreDispatch($ready, null, new WP_REST_Request()))->toBeInstanceOf(WP_Error::class)
        ->and(closedGate(false)->onRestPreDispatch($ready, null, new WP_REST_Request()))->toBe($ready);
})->with([[null], [['title' => 'stored while the site was open']]]);

it('refuses comments on hidden posts', function () {
    expect(fn() => closedGate()->onComment(1))->toThrow(RuntimeException::class, 'closed', 503);

    closedGate()->onComment(9);
    closedGate(false)->onComment(1);
    $GLOBALS['mm_capabilities'] = ['manage_options'];
    closedGate()->onComment(1);
});

it('leaves out the XML-RPC methods that ask for no password', function () {
    $methods = ['wp.getPosts' => 'a', 'pingback.ping' => 'b', 'pingback.extensions.getPingbacks' => 'c', 'mt.getTrackbackPings' => 'd'];

    expect(closedGate()->onXmlrpcMethods($methods))->toBe(['wp.getPosts' => 'a'])
        ->and(closedGate(false)->onXmlrpcMethods($methods))->toBe($methods);
});

it('empties the page caches when the chosen page comes back or goes', function (string $new, string $old, int $id, bool $enabled, bool $purges) {
    $post = new WP_Post();
    $post->ID = $id;
    closedGate($enabled)->onPostStatus($new, $old, $post);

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

it('keeps the site closed when a rule fails, at every door', function (string $door) {
    ini_set('error_log', '/dev/null');
    $closed = 0;
    closedGate(true, function () use (&$closed): void {
        $closed++;
    })->register();
    $GLOBALS['mm_fault'] = new Error('broken filter');
    $GLOBALS['mm_doing_ajax'] = true;
    $wp = new WP();
    $rest = new WP_REST_Request();
    $answer = match ($door) {
        'page' => $GLOBALS['mm_actions']['parse_request'][0]($wp),
        'admin-ajax' => $GLOBALS['mm_actions']['admin_init'][0](),
        'comment' => $GLOBALS['mm_actions']['pre_comment_on_post'][0](5),
        'rest' => $GLOBALS['wp_test']['filters']['rest_pre_dispatch']('answer', null, $rest),
    };

    // The closing answer ends the request for visitors; for people with the bypass it returns and they go on.
    expect($closed)->toBe(1)->and($answer)->toBe($door === 'rest' ? 'answer' : null);
})->with(['page', 'admin-ajax', 'comment', 'rest']);

it('empties the other page caches when one of them fails', function () {
    ini_set('error_log', '/dev/null');
    defined('LSCWP_V') || define('LSCWP_V', '1');
    $GLOBALS['mm_fault'] = new Error('broken cache plugin');
    $GLOBALS['mm_flushed'] = 0;
    if (!function_exists('wpo_cache_flush')) {
        eval('function wpo_cache_flush(): void { $GLOBALS["mm_flushed"]++; }');
    }
    PageCaches::purge();

    expect($GLOBALS['mm_flushed'])->toBe(1);
});
