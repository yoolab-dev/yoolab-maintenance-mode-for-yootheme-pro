<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\MaintenanceMode\Extension;

defined('_JEXEC') or exit;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\CMS\Event\Content\BeforeDisplayEvent;
use Joomla\CMS\Event\Module\AfterCleanModuleListEvent;
use Joomla\CMS\Event\PageCache\SetCachingEvent;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use MaintenanceMode\Guard;
use MaintenanceMode\Joomla\Gate;
use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
final class MaintenanceMode extends CMSPlugin implements SubscriberInterface, DatabaseAwareInterface
{
    use DatabaseAwareTrait;

    private ?Gate $gate = null;

    /** Joomla's own switch as it was before the gate; the gate turns it off while it serves the chosen article. */
    private bool $offline = false;

    /** Null until the plugin's files were looked at; false = damaged, an offline site is Joomla's business then. */
    private ?bool $ready = null;

    /**
     * @param array<string, mixed> $config
     * @param \Closure(CMSApplication): void $closed keeps an offline site closed without any class of ours (services/provider.php)
     */
    public function __construct(array $config, private readonly \Closure $closed)
    {
        parent::__construct($config);
    }

    /** @return array<string, string|array{string, int}> */
    public static function getSubscribedEvents(): array
    {
        return [
            // YOOtheme boots at onAfterInitialise with Priority::HIGH; run right after it.
            'onAfterInitialise' => ['onAfterInitialise', Priority::NORMAL],
            // Before other system plugins act on the routed request (page cache, SEF rewrites).
            'onAfterRoute' => ['onAfterRoute', Priority::HIGH],
            // Dispatched by Joomla's page cache plugin before it serves or stores a page.
            'onPageCacheSetCaching' => 'onPageCacheSetCaching',
            // YOOtheme builds ~theme here at priority 50 (higher runs first): hide header/footer after it.
            'onAfterInitialiseDocument' => ['onAfterInitialiseDocument', Priority::LOW],
            // Before Joomla's "Page Navigation" plugin.
            'onContentBeforeDisplay' => ['onContentBeforeDisplay', Priority::HIGH],
            // After other plugins have added their modules.
            'onAfterCleanModuleList' => ['onAfterCleanModuleList', Priority::MIN],
        ];
    }

    public function onAfterInitialise(): void
    {
        // YOOtheme Pro is not installed: stay inert.
        if (class_exists(Application::class, false) && $this->ready()) {
            Guard::run('modules', static fn() => Application::getInstance()->load(dirname(__DIR__, 2) . '/modules/*/bootstrap.php'));
        }
    }

    public function onAfterRoute(): void
    {
        $app = $this->app();
        if (!$this->ready()) {
            ($this->closed)($app);

            return;
        }

        // Administrator pages (the user is known by now): warn when visitors would get the plain screen.
        // YOOtheme is not booted on most of them, and the warning does not need it.
        if ($app->isClient('administrator')) {
            Guard::run('admin_warning', fn() => $this->warn($app));

            return;
        }
        if (!$app instanceof SiteApplication || !class_exists(Application::class, false)) {
            return;
        }

        $this->offline = (bool) $app->get('offline');
        $this->guarded('route', function () use ($app): void {
            $this->gate = new Gate($app, $this->getDatabase(), $app->getDispatcher());
            $this->gate->handle();
        });
    }

    private function warn(CMSApplication $app): void
    {
        if ($app->getInput()->getCmd('option') === 'com_ajax' || $app->getInput()->getCmd('format', 'html') !== 'html'
            || !$app->getIdentity()?->authorise('core.admin')) {
            return;
        }
        $warning = Gate::adminWarning($this->getDatabase(), $app);
        if ($warning !== null) {
            $app->enqueueMessage($warning, 'warning');
        }
    }

    /** The chosen article is never served from, nor stored in, Joomla's page cache. */
    public function onPageCacheSetCaching(SetCachingEvent $event): void
    {
        if ($this->gate?->serving() !== null) {
            $event->addResult(false);
        }
    }

    public function onAfterInitialiseDocument(): void
    {
        $this->guarded('hide_header', fn() => $this->gate?->hideChrome());
    }

    public function onContentBeforeDisplay(BeforeDisplayEvent $event): void
    {
        $this->guarded('hide_navigation', fn() => $this->gate?->hideNavigation($event));
    }

    public function onAfterCleanModuleList(AfterCleanModuleListEvent $event): void
    {
        if ($this->gate === null) {
            return;
        }
        try {
            $this->gate->hideModules($event);
        } catch (\Throwable $e) {
            // Joomla has chosen the template by now, so its offline screen is no way out: show no module at all.
            Guard::log('hide_modules', $e);
            $event->updateModules([]);
        }
    }

    /** After a fault nobody knows what this visitor may see: back to Joomla's own switch, so an offline site stays closed. */
    private function guarded(string $where, \Closure $run): void
    {
        try {
            $run();
        } catch (\Throwable $e) {
            Guard::log($where, $e);
            $this->gate = null;
            $app = $this->app();
            if ($this->offline) {
                $app->set('offline', true);
            }
            ($this->closed)($app);
        }
    }

    /** The application of a web request. The base class promises less: any application, or none. */
    private function app(): CMSApplication
    {
        $app = $this->getApplication();

        return $app instanceof CMSApplication ? $app : throw new \UnexpectedValueException('Joomla has no web application');
    }

    private function ready(): bool
    {
        if ($this->ready !== null) {
            return $this->ready;
        }
        try {
            $file = dirname(__DIR__, 2) . '/modules/maintenancemode/autoload.php';
            // Requiring a missing file ends the request; no catch would see it.
            is_file($file) || throw new \RuntimeException('Missing file: autoload.php');
            require_once $file;

            return $this->ready = true;
        } catch (\Throwable $e) {
            error_log('maintenancemode ' . json_encode(['event' => 'failed', 'level' => 'error', 'where' => 'boot', 'error' => $e::class, 'message' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));

            return $this->ready = false;
        }
    }
}
