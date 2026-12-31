<?php

declare(strict_types=1);

use MaintenanceMode\Guard;

beforeEach(function () {
    $this->log = (string) tempnam(sys_get_temp_dir(), 'maintenancemode');
    ini_set('error_log', $this->log);
});
afterEach(fn() => unlink($this->log));

it('returns the result and logs nothing', function () {
    expect(Guard::run('page', fn(): string => 'new', 'old'))->toBe('new');
    expect(file_get_contents($this->log))->toBe('');
});

it('returns the fallback and logs one line', function (Closure $fault, string $class) {
    expect(Guard::run('page', $fault, 'old'))->toBe('old');
    $line = (string) file_get_contents($this->log);
    expect(substr_count($line, "\n"))->toBe(1);
    $fields = json_decode(substr($line, (int) strpos($line, '{')), true);
    expect($fields)->toMatchArray(['event' => 'failed', 'level' => 'error', 'where' => 'page', 'error' => $class]);
    expect($fields['at'])->toStartWith('GuardTest.php:');
})->with([
    'an exception' => [fn() => throw new RuntimeException('database is gone'), RuntimeException::class],
    'a type error' => [fn() => (fn(int $n): int => $n)('x'), TypeError::class],
    'a message that is not UTF-8, longer than the limit' => [fn() => throw new LogicException(str_repeat("\xff\n", 400)), LogicException::class],
]);

it('writes one line: the plugin, the place, the error, 300 bytes of its message and where it was thrown', function () {
    $fault = new RuntimeException(str_repeat('a', 299) . 'bc');
    $line = __LINE__ - 1;
    Guard::log('save/purge', $fault);

    expect(preg_replace('/^\[[^\]]+\] /', '', (string) file_get_contents($this->log)))->toBe(
        'maintenancemode {"event":"failed","level":"error","where":"save/purge","error":"RuntimeException","message":"' . str_repeat('a', 299) . 'b","at":"GuardTest.php:' . $line . '"}' . "\n",
    );
});

it('still writes the line when the message is not UTF-8', function () {
    Guard::log('page', new RuntimeException("\xff"));

    expect((string) file_get_contents($this->log))->toContain('"error":"RuntimeException","message":"\ufffd","at":"GuardTest.php:');
});
