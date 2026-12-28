<?php
// Removes what the plugin added outside YOOtheme's theme config: the bypass capability on every role.
// The settings live in the theme config (key `yoolab_maintenance`) and are left for YOOtheme to keep.

defined('WP_UNINSTALL_PLUGIN') || exit();

require_once __DIR__ . '/modules/maintenancemode-wordpress/src/Capability.php';

MaintenanceMode\Wordpress\Capability::revoke();
