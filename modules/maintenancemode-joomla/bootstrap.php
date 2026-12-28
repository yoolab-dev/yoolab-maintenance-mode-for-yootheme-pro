<?php

declare(strict_types=1);

namespace MaintenanceMode\Joomla;

use MaintenanceMode\Platform;

// The gate runs from the system plugin's own listeners (build/joomla/src/Extension), not through
// YOOtheme: it must also work on requests where YOOtheme is not booted yet.
return [
    'services' => [
        Platform::class => JoomlaPlatform::class,
    ],
];
