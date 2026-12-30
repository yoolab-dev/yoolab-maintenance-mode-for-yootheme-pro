<?php

declare(strict_types=1);

namespace MaintenanceMode\Listener;

use MaintenanceMode\Guard;
use MaintenanceMode\Settings;
use YOOtheme\Config;

/**
 * `theme.init`: fills in the plugin's own key of `~theme` with its defaults, so the customizer shows
 * them. Only that key is touched. Not through `theme.defaults`: on Joomla, YOOtheme builds that after
 * this module loads and a root-level config merge dropped YOOtheme's own defaults (customizer HTTP
 * 500); on WordPress the `theme` bootstrap key is read before this module loads.
 */
final class ThemeDefaults
{
    public function __construct(private Config $config) {}

    public function handle(): void
    {
        Guard::run('theme_defaults', function (): void {
            $key = '~theme.' . Settings::KEY;
            $stored = $this->config->get($key);
            $this->config->set($key, array_replace(Settings::defaults(), is_array($stored) ? $stored : []));
        });
    }
}
