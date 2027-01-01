<?php

declare(strict_types=1);

defined('_JEXEC') or exit;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use Joomla\Plugin\System\MaintenanceMode\Extension\MaintenanceMode;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(PluginInterface::class, static function (Container $container): PluginInterface {
            $config = [];
            foreach ((array) PluginHelper::getPlugin('system', 'maintenancemode') as $name => $value) {
                $config[(string) $name] = $value;
            }
            $closed = self::closed(...);
            try {
                $plugin = new MaintenanceMode($config, $closed);
                // Joomla's container promises nothing about what it returns.
                $db = $container->get(DatabaseInterface::class);
                $plugin->setDatabase($db instanceof DatabaseInterface ? $db : throw new \UnexpectedValueException('Joomla has no database'));
            } catch (\Throwable $e) { // its file is missing or cut short
                error_log('maintenancemode ' . json_encode(['event' => 'failed', 'level' => 'error', 'where' => 'boot', 'error' => $e::class, 'message' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
                $plugin = self::damaged($config, $closed);
            }
            $plugin->setApplication(Factory::getApplication());

            return $plugin;
        });
    }

    /**
     * After a fault, or with files missing, an offline site stays closed. Pages get Joomla's own offline screen, which needs
     * no help; other formats (com_ajax, feeds, JSON) would still answer, so they are refused here. No other file of ours
     * can be relied on.
     */
    private static function closed(CMSApplication $app): void
    {
        if (!$app instanceof SiteApplication || !$app->get('offline') || $app->getIdentity()?->authorise('core.login.offline')) {
            return;
        }
        $input = $app->getInput();
        if ($input->getCmd('option') !== 'com_ajax' && $input->getCmd('format', 'html') === 'html') {
            return;
        }
        $app->allowCache(false);
        foreach (['Status' => '503', 'Content-Type' => 'application/json; charset=utf-8', 'Retry-After' => '3600', 'X-Robots-Tag' => 'noindex'] as $name => $value) {
            $app->setHeader($name, $value, true);
        }
        $app->sendHeaders();
        echo json_encode(['code' => 'yoolab_maintenance', 'message' => self::message($app)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $app->close();
    }

    /** In the page's language, from the plugin's language file, which Joomla reads. Without it, English. */
    private static function message(SiteApplication $app): string
    {
        $english = 'The site is closed for now.';
        try {
            $language = $app->getLanguage();
            $language?->load('plg_system_maintenancemode', dirname(__DIR__));

            return $language?->hasKey('PLG_SYSTEM_MAINTENANCEMODE_CLOSED') ? Text::_('PLG_SYSTEM_MAINTENANCEMODE_CLOSED') : $english;
        } catch (\Throwable) { // the site must stay closed, whatever the words
            return $english;
        }
    }

    /**
     * Stands in for the plugin when its class cannot be loaded.
     *
     * @param array<string, mixed> $config
     * @param \Closure(CMSApplication): void $closed
     */
    private static function damaged(array $config, \Closure $closed): CMSPlugin
    {
        $plugin = new class ($config) extends CMSPlugin implements SubscriberInterface {
            public ?\Closure $closed = null;

            /** @return array<string, array{string, int}> */
            public static function getSubscribedEvents(): array
            {
                return ['onAfterRoute' => ['onAfterRoute', Priority::HIGH]];
            }

            public function onAfterRoute(): void
            {
                // The base class promises any application, or none; this event comes from a web request.
                $app = $this->getApplication();
                $app instanceof CMSApplication || throw new \UnexpectedValueException('Joomla has no web application');
                $this->closed === null || ($this->closed)($app);
            }
        };
        $plugin->closed = $closed;

        return $plugin;
    }
};
