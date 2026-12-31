<?php

declare(strict_types=1);

namespace MaintenanceMode\Joomla;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;

/** Joomla's database, where Joomla's own code promises less than it does: what comes back is checked here, once. */
final class Db
{
    /** Joomla's container promises nothing about what it returns. */
    public static function fromContainer(): DatabaseInterface
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        return $db instanceof DatabaseInterface ? $db : throw new \UnexpectedValueException('Joomla has no database');
    }

    /**
     * A new query. Joomla 5.4's DatabaseInterface has no createQuery(), only its drivers have it; Joomla 6 declares it.
     * getQuery(true) exists on both and logs a deprecation. For the release that drops Joomla 5: $db->createQuery().
     */
    public static function query(DatabaseInterface $db): QueryInterface
    {
        return $db instanceof DatabaseDriver ? $db->createQuery() : $db->getQuery(true);
    }

    /** quoteName() declares "array|string" whatever it is given; one name gives one string. */
    public static function name(DatabaseInterface $db, string $name, ?string $as = null): string
    {
        $quoted = $db->quoteName($name, $as);

        return is_string($quoted) ? $quoted : throw new \UnexpectedValueException('quoteName() gave no string for ' . $name);
    }
}
