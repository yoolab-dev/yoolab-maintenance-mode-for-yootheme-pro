<?php

declare(strict_types=1);

// The few Joomla names the Joomla gate touches while it decides, for unit tests: an anonymous visitor on
// an offline site whose article 9 is the maintenance page.

namespace Joomla\Database {
    final class ParameterType
    {
        public const INTEGER = 'int';
    }

    interface DatabaseInterface {}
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
    class CMSApplication {}

    class SiteApplication extends CMSApplication
    {
        /** @var array<string, string> */
        public array $headers = [];

        public function __construct(private object $input, private ?object $menu = null) {}

        public function getInput(): object
        {
            return $this->input;
        }

        public function get(string $key): mixed
        {
            return $key === 'offline' ? true : null;
        }

        public function set(string $key, mixed $value): void {}

        public function getIdentity(): null
        {
            return null;
        }

        public function getMenu(): ?object
        {
            return $this->menu;
        }

        public function getLanguage(): object
        {
            return new class {
                public function getTag(): string
                {
                    return 'en-GB';
                }
            };
        }

        public function allowCache(bool $allow): void {}

        public function setHeader(string $name, string $value, bool $replace = false): void
        {
            $this->headers[$name] = $value;
        }

        public function sendHeaders(): void {}

        public function close(): void {}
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

    final class FakeDatabase implements \Joomla\Database\DatabaseInterface
    {
        /**
         * @param array<string, mixed> $settings
         * @param array<string, mixed>|null $article what differs from an article everyone may read; null = no such article
         */
        public function __construct(private array $settings = [], private ?array $article = []) {}

        public function createQuery(): object
        {
            return new class {
                /** @param list<mixed> $arguments */
                public function __call(string $name, array $arguments): static
                {
                    return $this;
                }

                public function bind(string $key, mixed &$value, string $type = 'string'): static
                {
                    return $this;
                }
            };
        }

        public function quoteName(string|array $name, string|array|null $as = null): string|array
        {
            return $name;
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
