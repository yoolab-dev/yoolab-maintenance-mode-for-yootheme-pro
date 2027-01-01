<?php

declare(strict_types=1);

namespace MaintenanceMode;

// The request decision runs in the CMS adapters, before YOOtheme renders; this module adds the
// customizer panel and reacts to saves.
return [
    'events' => [
        // Right after YOOtheme builds ~theme from the stored config, on both CMSs.
        'theme.init' => [Listener\ThemeDefaults::class => ['@handle', 50]],
        // After YOOtheme builds its panels (0), before it exports the customizer config (-20).
        'customizer.init' => [
            // Before the panel, which needs them.
            Listener\Translations::class => ['@handle', -9],
            Listener\CustomizerPanel::class => ['@handle', -10],
        ],
        // Runs last: other listeners may still change the values before they are stored.
        'config.save' => [Listener\SaveListener::class => ['@handle', -100]],
    ],
];
