<?php

declare(strict_types=1);

namespace MaintenanceMode\Wordpress;

/**
 * Who sees the real site while it is closed: this capability, granted to Administrator and Editor on
 * activation. Owners can give it to other roles with any role editor. `manage_options` always passes
 * too, so a site whose roles were changed cannot lock its own administrators out of the front end.
 *
 * Loaded by the entry file without the autoloader (activation may run without YOOtheme).
 */
final class Capability
{
    public const NAME = 'yoolab_maintenance_bypass';

    /** Roles that get the capability on activation. */
    public const ROLES = ['administrator', 'editor'];

    public static function grant(): void
    {
        foreach (self::ROLES as $name) {
            get_role($name)?->add_cap(self::NAME);
        }
    }

    /** Removes it from every role (uninstall). */
    public static function revoke(): void
    {
        foreach (array_keys(wp_roles()->roles) as $name) {
            get_role((string) $name)?->remove_cap(self::NAME);
        }
    }

    public static function current(): bool
    {
        return current_user_can(self::NAME) || current_user_can('manage_options');
    }
}
