<?php

declare(strict_types=1);

namespace MaintenanceMode\Listener;

use MaintenanceMode\Guard;
use MaintenanceMode\Log;
use MaintenanceMode\Platform;
use MaintenanceMode\Settings;

/** `config.save`: when the settings change, page caches holding the old state must go. */
final class SaveListener
{
    public function __construct(private Platform $platform) {}

    /**
     * @param array<string, mixed> $values the whole theme config being saved
     * @return array<string, mixed>
     */
    public function handle(array $values): array
    {
        // The owner's other settings are in there too: a fault here must not cost them the save.
        Guard::run('save', function () use ($values): void {
            $stored = Guard::run('save', $this->platform->storedSettings(...)); // unreadable counts as changed
            $after = Settings::fromArray($values[Settings::KEY] ?? null);
            if (self::changed($stored, $values[Settings::KEY] ?? null)) {
                Log::write('INFO', 'settings_changed', ['enabled' => $after->enabled, 'mode' => $after->mode->value, 'page' => $after->page]);
                $this->platform->settingsChanged();
            }
        });

        return $values;
    }

    /** Compared after validation: re-saving the same choices, or junk that validates to them, is no change. */
    public static function changed(mixed $before, mixed $after): bool
    {
        return Settings::fromArray($before) != Settings::fromArray($after);
    }
}
