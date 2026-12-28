<?php

declare(strict_types=1);

namespace MaintenanceMode;

/** What to do with one request, and the HTTP status and headers to send with it. */
final readonly class Decision
{
    /** @param array<string, string> $headers */
    private function __construct(
        public Outcome $outcome,
        public int $status = 200,
        public array $headers = [],
        public bool $noindex = false,
        /** Short machine reason, for logs and tests. */
        public string $why = '',
    ) {}

    public static function pass(string $why): self
    {
        return new self(Outcome::Pass, why: $why);
    }

    public static function servePage(Settings $settings, bool $home): self
    {
        if ($settings->mode === Mode::Maintenance) {
            return new self(Outcome::ServePage, 503, ['Retry-After' => (string) $settings->retryAfter], true, 'maintenance');
        }

        // Coming soon: every address shows the same page, so only the home address may be indexed;
        // the others would be duplicates of it.
        return new self(Outcome::ServePage, 200, [], !($settings->indexComingSoon && $home), 'coming_soon');
    }

    /** The page as visitors would get it, for someone with the bypass, whether the mode is on or not. */
    public static function preview(): self
    {
        return new self(Outcome::ServePage, 200, [], true, 'preview');
    }

    public static function refuse(Settings $settings): self
    {
        $headers = $settings->mode === Mode::Maintenance ? ['Retry-After' => (string) $settings->retryAfter] : [];

        return new self(Outcome::Refuse, 503, $headers, true, 'api_closed');
    }
}
