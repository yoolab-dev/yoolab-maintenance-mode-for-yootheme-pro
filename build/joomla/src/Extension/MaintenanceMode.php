<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\MaintenanceMode\Extension;

defined('_JEXEC') or exit;

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\CMS\Event\Content\BeforeDisplayEvent;
use Joomla\CMS\Event\Module\AfterCleanModuleListEvent;
use Joomla\CMS\Event\PageCache\SetCachingEvent;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use MaintenanceMode\Joomla\Gate;
use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
final class MaintenanceMode extends CMSPlugin implements SubscriberInterface, DatabaseAwareInterface
{
    use DatabaseAwareTrait;

    private ?Gate $gate = null;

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
        if (!class_exists(Application::class, false)) {
            return;
        }

        Application::getInstance()->load(dirname(__DIR__, 2) . '/modules/*/bootstrap.php');
    }

    public function onAfterRoute(): void
    {
        $app = $this->getApplication();

        // Administrator pages (the user is known by now): warn when visitors would get the plain screen.
        // YOOtheme is not booted on most of them, and the warning does not need it.
        if ($app->isClient('administrator')) {
            if ($app->getInput()->getCmd('option') !== 'com_ajax' && $app->getInput()->getCmd('format', 'html') === 'html'
                && $app->getIdentity()?->authorise('core.admin')) {
                $warning = Gate::adminWarning($this->getDatabase(), $app);
                if ($warning !== null) {
                    $app->enqueueMessage($warning, 'warning');
                }
            }

            return;
        }
        if (!$app instanceof SiteApplication || !class_exists(Application::class, false)) {
            return;
        }

        $this->gate = new Gate($app, $this->getDatabase(), $this->getDispatcher());
        $this->gate->handle();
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
        $this->gate?->hideChrome();
    }

    public function onContentBeforeDisplay(BeforeDisplayEvent $event): void
    {
        $this->gate?->hideNavigation($event);
    }

    public function onAfterCleanModuleList(AfterCleanModuleListEvent $event): void
    {
        $this->gate?->hideModules($event);
    }
}
