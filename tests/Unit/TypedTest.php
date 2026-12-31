<?php

declare(strict_types=1);

use MaintenanceMode\Typed;

it('reads a number, and 0 where there is none', function (mixed $value, int $number) {
    expect(Typed::int($value))->toBe($number);
})->with([[7, 7], ['7', 7], [7.9, 7], ['x', 0], [null, 0], [[], 0], [true, 0]]);

it('reads a text, and none from what has no text', function (mixed $value, string $text) {
    expect(Typed::string($value))->toBe($text);
})->with([
    'a text' => ['a', 'a'],
    'a number' => [5, '5'],
    'true' => [true, '1'],
    'an object that can be read as text' => [new class implements Stringable {
        public function __toString(): string
        {
            return 'named';
        }
    }, 'named'],
    'another object' => [new stdClass(), ''],
    'a list' => [['a'], ''],
    'nothing' => [null, ''],
]);

it('reads a map from an array or an object, and none from anything else', function () {
    expect(Typed::map(['a' => 1, 'b' => [2]]))->toBe(['a' => 1, 'b' => [2]])
        ->and(Typed::map((object) ['a' => 1]))->toBe(['a' => 1])
        ->and(Typed::map('a'))->toBe([])
        ->and(Typed::map(null))->toBe([]);
});
