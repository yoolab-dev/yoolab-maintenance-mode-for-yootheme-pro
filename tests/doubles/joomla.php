<?php

declare(strict_types=1);

// The few Joomla names the Joomla gate touches while it decides, for unit tests: an anonymous visitor on
// an offline site whose article 9 is the maintenance page.

namespace Joomla\Database {
    final class ParameterType
    {
        public const INTEGER = 'int';
    }

    interface QueryInterface {}

    interface DatabaseInterface {}

    /** Joomla's own drivers extend this. On Joomla 5.4 only they have createQuery(), the interface has not. */
    abstract class DatabaseDriver implements DatabaseInterface
    {
        abstract public function createQuery(): QueryInterface;
    }
}

namespace Joomla\CMS {
    /** Hands out, as Joomla's container does, whatever a test put there: `$GLOBALS['joomla_test']['database']`. */
    final class Factory
    {
        public static function getApplication(): mixed
        {
            return $GLOBALS['joomla_test']['application'] ?? null;
        }

        public static function getContainer(): object
        {
            return new class {
                public function get(string $id): mixed
                {
                    return $GLOBALS['joomla_test']['database'] ?? null;
                }
            };
        }
    }
}

namespace Joomla\Event {
    class Event
    {
        /** @param array<string, mixed> $arguments */
        public function __construct(private string $name, private array $arguments = []) {}

        public function getArgument(string $name): mixed
        {
            return $this->arguments[$name] ?? null;
        }

        public function setArgument(string $name, mixed $value): static
        {
            $this->arguments[$name] = $value;

            return $this;
        }
    }

    interface DispatcherInterface {}
}

namespace Joomla\CMS\Event\Module {
    final class AfterCleanModuleListEvent
    {
        /** @param list<object> $modules */
        public function __construct(private array $modules) {}

        /** @return list<object> */
        public function getModules(): array
        {
            return $this->modules;
        }

        /** @param list<object> $modules */
        public function updateModules(array $modules): static
        {
            $this->modules = $modules;

            return $this;
        }
    }
}

namespace Joomla\CMS\Event\Content {
    final class BeforeDisplayEvent
    {
        public function __construct(private object $params) {}

        public function getParams(): object
        {
            return $this->params;
        }
    }
}

namespace Joomla\CMS\Access {
    final class Access
    {
        /** @return list<int> */
        public static function getAuthorisedViewLevels(int $userId): array
        {
            return [1, 5]; // Public and Guest
        }
    }
}

namespace Joomla\CMS\Language {
    class Language
    {
        /** @var array<string, string> what Joomla has read so far */
        private array $strings = [];

        public function __construct(private readonly string $tag = 'en-GB') {}

        public function getTag(): string
        {
            return $this->tag;
        }

        public function hasKey(string $key): bool
        {
            return isset($this->strings[$key]);
        }

        public function text(string $key): string
        {
            return $this->strings[$key] ?? $key;
        }

        /** Like Joomla: the file in English first, then in the language. */
        public function read(string $folder, string $file): void
        {
            foreach (['en-GB', $this->tag] as $tag) {
                if (is_file("{$folder}/language/{$tag}/{$file}")) {
                    $this->strings = array_replace($this->strings, str_replace('\\"', '"', parse_ini_file("{$folder}/language/{$tag}/{$file}", false, INI_SCANNER_RAW) ?: []));
                }
            }
        }

        public function load(string $extension, string $path): bool
        {
            $this->read($path, "{$extension}.ini");

            return true;
        }
    }

    final class Text
    {
        public static function _(string $key): string
        {
            return \Joomla\CMS\Factory::getApplication()?->getLanguage()?->text($key) ?? $key;
        }
    }

    final class Multilanguage
    {
        public static bool $enabled = false;

        public static function isEnabled(): bool
        {
            return self::$enabled;
        }
    }
}

namespace Joomla\CMS\Application {
    interface CMSApplicationInterface {}

    class CMSApplication implements CMSApplicationInterface {}

    class SiteApplication extends CMSApplication
    {
        /** @var array<string, string> */
        public array $headers = [];

        /** @var array<string, mixed> Joomla's configuration: an offline site */
        public array $config = ['offline' => true];

        /** @var array<string, mixed> what the plugin changed in that configuration, for this request */
        public array $changed = [];

        /** Who asks: nobody is signed in. */
        public ?object $identity = null;

        /** Whether the request was ended. */
        public bool $closed = false;

        /** Null = an application that has not started yet: Joomla's own code declares "a language, or none". */
        public ?\Joomla\CMS\Language\Language $language;

        private object $menu;

        public function __construct(private object $input, ?object $menu = null)
        {
            $this->language = new \Joomla\CMS\Language\Language();
            // A site always has a menu; this one has no item for the address and no home item.
            $this->menu = $menu ?? new class {
                public function getActive(): null
                {
                    return null;
                }

                public function getDefault(string $language = '*'): null
                {
                    return null;
                }
            };
        }

        public function getInput(): object
        {
            return $this->input;
        }

        public function get(string $key, mixed $default = null): mixed
        {
            return $this->config[$key] ?? $default;
        }

        public function set(string $key, mixed $value): void
        {
            $this->changed[$key] = $value;
        }

        public function getIdentity(): ?object
        {
            return $this->identity;
        }

        public function isClient(string $name): bool
        {
            return $name === 'site';
        }

        public function getMenu(): object
        {
            return $this->menu;
        }

        public function getLanguage(): ?\Joomla\CMS\Language\Language
        {
            return $this->language;
        }

        public function allowCache(bool $allow): void {}

        public function setHeader(string $name, string $value, bool $replace = false): void
        {
            $this->headers[$name] = $value;
        }

        public function sendHeaders(): void {}

        public function close(): void
        {
            $this->closed = true;
        }
    }
}

namespace MaintenanceMode\Tests {
    /** Joomla's Input: the filters the gate asks for, as Joomla\Filter\InputFilter applies them. */
    final class FakeInput
    {
        /** @param array<string, mixed> $data */
        public function __construct(public array $data) {}

        public function getCmd(string $name, mixed $default = null): mixed
        {
            return isset($this->data[$name]) ? self::clean($this->data[$name], static fn(string $v): string => ltrim((string) preg_replace('/[^A-Z0-9_\.-]/i', '', $v), '.')) : $default;
        }

        /** Joomla's getCmd() is this call with the filter "cmd". */
        public function get(string $name, mixed $default = null, string $filter = 'cmd'): mixed
        {
            return match (strtolower($filter)) {
                'cmd' => $this->getCmd($name, $default),
                'string' => $this->getString($name, $default),
                default => $this->getRaw($name, $default),
            };
        }

        public function getString(string $name, mixed $default = null): mixed
        {
            return isset($this->data[$name]) ? self::clean($this->data[$name], strip_tags(...)) : $default;
        }

        public function getRaw(string $name, mixed $default = null): mixed
        {
            return $this->data[$name] ?? $default;
        }

        public function set(string $name, mixed $value): void
        {
            $this->data[$name] = $value;
        }

        /** @param \Closure(string): string $filter */
        private static function clean(mixed $value, \Closure $filter): mixed
        {
            return is_array($value) ? array_map(static fn(mixed $v): mixed => self::clean($v, $filter), $value) : $filter((string) $value);
        }
    }

    final class FakeMenu
    {
        public function __construct(public object $active) {}

        public function getActive(): object
        {
            return $this->active;
        }

        public function getDefault(string $language = '*'): object
        {
            return (object) ['id' => '101', 'home' => 1, 'query' => []];
        }

        public function setActive(int $id): void
        {
            $this->active = (object) ['id' => $id];
        }
    }

    /** Joomla's Registry, as far as the gate uses it. */
    final class FakeParams
    {
        /** @var array<string, mixed> */
        public array $values = [];

        public function set(string $key, mixed $value): mixed
        {
            return $this->values[$key] = $value;
        }
    }

    /** A query that takes every call and remembers nothing but who made it. */
    final class FakeQuery implements \Joomla\Database\QueryInterface
    {
        public function __construct(public string $madeBy = '') {}

        /** @param list<mixed> $arguments */
        public function __call(string $name, array $arguments): static
        {
            return $this;
        }

        public function bind(string $key, mixed &$value, string $type = 'string'): static
        {
            return $this;
        }
    }

    /** A database that is no driver of Joomla's: all that Joomla 5.4's interface promises for a new query is getQuery(true). */
    final class BareDatabase implements \Joomla\Database\DatabaseInterface
    {
        public function getQuery(bool $new = false): FakeQuery
        {
            return new FakeQuery('getQuery(' . var_export($new, true) . ')');
        }

        /** @param string|list<string> $name */
        public function quoteName(string|array $name, ?string $as = null): mixed
        {
            return ['`' . (is_string($name) ? $name : '') . '`', $as];
        }
    }

    final class FakeDatabase extends \Joomla\Database\DatabaseDriver
    {
        /** What loadAssocList() answers: Joomla declares "mixed". */
        public mixed $rows = [];

        /**
         * @param array<string, mixed> $settings
         * @param array<string, mixed>|null $article what differs from an article everyone may read; null = no such article
         */
        public function __construct(private array $settings = [], private ?array $article = []) {}

        public function createQuery(): FakeQuery
        {
            return new FakeQuery('createQuery');
        }

        public function quoteName(string|array $name, string|array|null $as = null): string|array
        {
            return is_string($name) && is_string($as) ? "{$name} AS {$as}" : $name;
        }

        public function loadAssocList(): mixed
        {
            return $this->rows;
        }

        public function setQuery(object $query, int $offset = 0, int $limit = 0): static
        {
            return $this;
        }

        public function loadResult(): string
        {
            return (string) json_encode(['config' => json_encode(['yoolab_maintenance' => ['page' => 9] + $this->settings])]);
        }

        /** @return array<string, mixed>|null */
        public function loadAssoc(): ?array
        {
            return $this->article === null ? null
                : $this->article + ['state' => '1', 'access' => '1', 'language' => '*', 'publish_up' => null, 'publish_down' => null, 'category_state' => '1', 'category_access' => '1'];
        }
    }

    /** Adds the rules a site's developer would add. */
    final class FakeDispatcher implements \Joomla\Event\DispatcherInterface
    {
        /** @param list<array<string, string>> $rules */
        public function __construct(private array $rules = []) {}

        public function dispatch(string $name, \Joomla\Event\Event $event): \Joomla\Event\Event
        {
            return $event->setArgument('rules', [...$event->getArgument('rules'), ...$this->rules]);
        }
    }
}
