<?php

declare(strict_types=1);

namespace MaintenanceMode;

/** One JSON line per event on the PHP error log. Never pass secrets, user data or page content here. */
final class Log
{
    /** @param array<string, scalar|list<string>|null> $fields */
    public static function write(string $level, string $event, array $fields = []): void
    {
        error_log((string) json_encode(['plugin' => 'maintenancemode', 'level' => $level, 'event' => $event] + $fields, JSON_UNESCAPED_SLASHES));
    }

    /**
     * Like write(), at most once per `$seconds` for the same event: for conditions that hold on every
     * request (a missing page), which would otherwise fill the log. The marker is a file in `$dir`.
     *
     * @param array<string, scalar|list<string>|null> $fields
     */
    public static function throttled(string $dir, int $seconds, string $level, string $event, array $fields = [], ?int $now = null): bool
    {
        $now ??= time();
        $marker = rtrim($dir, '/') . '/yoolab-maintenance-' . preg_replace('/[^a-z0-9_]/', '', $event) . '.log-marker';
        $last = @filemtime($marker);
        if ($last !== false && $now - $last < $seconds) {
            return false;
        }
        @touch($marker, $now);
        self::write($level, $event, $fields);

        return true;
    }
}
