<?php

declare(strict_types=1);

defined('ABSPATH') || exit();

// Only for an update from 0.1.x, whose code is still in memory while the files change and loads its classes from here.
// Without this file `wp plugin install --force --activate` could end in a fatal error and leave the plugin off: an open site.
require_once dirname(__DIR__) . '/modules/maintenancemode/autoload.php';
