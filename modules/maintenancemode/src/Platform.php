<?php

declare(strict_types=1);

namespace MaintenanceMode;

/** What the customizer panel and the save listener need from the CMS. */
interface Platform
{
    /** 'wordpress' or 'joomla': the on/off switch lives in the panel on WordPress, in Joomla's config on Joomla. */
    public function cms(): string;

    /**
     * Pages (WordPress) or published articles (Joomla) the owner may choose, by title, at most `$limit`.
     *
     * @return array<int, string> id => title
     */
    public function pages(int $limit): array;

    /** Front-end address that shows the chosen page to someone with the bypass. */
    public function previewUrl(): string;

    /** The settings as stored before this request (raw `yoolab_maintenance` value), read from the database. */
    public function storedSettings(): mixed;

    /** Called after a save changed the settings: purge page caches that would keep the old state. */
    public function settingsChanged(): void;
}
