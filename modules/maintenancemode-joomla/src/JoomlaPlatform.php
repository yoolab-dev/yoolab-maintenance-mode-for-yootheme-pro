<?php

declare(strict_types=1);

namespace MaintenanceMode\Joomla;

use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use MaintenanceMode\Platform;
use MaintenanceMode\Request;
use MaintenanceMode\Settings;
use MaintenanceMode\Typed;

final class JoomlaPlatform implements Platform
{
    public function cms(): string
    {
        return 'joomla';
    }

    public function pages(int $limit): array
    {
        $db = self::db();
        $state = 1;
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'title']))
            ->from($db->quoteName('#__content'))
            ->where($db->quoteName('state') . ' = :state')
            ->bind(':state', $state, \Joomla\Database\ParameterType::INTEGER)
            ->order($db->quoteName('title'));
        $pages = [];
        foreach ($db->setQuery($query, 0, $limit)->loadAssocList() as $row) {
            $pages[Typed::int($row['id'] ?? null)] = Typed::string($row['title'] ?? null);
        }

        return $pages;
    }

    public function previewUrl(): string
    {
        return Uri::root() . 'index.php?' . Request::PREVIEW . '=1';
    }

    public function storedSettings(): mixed
    {
        return Gate::themeConfig(self::db())[Settings::KEY] ?? null;
    }

    /**
     * Nothing to purge: while the chosen article is served, the plugin answers Joomla's page cache with
     * `onPageCacheSetCaching` false, so that page is neither served from nor stored in the cache.
     */
    public function settingsChanged(): void {}

    private static function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }
}
