<?php

declare(strict_types=1);

namespace MaintenanceMode;

/** What the closed site tells visitors and search engines. */
enum Mode: string
{
    /** The site is live but paused for a short time: HTTP 503, Retry-After, noindex. */
    case Maintenance = 'maintenance';

    /** The site is not launched yet: HTTP 200, so a long wait does not drop it from search results. */
    case ComingSoon = 'coming_soon';
}
