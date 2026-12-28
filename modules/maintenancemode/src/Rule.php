<?php

declare(strict_types=1);

namespace MaintenanceMode;

/**
 * One request that keeps working while the site is closed. It matches when the request came through
 * `channel` and its `param` is present and non-empty, and, when given, equals `equals` or starts with
 * `prefix`.
 */
final readonly class Rule
{
    public function __construct(
        public Channel $channel,
        public string $param,
        public ?string $equals = null,
        public ?string $prefix = null,
        /** Why it is allowed: shown in the documentation and in logs, never matched. */
        public string $reason = '',
    ) {}

    /**
     * Builds a rule from the array shape the developer filter/event hands out. Returns null for an
     * entry that is not a valid rule, so one bad entry from a third party never opens everything.
     */
    public static function fromArray(mixed $raw): ?self
    {
        if (!is_array($raw)) {
            return null;
        }
        $channel = Channel::tryFrom(is_string($raw['channel'] ?? null) ? $raw['channel'] : '');
        $param = $raw['param'] ?? null;
        $equals = $raw['equals'] ?? null;
        $prefix = $raw['prefix'] ?? null;
        if ($channel === null || !in_array($channel, [Channel::Page, Channel::Api], true)
            || !is_string($param) || $param === ''
            || ($equals !== null && (!is_string($equals) || $equals === ''))
            || ($prefix !== null && (!is_string($prefix) || $prefix === ''))) {
            return null;
        }

        return new self($channel, $param, $equals, $prefix, is_string($raw['reason'] ?? null) ? $raw['reason'] : '');
    }

    /** @return array{channel: string, param: string, equals: ?string, prefix: ?string, reason: string} */
    public function toArray(): array
    {
        return ['channel' => $this->channel->value, 'param' => $this->param, 'equals' => $this->equals, 'prefix' => $this->prefix, 'reason' => $this->reason];
    }

    public function matches(Request $request): bool
    {
        if ($request->channel !== $this->channel) {
            return false;
        }
        $value = $request->param($this->param);
        if ($value === null || $value === '') {
            return false;
        }
        if ($this->equals !== null && $value !== $this->equals) {
            return false;
        }

        return $this->prefix === null || str_starts_with($value, $this->prefix);
    }
}
