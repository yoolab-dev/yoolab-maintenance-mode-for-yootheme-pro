<?php
/**
 * Plugin Name: Yoolab Maintenance Mode for YOOtheme Pro
 * Plugin URI: https://github.com/yoolab-dev/yoolab-maintenance-mode-for-yootheme-pro
 * Description: Shows visitors a maintenance or coming-soon page designed in the YOOtheme builder, while people with permission see the real site. Not affiliated with YOOtheme GmbH.
 * Version: {{VERSION}}
 * Author: Lucas C.S.
 * Author URI: https://github.com/lucascouts
 * License: MIT
 * Text Domain: yoolab-maintenance-mode-for-yootheme-pro
 * Requires at least: 6.4
 * Requires PHP: 8.3
 */

defined('ABSPATH') || exit();

use MaintenanceMode\Wordpress\Capability;
use MaintenanceMode\Wordpress\Gate;
use YOOtheme\Application;
use YOOtheme\Config;

use function YOOtheme\app;

// Activation may run without YOOtheme Pro active: load the one class it needs without the autoloader.
require_once __DIR__ . '/modules/maintenancemode-wordpress/src/Capability.php';

register_activation_hook(__FILE__, [Capability::class, 'grant']);

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
add_action('after_setup_theme', function () {
    // YOOtheme Pro is not the active theme: stay inert (the site stays open), tell administrators why.
    if (!class_exists(Application::class, false)) {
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

    require __DIR__ . '/vendor/autoload.php';

    Application::getInstance()->load(__DIR__ . '/modules/*/bootstrap.php');

    (new Gate(app(Config::class)))->register();
}, 20);
