<?php

declare(strict_types=1);

namespace MaintenanceMode\Wordpress;

use MaintenanceMode\Platform;

// The gate's WordPress hooks are registered by the entry file (Gate::register), not here: see Gate.
return [
    'services' => [
        Platform::class => WordpressPlatform::class,
    ],
];
