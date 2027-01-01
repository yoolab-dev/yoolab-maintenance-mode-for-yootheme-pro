<?php
/**
 * Plugin Name: Yoolab Maintenance Mode for YOOtheme Pro
 * Plugin URI: https://github.com/yoolab-dev/yoolab-maintenance-mode-for-yootheme-pro
 * Description: Shows visitors a maintenance or coming-soon page designed in the YOOtheme builder, while people with permission see the real site. Not affiliated with YOOtheme GmbH.
 * Version: {{VERSION}}
 * Author: Yoolab
 * Author URI: https://yoolab.dev
 * License: MIT
 * License URI: https://opensource.org/license/mit
 * Text Domain: yoolab-maintenance-mode-for-yootheme-pro
 * Domain Path: /languages
 * Requires at least: 7.2
 * Requires PHP: 8.4
 * Update URI: https://github.com/yoolab-dev/yoolab-maintenance-mode-for-yootheme-pro
 */

defined('ABSPATH') || exit();

// WordPress reads the .mo file of the exact language only: German (formal), Mexican Spanish and the like get ours.
add_filter('load_textdomain_mofile', static function ($file, $domain) {
    if ($domain !== 'yoolab-maintenance-mode-for-yootheme-pro' || !is_string($file) || is_file($file) || preg_match('/-(de|es|pt)_\w+\.mo$/D', $file, $language) !== 1) {
        return $file;
    }

    return __DIR__ . '/languages/yoolab-maintenance-mode-for-yootheme-pro-' . ['de' => 'de_DE', 'es' => 'es_ES', 'pt' => 'pt_BR'][$language[1]] . '.mo';
}, 10, 2);

// First and on its own, so a release that breaks can still be replaced from the dashboard. Not in a WordPress.org build.
if (is_file(__DIR__ . '/modules/maintenancemode-wordpress/src/Updates.php')) {
    require_once __DIR__ . '/modules/maintenancemode-wordpress/src/Updates.php';
    (new \MaintenanceMode\Wordpress\Updates(
        plugin_basename(__FILE__),
        'https://github.com/yoolab-dev/yoolab-maintenance-mode-for-yootheme-pro',
        'yoolab-maintenance-mode-for-yootheme-pro',
        'Yoolab Maintenance Mode for YOOtheme Pro',
    ))->register();
}

// Activation may run without YOOtheme Pro active, so nothing here needs it.
register_activation_hook(__FILE__, function ($network_wide) {
    require_once __DIR__ . '/modules/maintenancemode/autoload.php';

    \MaintenanceMode\Wordpress\Capability::grant((bool) $network_wide);
    // Settings outlive a deactivation: with the mode on, activating closes the site.
    if (\MaintenanceMode\Settings::fromArray((new \MaintenanceMode\Wordpress\WordpressPlatform())->storedSettings())->enabled) {
        \MaintenanceMode\Wordpress\PageCaches::purgeLater();
    }
});

// Active for a whole network: a site made later needs its editors' right too. After WordPress has created its roles (10).
add_action('wp_initialize_site', static function (\WP_Site $site): void {
    $network = get_site_option('active_sitewide_plugins');
    $file = __DIR__ . '/modules/maintenancemode-wordpress/src/Capability.php';
    if (is_array($network) && isset($network[plugin_basename(__FILE__)]) && is_file($file)) {
        require_once $file;
        switch_to_blog((int) $site->blog_id);
        \MaintenanceMode\Wordpress\Capability::grant();
        restore_current_blog();
    }
}, 100);

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
add_action('after_setup_theme', function () {
    // YOOtheme Pro is not the active theme: stay inert (the site stays open), tell administrators why.
    if (!class_exists(\YOOtheme\Application::class, false)) {
        add_action('admin_notices', function () {
            if (current_user_can('activate_plugins')) {
                printf(
                    '<div class="notice notice-warning"><p>%s</p></div>',
                    esc_html__('Yoolab Maintenance Mode for YOOtheme Pro does nothing: YOOtheme Pro is not the active theme.', 'yoolab-maintenance-mode-for-yootheme-pro'),
                );
            }
        });

        return;
    }

    // After a fault nobody can decide who sees what: while the mode is on, visitors get a plain "closed" answer instead of
    // the real site. It returns when the site is open or the user may see it. Self-contained: no class of ours can be
    // relied on here. As in Gate, a chosen page that is gone leaves the site open.
    $closed = static function (): void {
        if (current_user_can('yoolab_maintenance_bypass') || current_user_can('manage_options')) {
            return;
        }
        $config = get_theme_mod('config', '{}');
        $config = is_string($config) ? json_decode($config, true) : null;
        $settings = is_array($config) ? $config['yoolab_maintenance'] ?? null : null;
        $id = is_array($settings) && filter_var($settings['enabled'] ?? false, FILTER_VALIDATE_BOOL) ? $settings['page'] ?? 0 : 0;
        $page = is_numeric($id) && $id > 0 ? get_post((int) $id) : null;
        if (!$page instanceof \WP_Post || $page->post_type !== 'page' || !in_array($page->post_status, ['publish', 'private'], true)) {
            return;
        }
        defined('DONOTCACHEPAGE') || define('DONOTCACHEPAGE', true);
        if (!headers_sent()) {
            header('Retry-After: 3600');
            header('X-Robots-Tag: noindex');
        }
        wp_die(esc_html__('The site is closed for now.', 'yoolab-maintenance-mode-for-yootheme-pro'), '', ['response' => 503]);
    };

    try {
        // Requiring a missing file ends the request; no catch would see it.
        is_file(__DIR__ . '/modules/maintenancemode/autoload.php') || throw new \RuntimeException('Missing file: autoload.php');
        require_once __DIR__ . '/modules/maintenancemode/autoload.php';

        \YOOtheme\Application::getInstance()->load(__DIR__ . '/modules/*/bootstrap.php');

        (new \MaintenanceMode\Wordpress\Gate(\YOOtheme\app(\YOOtheme\Config::class), $closed))->register();
    } catch (\Throwable $e) {
        // A damaged installation, an interrupted update for example.
        error_log('maintenancemode ' . json_encode(['event' => 'failed', 'level' => 'error', 'where' => 'boot', 'error' => $e::class, 'message' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        // The same doors as in Gate::register().
        add_action('parse_request', static function () use ($closed): void {
            if (!is_admin() && !wp_doing_cron()) {
                $closed();
            }
        }, PHP_INT_MIN);
        add_action('admin_init', static function () use ($closed): void {
            if (wp_doing_ajax()) {
                $closed();
            }
        }, 0);
        add_action('pre_comment_on_post', $closed);
        add_filter('xmlrpc_methods', static function (mixed $methods) use ($closed): mixed {
            $closed();

            return $methods;
        });
        add_action('admin_notices', function () {
            if (current_user_can('activate_plugins')) {
                printf(
                    '<div class="notice notice-error"><p>%s</p></div>',
                    esc_html__('Yoolab Maintenance Mode could not start. If the mode is on, visitors get a plain "closed" message instead of your page until it works again. The PHP error log has the reason; installing the plugin again usually repairs it.', 'yoolab-maintenance-mode-for-yootheme-pro'),
                );
            }
        });
    }
}, 20);
