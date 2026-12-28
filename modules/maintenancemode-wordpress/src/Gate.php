<?php

declare(strict_types=1);

namespace MaintenanceMode\Wordpress;

use MaintenanceMode\AllowList;
use MaintenanceMode\Channel;
use MaintenanceMode\Decision;
use MaintenanceMode\Log;
use MaintenanceMode\Outcome;
use MaintenanceMode\Policy;
use MaintenanceMode\Request;
use MaintenanceMode\Settings;
use YOOtheme\Config;

/**
 * Applies the decision on WordPress. Three doors, each hooked where WordPress knows the request kind and
 * the current user, and before anything is rendered:
 * - front-end addresses: `parse_request`, which swaps the main query for the chosen page so YOOtheme
 *   renders its builder layout natively;
 * - REST: `rest_pre_dispatch`, after authentication;
 * - admin-ajax.php: `admin_init`, which runs before every `wp_ajax_*` handler.
 *
 * Registered with add_action/add_filter directly, not through YOOtheme's `actions`/`filters` keys: that
 * loader calls listeners through its container, which resolves class-typed parameters (`\WP $wp`) as
 * new objects instead of passing WordPress's own, so the swap would change a copy.
 */
final class Gate
{
    /** Developer filter: receives and returns the allow-list as arrays (see README). */
    public const FILTER = 'yoolab_maintenance_allow';

    private ?Settings $settings = null;

    public function __construct(private Config $config) {}

    public function register(): void
    {
        // After WordPress has parsed the address and before it picks a template.
        add_action('parse_request', [$this, 'onParseRequest']);
        // Fires on admin-ajax.php before every wp_ajax_* handler.
        add_action('admin_init', [$this, 'onAdminInit'], 0);
        add_filter('rest_pre_dispatch', [$this, 'onRestPreDispatch'], 10, 3);
    }

    public function settings(): Settings
    {
        return $this->settings ??= Settings::fromArray($this->config->get('~theme.' . Settings::KEY));
    }

    public function onParseRequest(\WP $wp): void
    {
        if (is_admin() || wp_doing_cron() || wp_doing_ajax() || isset($wp->query_vars['rest_route'])) {
            return;
        }

        $vars = $wp->query_vars;
        if (isset($vars['robots']) || isset($vars['favicon'])) {
            $channel = Channel::Asset;
        } else {
            $channel = Channel::Page;
        }

        $params = [];
        $wcApi = $vars['wc-api'] ?? ($_GET['wc-api'] ?? null);
        if (is_string($wcApi)) {
            $params['wc-api'] = sanitize_key(wp_unslash($wcApi));
        }

        $home = $wp->request === '' && $vars === [];
        $decision = $this->decide(new Request($channel, $params, $home));
        if ($decision->outcome !== Outcome::ServePage) {
            return;
        }

        $page = $this->page();
        if ($page === null) {
            return;
        }

        $wp->query_vars = ['page_id' => $page->ID];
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

        add_action('template_redirect', static function () use ($decision): void {
            status_header($decision->status);
            nocache_headers();
            foreach ($decision->headers as $name => $value) {
                header($name . ': ' . $value);
            }
            if ($decision->noindex) {
                header('X-Robots-Tag: noindex');
            }
        }, 0);

        if ($decision->noindex) {
            add_filter('wp_robots', 'wp_robots_no_robots');
        }
    }

    /**
     * @param mixed $result a response another filter already produced, or null
     * @return mixed
     */
    public function onRestPreDispatch(mixed $result, mixed $server, \WP_REST_Request $request): mixed
    {
        if ($result !== null) {
            return $result;
        }

        $decision = $this->decide(new Request(Channel::Api, ['rest_route' => $request->get_route()]));
        if ($decision->outcome !== Outcome::Refuse) {
            return $result;
        }

        foreach ($decision->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        return new \WP_Error('yoolab_maintenance', __('The site is closed for now.', 'yoolab-maintenance-mode-for-yootheme-pro'), ['status' => $decision->status]);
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

    private function decide(Request $request): Decision
    {
        $settings = $this->settings();
        if (!$settings->enabled) {
            return Decision::pass('inactive');
        }

        $decision = Policy::decide($settings, $request, true, Capability::current(), $this->page() !== null, $this->allowList());
        if ($decision->why === 'page_unavailable') {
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
