<?php

declare(strict_types=1);

namespace MaintenanceMode;

/** The parts of a request the decision needs, collected by the CMS adapter. */
final readonly class Request
{
    /**
     * @param array<string, string> $params query/route values the allow-list may match, e.g.
     *        `action` (admin-ajax.php), `rest_route` (REST), `wc-api`, `option` and `p` (Joomla)
     * @param bool $home the site's home address (only it may be indexed in coming-soon mode)
     * @param bool $preview the address carries the preview parameter (shown to people with the bypass)
     */
    public function __construct(
        public Channel $channel,
        public array $params = [],
        public bool $home = false,
        public bool $preview = false,
    ) {}

    /** Query parameter of the preview link offered in the customizer panel. */
    public const PREVIEW = 'yoolab_maintenance_preview';

    public function param(string $name): ?string
    {
        return $this->params[$name] ?? null;
    }
}
