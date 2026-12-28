<?php

declare(strict_types=1);

namespace MaintenanceMode\Joomla;

// The gate runs from the system plugin's own onAfterRoute listener (build/joomla/src/Extension), not
// through YOOtheme: it must also work on requests where YOOtheme is not booted yet.
return [];
