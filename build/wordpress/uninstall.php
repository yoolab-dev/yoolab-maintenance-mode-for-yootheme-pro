<?php
// Removes what the plugin added outside YOOtheme's theme config: the bypass capability on every role, on every site of a
// network. The settings live in the theme config (key `yoolab_maintenance`) and are left for YOOtheme to keep.
// Uses no other file of the plugin: a damaged installation must not stand in the way of its own removal.

defined('WP_UNINSTALL_PLUGIN') || exit();

$maintenancemode_revoke = static function (): void {
    foreach (array_keys(wp_roles()->roles) as $name) {
        get_role((string) $name)?->remove_cap('yoolab_maintenance_bypass'); // Capability::NAME
    }
};

if (is_multisite()) {
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $maintenancemode_site) {
        switch_to_blog($maintenancemode_site);
        $maintenancemode_revoke();
        restore_current_blog();
    }
} else {
    $maintenancemode_revoke();
}
