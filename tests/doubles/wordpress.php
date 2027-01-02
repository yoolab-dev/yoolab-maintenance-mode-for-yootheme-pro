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

            public function set(string $key, mixed $value): static
            {
                $this->values[$key] = $value;

                return $this;
            }
        }
    }

    interface Translator
    {
        public function getLocale(): string;

        public function addResource(mixed $resource, ?string $locale = null): static;

        /** @param array<string, string> $parameters */
        public function trans(string $id, array $parameters = [], ?string $locale = null): string;
    }
}

namespace MaintenanceMode\Tests {
    /** YOOtheme's translator: reads a file like YOOtheme, and ends with an error on one that is no list of texts. */
    final class FakeTranslator implements \YOOtheme\Translator
    {
        /** @var list<string> */
        public array $files = [];

        /** @var array<string, string> */
        private array $strings = [];

        public function __construct(private readonly string $locale = 'en_US') {}

        public function getLocale(): string
        {
            return $this->locale;
        }

        public function addResource(mixed $resource, ?string $locale = null): static
        {
            $this->files[] = basename((string) $resource);
            $this->strings = array_replace($this->strings, json_decode((string) file_get_contents($resource), true));

            return $this;
        }

        public function trans(string $id, array $parameters = [], ?string $locale = null): string
        {
            return strtr($this->strings[$id] ?? $id, $parameters);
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

    // Kept where the doubles of the shared UpdatesTest keep theirs: in a run of all files the gate, which lives in the
    // namespace of Updates, calls those; in a run of one file it calls these.
    function add_filter(string $hook, callable $callback, int $priority = 10, int $args = 1): bool
    {
        $GLOBALS['wp_test']['filters'][$hook] = $callback;

        return true;
    }

    function remove_filter(string $hook, callable $callback, int $priority = 10): bool
    {
        unset($GLOBALS['wp_test']['filters'][$hook]);

        return true;
    }

    /**
     * @param array<string, mixed> $robots
     * @return array<string, mixed>
     */
    function wp_robots_no_robots(array $robots): array
    {
        return ['noindex' => true] + $robots;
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
