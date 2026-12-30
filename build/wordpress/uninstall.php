<?php
// Removes what the plugin added outside YOOtheme's theme config: the bypass capability on every role.
// The settings live in the theme config (key `yoolab_maintenance`) and are left for YOOtheme to keep.
// Uses no other file of the plugin: a damaged installation must not stand in the way of its own removal.

defined('WP_UNINSTALL_PLUGIN') || exit();

foreach (array_keys(wp_roles()->roles) as $name) {
    get_role((string) $name)?->remove_cap('yoolab_maintenance_bypass'); // Capability::NAME
}
