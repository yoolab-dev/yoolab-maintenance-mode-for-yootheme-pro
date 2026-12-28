<?php

declare(strict_types=1);

namespace MaintenanceMode;

/** How a request reached the CMS. The CMS adapter sorts each request into one of these. */
enum Channel: string
{
    /** A front-end address: pages, posts, archives, search, feeds, sitemaps, unknown URLs. */
    case Page = 'page';

    /** A machine endpoint: WordPress REST and admin-ajax.php, Joomla com_ajax. */
    case Api = 'api';

    /** Signing in (wp-login.php, Joomla com_users): people with the bypass must be able to reach it. */
    case Login = 'login';

    /** The administrator, cron and command line: never touched. */
    case Admin = 'admin';

    /** robots.txt and favicon: an HTML page there would be read as rules or an icon. */
    case Asset = 'asset';
}
