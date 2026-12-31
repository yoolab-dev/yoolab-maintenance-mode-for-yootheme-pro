<?php

declare(strict_types=1);

// What Joomla's plugin loader needs of Joomla, for unit tests of services/provider.php and the plugin class: just enough
// to register the plugin and hand it one request. The request's names are in joomla.php.

namespace {
    require_once __DIR__ . '/joomla.php';
    defined('_JEXEC') || define('_JEXEC', 1); // the plugin's files end the request without it
}

namespace Joomla\CMS\Application {
    /** An application that is no web request, the command line for example. */
    final class OtherApplication implements CMSApplicationInterface {}
}

namespace Joomla\CMS\Extension {
    interface PluginInterface {}
}

namespace Joomla\CMS\Installer {
    interface InstallerScriptInterface {}

    final class InstallerAdapter {}
}

namespace Joomla\Event {
    interface SubscriberInterface {}

    final class Priority
    {
        public const MIN = -255;
        public const LOW = -3;
        public const NORMAL = 0;
        public const HIGH = 3;
    }
}

namespace Joomla\Database {
    interface DatabaseAwareInterface {}

    trait DatabaseAwareTrait
    {
        private ?DatabaseInterface $database = null;

        public function setDatabase(DatabaseInterface $db): void
        {
            $this->database = $db;
        }

        protected function getDatabase(): DatabaseInterface
        {
            return $this->database ?? throw new \RuntimeException('Database not set');
        }
    }
}

namespace Joomla\CMS\Plugin {
    use Joomla\CMS\Application\CMSApplicationInterface;
    use Joomla\CMS\Extension\PluginInterface;

    /** Joomla's base class promises any application, or none. */
    abstract class CMSPlugin implements PluginInterface
    {
        private ?CMSApplicationInterface $application = null;

        /** @param array<string, mixed> $config */
        public function __construct(public array $config = []) {}

        public function setApplication(?CMSApplicationInterface $application): void
        {
            $this->application = $application;
        }

        protected function getApplication(): ?CMSApplicationInterface
        {
            return $this->application;
        }
    }

    final class PluginHelper
    {
        public static function getPlugin(string $type, string $name): object
        {
            return (object) ['type' => $type, 'name' => $name, 'params' => '{}'];
        }
    }
}

namespace Joomla\CMS\Event\PageCache {
    final class SetCachingEvent
    {
        /** @var list<bool> */
        public array $results = [];

        public function addResult(bool $result): void
        {
            $this->results[] = $result;
        }
    }
}

namespace Joomla\DI {
    interface ServiceProviderInterface {}

    /** Joomla's container: keeps what a provider registers, and hands out the database a test put there. */
    final class Container
    {
        /** @var array<string, mixed> what a provider registered: a factory, or the object itself */
        public array $factories = [];

        public function set(string $id, mixed $factory): static
        {
            $this->factories[$id] = $factory;

            return $this;
        }

        public function get(string $id): mixed
        {
            return $GLOBALS['joomla_test']['database'] ?? null;
        }
    }
}
