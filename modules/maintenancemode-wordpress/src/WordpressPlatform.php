<?php

declare(strict_types=1);

namespace MaintenanceMode\Wordpress;

use MaintenanceMode\Log;
use MaintenanceMode\Platform;
use MaintenanceMode\Request;
use MaintenanceMode\Settings;

final class WordpressPlatform implements Platform
{
    public function cms(): string
    {
        return 'wordpress';
    }

    public function pages(int $limit): array
    {
        $pages = [];
        foreach (get_posts(['post_type' => 'page', 'post_status' => ['publish', 'private'], 'numberposts' => $limit, 'orderby' => 'title', 'order' => 'ASC', 'suppress_filters' => true]) as $post) {
            $pages[$post->ID] = $post->post_title . ($post->post_status === 'private' ? ' (private)' : '');
        }

        return $pages;
    }

    public function previewUrl(): string
    {
        return add_query_arg([Request::PREVIEW => '1'], home_url('/'));
    }

    public function storedSettings(): mixed
    {
        $config = json_decode((string) get_theme_mod('config', '{}'), true);

        return is_array($config) ? ($config[Settings::KEY] ?? null) : null;
    }

    /**
     * Page-cache plugins serve stored HTML before WordPress loads, so a switch is invisible until they
     * purge. Runs at shutdown, after YOOtheme has stored the new config: a purge before that could be
     * refilled with the old state by a request in between.
     */
    public function settingsChanged(): void
    {
        add_action('shutdown', [self::class, 'purgePageCaches']);
    }

    /** APIs as published by each plugin; each call only when that plugin is active. */
    public static function purgePageCaches(): void
    {
        $purged = [];
        if (defined('LSCWP_V')) {
            do_action('litespeed_purge_all');
            $purged[] = 'LiteSpeed Cache';
        }
        foreach ([
            'WP Rocket' => 'rocket_clean_domain',
            'W3 Total Cache' => 'w3tc_flush_all',
            'WP Super Cache' => 'wp_cache_clear_cache',
            'FlyingPress' => ['FlyingPress\\Purge', 'purge_pages'],
        ] as $name => $callback) {
            if (is_callable($callback)) {
                $callback();
                $purged[] = $name;
            }
        }
        Log::write('INFO', 'page_caches_purged', ['plugins' => $purged]);
    }
}
