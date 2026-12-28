<?php

declare(strict_types=1);

namespace MaintenanceMode;

/** The requests that keep working while the site is closed. Everything else is closed too. */
final readonly class AllowList
{
    /** @param list<Rule> $rules */
    public function __construct(public array $rules) {}

    /**
     * Defaults on WordPress. YOOtheme's routes check their own permissions (edit rights unless a route
     * is declared public) and carry the image resizer, the Newsletter element and Bridged Forms.
     */
    public static function wordpress(): self
    {
        return new self([
            new Rule(Channel::Api, 'action', equals: 'yootheme', reason: 'YOOtheme routes (admin-ajax.php?action=yootheme)'),
            new Rule(Channel::Page, 'yootheme', reason: 'YOOtheme routes on the front end (?yootheme=)'),
            new Rule(Channel::Page, 'wc-api', reason: 'WooCommerce payment notifications (?wc-api=)'),
        ]);
    }

    /** Defaults on Joomla: every YOOtheme route goes through com_ajax with a `p` value. */
    public static function joomla(): self
    {
        return new self([
            new Rule(Channel::Api, 'p', reason: 'YOOtheme routes (index.php?option=com_ajax&p=)'),
        ]);
    }

    /** @return list<array{channel: string, param: string, equals: ?string, prefix: ?string, reason: string}> */
    public function toArray(): array
    {
        return array_map(static fn(Rule $rule): array => $rule->toArray(), $this->rules);
    }

    /**
     * Rebuilds the list from what a developer filter/event returned. Invalid entries are dropped and
     * counted, so the caller can log them.
     *
     * @return array{0: self, 1: int}
     */
    public static function fromArray(mixed $raw): array
    {
        $rules = [];
        $dropped = 0;
        foreach (is_array($raw) ? $raw : [] as $entry) {
            $rule = $entry instanceof Rule ? $entry : Rule::fromArray($entry);
            if ($rule === null) {
                $dropped++;

                continue;
            }
            $rules[] = $rule;
        }

        return [new self($rules), $dropped];
    }

    public function match(Request $request): ?Rule
    {
        foreach ($this->rules as $rule) {
            if ($rule->matches($request)) {
                return $rule;
            }
        }

        return null;
    }
}
