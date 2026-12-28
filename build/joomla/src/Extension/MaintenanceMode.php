<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\MaintenanceMode\Extension;

defined('_JEXEC') or exit;

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use MaintenanceMode\Joomla\Gate;
use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
final class MaintenanceMode extends CMSPlugin implements SubscriberInterface, DatabaseAwareInterface
{
    use DatabaseAwareTrait;

    public static function getSubscribedEvents(): array
    {
        return [
            // YOOtheme boots at onAfterInitialise with Priority::HIGH; run right after it.
            'onAfterInitialise' => ['onAfterInitialise', Priority::NORMAL],
            // Before other system plugins act on the routed request (page cache, SEF rewrites).
            'onAfterRoute' => ['onAfterRoute', Priority::HIGH],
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
        if (!$app instanceof SiteApplication || !class_exists(Application::class, false)) {
            return;
        }

        (new Gate($app, $this->getDatabase(), $this->getDispatcher()))->handle();
    }
}
