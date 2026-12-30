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

    // A network of three sites; a role remembers the site it was changed on. No site but the last has editors.
    final class FakeRole
    {
        public function __construct(private string $name) {}

        public function add_cap(string $capability): void
        {
            $GLOBALS['mm_granted'][] = "{$GLOBALS['mm_site']}:{$this->name}:{$capability}";
        }
    }

    function get_role(string $name): ?FakeRole
    {
        return $name === 'administrator' || $GLOBALS['mm_site'] === 3 ? new FakeRole($name) : null;
    }

    /**
     * @param array<string, mixed> $args
     * @return list<int>
     */
    function get_sites(array $args): array
    {
        return [1, 2, 3];
    }

    function switch_to_blog(int $id): bool
    {
        $GLOBALS['mm_site'] = $id;

        return true;
    }

    function restore_current_blog(): bool
    {
        $GLOBALS['mm_site'] = 1;

        return true;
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
        if (isset($GLOBALS['mm_fault'])) {
            throw $GLOBALS['mm_fault'];
        }
        $GLOBALS['mm_done'][] = $hook;
    }

    function add_filter(string $hook, mixed $callback, int $priority = 10, int $args = 1): bool
    {
        $GLOBALS['mm_filters'][$hook] = $callback;

        return true;
    }

    function remove_filter(string $hook, mixed $callback, int $priority = 10): bool
    {
        unset($GLOBALS['mm_filters'][$hook]);

        return true;
    }

    /**
     * The functions Updates.php calls, answering from $GLOBALS['wp_test'].
     *
     * @param array<string, mixed> $args
     * @return array{code: int, body: string}|WP_Error
     */
    function wp_safe_remote_get(string $url, array $args = []): array|WP_Error
    {
        $GLOBALS['wp_test']['requests'][] = [$url, $args];

        return $GLOBALS['wp_test']['response'];
    }

    function wp_remote_retrieve_response_code(mixed $response): int|string
    {
        return is_array($response) ? $response['code'] : '';
    }

    function wp_remote_retrieve_body(mixed $response): string
    {
        return is_array($response) ? $response['body'] : '';
    }

    function get_site_transient(string $name): mixed
    {
        return $GLOBALS['wp_test']['transient'] ?? false;
    }

    function download_url(string $url, int $timeout = 300): string|WP_Error
    {
        $GLOBALS['wp_test']['agent'] = ($GLOBALS['mm_filters']['http_headers_useragent'] ?? static fn(): string => 'default')();

        return $GLOBALS['wp_test']['download'];
    }

    function wp_delete_file(string $file): bool
    {
        return unlink($file);
    }

    function esc_url(string $url): string
    {
        return htmlspecialchars($url, ENT_QUOTES);
    }

    function remove_action(string $hook, callable|string $callback, int $priority = 10): bool
    {
        return true;
    }

    function apply_filters(string $hook, mixed $value): mixed
    {
        if (isset($GLOBALS['mm_fault'])) {
            throw $GLOBALS['mm_fault']; // another plugin's callback fails
        }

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
