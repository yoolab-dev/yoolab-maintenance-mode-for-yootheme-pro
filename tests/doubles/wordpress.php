<?php

declare(strict_types=1);

// The few WordPress and YOOtheme names the WordPress gate touches while it decides, for unit tests: an
// anonymous front-end visitor on a site whose page 9 is the maintenance page.

namespace YOOtheme {
    if (!class_exists(Config::class)) {
        class Config
        {
            /** @param array<string, mixed> $values */
            public function __construct(private array $values = []) {}

            public function get(string $key, mixed $default = null): mixed
            {
                return $this->values[$key] ?? $default;
            }
        }
    }
}

namespace {
    class WP
    {
        /** @var array<string, mixed> */
        public array $query_vars = [];
        public string $request = '';
    }

    class WP_REST_Request
    {
        public function get_route(): string
        {
            return '/wp/v2/posts';
        }
    }

    class WP_Error
    {
        public function __construct(public string $code = '', public string $message = '', public mixed $data = '') {}
    }

    function __(string $text, string $domain = 'default'): string
    {
        return $text;
    }

    class WP_Post
    {
        public int $ID = 9;
        public string $post_type = 'page';
        public string $post_status = 'publish';
    }

    function get_post(int $id): ?WP_Post
    {
        return $id === 9 ? new WP_Post() : null;
    }

    function current_user_can(string $capability): bool
    {
        return in_array($capability, $GLOBALS['mm_capabilities'] ?? [], true);
    }

    function is_admin(): bool
    {
        return false;
    }

    function wp_doing_cron(): bool
    {
        return false;
    }

    function wp_doing_ajax(): bool
    {
        return $GLOBALS['mm_doing_ajax'] ?? false;
    }

    function home_url(string $path = ''): string
    {
        return 'https://example.test/blog' . $path;
    }

    function esc_html__(string $text, string $domain = 'default'): string
    {
        return $text;
    }

    /** @param array<string, mixed> $args */
    function wp_die(string $message = '', string $title = '', array $args = []): never
    {
        throw new RuntimeException($message, $args['response'] ?? 500);
    }

    function sanitize_text_field(string $text): string
    {
        return trim(strip_tags($text));
    }

    function add_action(string $hook, mixed $callback, int $priority = 10, int $args = 1): bool
    {
        $GLOBALS['mm_actions'][$hook][] = $callback;
        $GLOBALS['mm_priorities'][$hook][] = $priority;

        return true;
    }

    function do_action(string $hook, mixed ...$args): void
    {
        $GLOBALS['mm_done'][] = $hook;
    }

    function add_filter(string $hook, mixed $callback, int $priority = 10, int $args = 1): bool
    {
        return true;
    }

    function remove_action(string $hook, callable|string $callback, int $priority = 10): bool
    {
        return true;
    }

    function apply_filters(string $hook, mixed $value): mixed
    {
        return $value;
    }

    function wp_unslash(mixed $value): mixed
    {
        return is_string($value) ? stripslashes($value) : $value;
    }

    function sanitize_key(string $key): string
    {
        return (string) preg_replace('/[^a-z0-9_\-]/', '', strtolower($key));
    }

    function get_temp_dir(): string
    {
        return sys_get_temp_dir();
    }
}
