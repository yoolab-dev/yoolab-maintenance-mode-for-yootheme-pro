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
     */
    public function __construct(
        public Channel $channel,
        public array $params = [],
        public bool $home = false,
    ) {}

    public function param(string $name): ?string
    {
        return $this->params[$name] ?? null;
    }
}
