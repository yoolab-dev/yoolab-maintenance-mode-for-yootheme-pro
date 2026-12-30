<?php

declare(strict_types=1);

namespace MaintenanceMode\Wordpress;

use MaintenanceMode\Log;

/**
 * Page-cache plugins serve stored HTML before WordPress loads, so a page stored while the site was open
 * stays readable after it closes. Every way the site can close must therefore empty them: saving the
 * settings, activating this plugin with the mode on, and bringing back the chosen page.
 */
final class PageCaches
{
    /**
     * At shutdown, once the change is stored: a purge before that could be refilled with the old state by a
     * request in between. First at shutdown: LiteSpeed Cache sends the purge as a response header at priority 0,
     * and a later purge waits for the next request that reaches PHP, which visitors of stored pages never make.
     */
    public static function purgeLater(): void
    {
        add_action('shutdown', [self::class, 'purge'], PHP_INT_MIN);
    }

    /** APIs as published by each plugin; each call only when that plugin is active. */
    public static function purge(): void
    {
        $purged = [];
        // Plugins whose API is an action.
        foreach ([
            'LiteSpeed Cache' => ['LSCWP_V', 'litespeed_purge_all'],
            'Cache Enabler' => ['CACHE_ENABLER_VERSION', 'cache_enabler_clear_site_cache'],
            'Breeze' => ['BREEZE_VERSION', 'breeze_clear_all_cache'],
            'Hummingbird' => ['WPHB_VERSION', 'wphb_clear_page_cache'],
        ] as $name => [$constant, $action]) {
            if (defined($constant)) {
                self::one($name, static fn() => do_action($action), $purged);
            }
        }
        foreach ([
            'WP Rocket' => 'rocket_clean_domain',
            'W3 Total Cache' => 'w3tc_flush_all',
            'WP Super Cache' => 'wp_cache_clear_cache',
            'WP Fastest Cache' => 'wpfc_clear_all_cache',
            'WP-Optimize' => 'wpo_cache_flush',
            'FlyingPress' => ['FlyingPress\\Purge', 'purge_pages'],
        ] as $name => $callback) {
            if (is_callable($callback)) {
                self::one($name, $callback, $purged);
            }
        }
        Log::write('INFO', 'page_caches_purged', ['plugins' => $purged]);
    }

    /**
     * One plugin that fails must not keep the pages of the others.
     *
     * @param list<string> $purged names of the plugins emptied so far
     */
    private static function one(string $name, callable $purge, array &$purged): void
    {
        // No class here that 0.1.x lacks: its activation hook, still in memory during an update, ends up here.
        try {
            $purge();
            $purged[] = $name;
        } catch (\Throwable $e) {
            Log::write('ERROR', 'purge_failed', ['cache' => $name, 'error' => $e::class, 'at' => basename($e->getFile()) . ':' . $e->getLine()]);
        }
    }
}
