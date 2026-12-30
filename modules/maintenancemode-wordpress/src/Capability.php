<?php

declare(strict_types=1);

namespace MaintenanceMode\Wordpress;

/**
 * Who sees the real site while it is closed: this capability, granted to Administrator and Editor on
 * activation. Owners can give it to other roles with any role editor. `manage_options` always passes
 * too, so a site whose roles were changed cannot lock its own administrators out of the front end.
 * uninstall.php takes it away again.
 */
final class Capability
{
    public const NAME = 'yoolab_maintenance_bypass';

    /** Roles that get the capability on activation. */
    public const ROLES = ['administrator', 'editor'];

    /** @param bool $network on every site of the network: each site keeps roles of its own */
    public static function grant(bool $network = false): void
    {
        if ($network) {
            foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $site) {
                switch_to_blog($site);
                self::grant();
                restore_current_blog();
            }

            return;
        }
        foreach (self::ROLES as $name) {
            get_role($name)?->add_cap(self::NAME);
        }
    }

    public static function current(): bool
    {
        return current_user_can(self::NAME) || current_user_can('manage_options');
    }
}
