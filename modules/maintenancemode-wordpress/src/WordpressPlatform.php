<?php

declare(strict_types=1);

namespace MaintenanceMode\Wordpress;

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
            /* translators: %s: title of a page */
            $pages[$post->ID] = $post->post_status === 'private' ? sprintf(__('%s (private)', 'yoolab-maintenance-mode-for-yootheme-pro'), $post->post_title) : $post->post_title;
        }

        return $pages;
    }

    public function previewUrl(): string
    {
        return add_query_arg([Request::PREVIEW => '1'], home_url('/'));
    }

    public function storedSettings(): mixed
    {
        // No class here that 0.1.x lacks: its activation hook, still in memory during an update, calls this.
        $config = get_theme_mod('config', '{}');
        $config = is_string($config) ? json_decode($config, true) : null;

        return is_array($config) ? ($config[Settings::KEY] ?? null) : null;
    }

    public function settingsChanged(): void
    {
        PageCaches::purgeLater();
    }
}
