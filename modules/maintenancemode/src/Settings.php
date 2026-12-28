<?php

declare(strict_types=1);

namespace MaintenanceMode;

/**
 * The owner's choices, read from YOOtheme's theme config (key `yoolab_maintenance`). Every value is
 * validated here: the config is edited in the customizer and may hold anything.
 */
final readonly class Settings
{
    public const KEY = 'yoolab_maintenance';

    public const RETRY_DEFAULT = 3600;
    public const RETRY_MIN = 60;
    public const RETRY_MAX = 604800;

    /** YOOtheme positions around the page, hidden together with the header and footer. */
    public const array CHROME_POSITIONS = ['top', 'bottom', 'sidebar'];

    public function __construct(
        /** WordPress only: Joomla's own "Site Offline" switch turns the mode on there. */
        public bool $enabled = false,
        public Mode $mode = Mode::Maintenance,
        /** WordPress page id or Joomla article id; 0 = none chosen. */
        public int $page = 0,
        /** Seconds sent in Retry-After (maintenance mode only). */
        public int $retryAfter = self::RETRY_DEFAULT,
        /** Coming-soon mode only: let search engines index the home address. */
        public bool $indexComingSoon = false,
        /** Keep YOOtheme's header, toolbar, footer and the positions around the page (hidden by default). */
        public bool $showChrome = false,
    ) {}

    /**
     * The values the customizer shows when nothing is stored (see Listener\ThemeDefaults); they validate to `new self()`.
     *
     * @return array<string, bool|string>
     */
    public static function defaults(): array
    {
        return ['enabled' => false, 'mode' => Mode::Maintenance->value, 'page' => '', 'retry_after' => (string) self::RETRY_DEFAULT, 'index' => false, 'show_chrome' => false];
    }

    public static function fromArray(mixed $raw): self
    {
        if (!is_array($raw)) {
            return new self();
        }

        $page = filter_var($raw['page'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $retry = filter_var($raw['retry_after'] ?? self::RETRY_DEFAULT, FILTER_VALIDATE_INT);
        $retry = $retry === false ? self::RETRY_DEFAULT : max(self::RETRY_MIN, min(self::RETRY_MAX, $retry));

        return new self(
            enabled: self::bool($raw['enabled'] ?? false),
            mode: Mode::tryFrom(is_string($raw['mode'] ?? null) ? $raw['mode'] : '') ?? Mode::Maintenance,
            page: $page === false ? 0 : $page,
            retryAfter: $retry,
            indexComingSoon: self::bool($raw['index'] ?? false),
            showChrome: self::bool($raw['show_chrome'] ?? false),
        );
    }

    private static function bool(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? false;
    }
}
