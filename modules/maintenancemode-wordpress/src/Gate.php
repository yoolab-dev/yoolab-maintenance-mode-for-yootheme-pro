<?php

declare(strict_types=1);

namespace MaintenanceMode\Wordpress;

use MaintenanceMode\AllowList;
use MaintenanceMode\Channel;
use MaintenanceMode\Decision;
use MaintenanceMode\Guard;
use MaintenanceMode\Log;
use MaintenanceMode\Outcome;
use MaintenanceMode\Policy;
use MaintenanceMode\Request;
use MaintenanceMode\Settings;
use MaintenanceMode\Typed;
use YOOtheme\Config;
use YOOtheme\View;

use function YOOtheme\app;

/**
 * Applies the decision on WordPress. Each door is hooked where WordPress knows the request kind and the
 * current user, and before anything is rendered:
 * - front-end addresses: `parse_request`, which swaps the main query for the chosen page so YOOtheme
 *   renders its builder layout natively;
 * - REST: `rest_pre_dispatch`, after authentication;
 * - admin-ajax.php: `admin_init`, which runs before every `wp_ajax_*` handler;
 * - wp-comments-post.php and xmlrpc.php, which never reach `parse_request`: `pre_comment_on_post` and
 *   `xmlrpc_methods`.
 *
 * A fault while deciding never opens a closed site: see guarded().
 *
 * Registered with add_action/add_filter directly, not through YOOtheme's `actions`/`filters` keys: that
 * loader calls listeners through its container, which resolves class-typed parameters (`\WP $wp`) as
 * new objects instead of passing WordPress's own, so the swap would change a copy.
 */
final class Gate
{
    /** Developer filter: receives and returns the allow-list as arrays (see README). */
    public const FILTER = 'yoolab_maintenance_allow';

    /** XML-RPC methods that answer without a password. */
    private const array XMLRPC_PUBLIC = ['pingback.ping', 'pingback.extensions.getPingbacks', 'mt.getTrackbackPings'];

    private ?Settings $settings = null;

    /** The page this request is served instead of what it asked for. */
    private ?int $serving = null;

    /** @param \Closure(): void $closed ends the request with a plain "closed" answer, unless the site is open or the user may see it */
    public function __construct(private Config $config, private \Closure $closed) {}

    public function register(): void
    {
        // After WordPress has parsed the address and before anyone answers it: sitemap plugins do so on this hook too.
        add_action('parse_request', fn(\WP $wp) => $this->guarded('parse_request', fn() => $this->onParseRequest($wp)), PHP_INT_MIN);
        add_action('parse_request', fn(\WP $wp) => $this->guarded('parse_request', fn() => $this->onParsedRequest($wp)), PHP_INT_MAX);
        // Fires on admin-ajax.php before every wp_ajax_* handler.
        add_action('admin_init', fn() => $this->guarded('admin_ajax', $this->onAdminInit(...)), 0);
        // Last: a plugin that keeps REST answers may hand one out here, stored while the site was open.
        add_filter('rest_pre_dispatch', fn(mixed $result, mixed $server, \WP_REST_Request $request): mixed
            => $this->guarded('rest', fn(): mixed => $this->onRestPreDispatch($result, $server, $request), $result), PHP_INT_MAX, 3);
        add_action('pre_comment_on_post', fn(int|string $post) => $this->guarded('comment', fn() => $this->onComment($post)));
        add_filter('xmlrpc_methods', fn(mixed $methods): mixed => $this->guarded('xmlrpc', fn(): mixed => $this->onXmlrpcMethods($methods), $methods));
        // These protect nothing: a fault costs the notice, not the page.
        add_action('admin_notices', fn() => Guard::run('admin_notices', $this->onAdminNotices(...)));
        add_action('admin_bar_menu', fn(\WP_Admin_Bar $bar) => Guard::run('admin_bar', fn() => $this->onAdminBarMenu($bar)), 100);
        add_action('transition_post_status', fn(string $new, string $old, \WP_Post $post)
            => Guard::run('post_status', fn() => $this->onPostStatus($new, $old, $post)), 10, 3);
    }

    public function settings(): Settings
    {
        return $this->settings ??= Settings::fromArray($this->config->get('~theme.' . Settings::KEY));
    }

    /**
     * After a fault nobody knows what this visitor may see, so a closed site stays closed. People with the bypass go on.
     *
     * @template T
     * @template F
     * @param callable(): T $run
     * @param F $open what they get
     * @return T|F
     */
    private function guarded(string $where, callable $run, mixed $open = null): mixed
    {
        try {
            return $run();
        } catch (\Throwable $e) {
            Guard::log($where, $e);
            ($this->closed)();

            return $open;
        }
    }

    /** First on the hook. A REST request is left to WordPress, which answers it on this hook, and onRestPreDispatch. */
    public function onParseRequest(\WP $wp): void
    {
        if (!self::given($wp->query_vars, 'rest_route')) {
            $this->close($wp);
        }
    }

    /** Last on the hook: a REST request nobody answered, and a query another plugin changed after the gate. */
    public function onParsedRequest(\WP $wp): void
    {
        if ($this->serving !== null) {
            $wp->query_vars = ['page_id' => $this->serving];
        } elseif (self::given($wp->query_vars, 'rest_route')) {
            $this->close($wp);
        }
    }

    private function close(\WP $wp): void
    {
        // Not wp_doing_ajax(): WooCommerce and others say so on front-end addresses, whatever a visitor asks for.
        // The real admin-ajax.php counts as the administrator here and is closed in onAdminInit.
        if (is_admin() || wp_doing_cron()) {
            return;
        }

        // Every test below asks what WordPress, YOOtheme and WooCommerce ask themselves: is the value
        // non-empty (`0` counts as empty)? A looser test would open the page an address with `?robots=` names.
        $vars = $wp->query_vars;
        $asset = match (true) {
            self::given($vars, 'robots') => 'robots',
            self::given($vars, 'favicon') => 'favicon',
            default => null,
        };

        $params = [];
        // YOOtheme answers its own front-end routes on parse_request too (usually first, and exits).
        if (self::given($vars, 'yootheme')) {
            $params['yootheme'] = Typed::string($vars['yootheme']);
        }
        // WooCommerce copies ?wc-api= into the query and answers it here at priority 0. Without WooCommerce
        // nothing answers, and WordPress would show the page.
        if (class_exists('WooCommerce', false) && self::given($vars, 'wc-api')) {
            $params['wc-api'] = sanitize_key(Typed::string($vars['wc-api']));
        }
        // WooCommerce's own AJAX address, answered on template_redirect: nothing passes unless a developer adds a rule.
        if (class_exists('WooCommerce', false) && is_string($_GET['wc-ajax'] ?? null)) {
            $params['wc-ajax'] = sanitize_text_field(wp_unslash($_GET['wc-ajax']));
        }

        $preview = isset($_GET[Request::PREVIEW]);
        $home = $wp->request === '' && $vars === [];
        $decision = $this->decide(new Request($asset === null ? Channel::Page : Channel::Asset, $params, $home, $preview));
        if ($asset !== null && $decision->why === Channel::Asset->value) {
            // Only the asset: WordPress also answers a sitemap asked for in the same request, before robots.txt.
            $wp->query_vars = [$asset => $vars[$asset]];
        }
        if (in_array($decision->why, ['inactive', 'bypass', 'page_unavailable'], true)) {
            return;
        }
        self::forgetAddress($wp);
        if ($decision->outcome !== Outcome::ServePage) {
            return;
        }

        $page = $this->page();
        if ($page === null) {
            return;
        }

        $this->serving = $page->ID;
        $wp->query_vars = ['page_id' => $page->ID];
        unset($_GET['wc-ajax'], $_REQUEST['wc-ajax']);
        remove_action('template_redirect', 'redirect_canonical');

        // A private page is allowed here only: it stays unreachable by its own URL when the site is open.
        add_filter('posts_results', static function (array $posts) use ($page): array {
            foreach ($posts as $post) {
                if ($post instanceof \WP_Post && $post->ID === $page->ID) {
                    $post->post_status = 'publish';
                }
            }

            return $posts;
        });

        // Page-cache plugins honour this constant: the page must never be stored as the site's content.
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }

        $showChrome = $this->settings()->showChrome;
        add_action('template_redirect', fn() => $this->guarded('headers', static function () use ($decision, $showChrome): void {
            if (!$showChrome) {
                self::hideChrome();
            }
            status_header($decision->status);
            nocache_headers();
            foreach ($decision->headers as $name => $value) {
                header($name . ': ' . $value);
            }
            if ($decision->noindex) {
                header('X-Robots-Tag: noindex');
            }
        }), 0);

        if ($decision->noindex) {
            add_filter('wp_robots', 'wp_robots_no_robots');
        }
    }

    /**
     * Some plugins answer an address by reading it themselves (sitemaps, for example), so swapping the query does not
     * stop them. For the rest of this request the address is the home address; the query string stays, forms use it.
     */
    private static function forgetAddress(\WP $wp): void
    {
        $query = strstr(is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '', '?');
        $path = parse_url(home_url('/'), PHP_URL_PATH);
        $wp->request = '';
        $_SERVER['REQUEST_URI'] = (is_string($path) ? $path : '/') . ($query === false ? '' : $query);
        unset($_SERVER['PATH_INFO']);
    }

    /**
     * A usable value: core drops anything that is not scalar from the query, so a list never counts.
     *
     * @param array<string, mixed> $vars
     */
    private static function given(array $vars, string $name): bool
    {
        return is_scalar($vars[$name] ?? null) && !empty($vars[$name]);
    }

    /**
     * @param mixed $result a response another filter already produced, or null
     * @return mixed
     */
    public function onRestPreDispatch(mixed $result, mixed $server, \WP_REST_Request $request): mixed
    {
        $decision = $this->decide(new Request(Channel::Api, ['rest_route' => $request->get_route()]));
        if ($decision->outcome !== Outcome::Refuse) {
            return $result;
        }

        foreach ($decision->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        return new \WP_Error('yoolab_maintenance', __('The site is closed for now.', 'yoolab-maintenance-mode-for-yootheme-pro'), ['status' => $decision->status]);
    }

    /** wp-comments-post.php: the answer would name the address of a hidden post. Comments on the chosen page stay possible. */
    public function onComment(int|string $post): void
    {
        $decision = $this->decide(new Request(Channel::Page));
        if ($decision->outcome === Outcome::Pass || (int) $post === $this->settings()->page) {
            return;
        }
        foreach ($decision->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        wp_die(esc_html__('The site is closed for now.', 'yoolab-maintenance-mode-for-yootheme-pro'), '', ['response' => 503]);
    }

    /**
     * xmlrpc.php: the methods that ask for no password would tell strangers about hidden posts.
     *
     * @param mixed $methods name => callback
     */
    public function onXmlrpcMethods(mixed $methods): mixed
    {
        return is_array($methods) && $this->settings()->enabled && $this->page() !== null
            ? array_diff_key($methods, array_flip(self::XMLRPC_PUBLIC))
            : $methods;
    }

    public function onAdminInit(): void
    {
        if (!wp_doing_ajax()) {
            return;
        }

        $action = $_REQUEST['action'] ?? '';
        $action = is_string($action) ? sanitize_key(wp_unslash($action)) : '';
        $decision = $this->decide(new Request(Channel::Api, ['action' => $action]));
        if ($decision->outcome !== Outcome::Refuse) {
            return;
        }

        foreach ($decision->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        wp_send_json(['code' => 'yoolab_maintenance', 'message' => __('The site is closed for now.', 'yoolab-maintenance-mode-for-yootheme-pro')], $decision->status);
    }

    /** The site is open while the chosen page is missing: bringing the page back closes it without a save. */
    public function onPostStatus(string $new, string $old, \WP_Post $post): void
    {
        $settings = $this->settings();
        if ($new !== $old && $settings->enabled && $post->ID === $settings->page) {
            PageCaches::purgeLater();
        }
    }

    /** A warning for administrators while the site would stay open because the page is gone. */
    public function onAdminNotices(): void
    {
        $settings = $this->settings();
        if (!$settings->enabled || $this->page() !== null || !current_user_can('manage_options')) {
            return;
        }
        printf(
            '<div class="notice notice-warning"><p>%s</p></div>',
            esc_html__('Maintenance Mode is on, but the chosen page is missing, unpublished or not a page: the site stays open. Choose a page in the YOOtheme customizer, Settings → Maintenance Mode.', 'yoolab-maintenance-mode-for-yootheme-pro'),
        );
    }

    /** A reminder in the toolbar for people who see the real site while visitors do not. */
    public function onAdminBarMenu(\WP_Admin_Bar $bar): void
    {
        $settings = $this->settings();
        if (!$settings->enabled || $this->page() === null || !Capability::current()) {
            return;
        }
        $bar->add_node([
            'id' => 'yoolab-maintenance',
            'title' => $settings->mode->value === 'coming_soon' ? esc_html__('Coming soon mode on', 'yoolab-maintenance-mode-for-yootheme-pro') : esc_html__('Maintenance mode on', 'yoolab-maintenance-mode-for-yootheme-pro'),
            'href' => add_query_arg([Request::PREVIEW => '1'], home_url('/')),
            'meta' => ['title' => esc_attr__('Visitors see the maintenance page. Click to preview it.', 'yoolab-maintenance-mode-for-yootheme-pro')],
        ]);
    }

    /**
     * Header (with toolbar and mobile header, rendered inside it) and footer off for this request only.
     * The header template has no config switch: a View loader filtered to that one template renders it
     * empty. The footer renders only when `~theme.footer.content` is set.
     */
    private static function hideChrome(): void
    {
        app(View::class)->addLoader(static fn(): string => '', '~theme/templates/header');
        app(Config::class)->set('~theme.footer.content', null);
        // Widgets around the page (recent posts, for example) would show titles and links of the closed site.
        add_filter('sidebars_widgets', static fn($sidebars) => is_array($sidebars)
            ? array_fill_keys(Settings::CHROME_POSITIONS, []) + $sidebars
            : $sidebars, PHP_INT_MAX);
    }

    private function decide(Request $request): Decision
    {
        $settings = $this->settings();
        // The common case, on every request of an open site: no page lookup, no filter.
        if (!$settings->enabled && !$request->preview) {
            return Decision::pass('inactive');
        }
        $decision = Policy::decide($settings, $request, $settings->enabled, Capability::current(), $this->page() !== null, $this->allowList());
        if ($decision->why === 'page_unavailable' && $settings->enabled) {
            Log::throttled(get_temp_dir(), 3600, 'WARN', 'page_unavailable', ['page' => $settings->page]);
        }

        return $decision;
    }

    /** The chosen page, or null when it was deleted, trashed or is not a page. */
    private function page(): ?\WP_Post
    {
        $id = $this->settings()->page;
        $page = $id > 0 ? get_post($id) : null;

        return $page instanceof \WP_Post && $page->post_type === 'page' && in_array($page->post_status, ['publish', 'private'], true) ? $page : null;
    }

    private function allowList(): AllowList
    {
        $defaults = AllowList::wordpress();
        [$list, $dropped] = AllowList::fromArray(apply_filters(self::FILTER, $defaults->toArray()));
        if ($dropped > 0) {
            Log::throttled(get_temp_dir(), 3600, 'WARN', 'allow_rules_dropped', ['count' => $dropped]);
        }

        return $list;
    }
}
