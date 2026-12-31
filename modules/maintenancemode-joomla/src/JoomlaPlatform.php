<?php

declare(strict_types=1);

namespace MaintenanceMode\Joomla;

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
        $query = Db::query($db)
            ->select($db->quoteName(['id', 'title']))
            ->from(Db::name($db, '#__content'))
            ->where(Db::name($db, 'state') . ' = :state')
            ->bind(':state', $state, \Joomla\Database\ParameterType::INTEGER)
            ->order(Db::name($db, 'title'));
        $pages = [];
        // loadAssocList() declares "mixed".
        foreach (Typed::map($db->setQuery($query, 0, $limit)->loadAssocList()) as $row) {
            $row = Typed::map($row);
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
        return Db::fromContainer();
    }
}
