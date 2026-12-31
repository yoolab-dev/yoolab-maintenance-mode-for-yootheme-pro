<?php

declare(strict_types=1);

// Which sites the Joomla installer lets in, and which the update file reaches. The installer holds a site to the latest
// patch of its own line (5.4.12, 6.2.2 on the day of the release: look them up at every release); the update file names
// the lines Joomla still maintains, in the one form every Yoolab plugin uses.

const JOOMLA_FEED = '(5\.4|6\.[2-9])\.';

/**
 * What the installer answers on a site that runs this Joomla. JVERSION is a constant: each site gets a PHP of its own.
 *
 * @return array{0: bool, 1: list<string>} whether it goes on, and the messages it left
 */
function joomlaPreflight(string $joomla, string $type): array
{
    $code = 'define("JVERSION", $argv[1]); require "tests/doubles/joomla-plugin.php";'
        . ' $app = new class { public array $messages = []; public function enqueueMessage(string $text, string $type = "message"): void { $this->messages[] = "$type: $text"; } };'
        . ' $GLOBALS["joomla_test"] = ["application" => $app]; $container = new Joomla\DI\Container();'
        . ' (require "build/joomla/script.php")->register($container);'
        . ' $ok = $container->factories[Joomla\CMS\Installer\InstallerScriptInterface::class]->preflight($argv[2], new Joomla\CMS\Installer\InstallerAdapter());'
        . ' echo json_encode([$ok, $app->messages]);';
    exec('cd ' . escapeshellarg(dirname(__DIR__, 2)) . ' && ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' ' . escapeshellarg($joomla) . ' ' . escapeshellarg($type), $out, $status);
    $answer = json_decode(implode('', $out), true);

    return $status === 0 && is_array($answer) ? [$answer[0] === true, array_values((array) $answer[1])] : throw new RuntimeException('the installer did not answer: ' . implode('', $out));
}

/** Joomla's own test: the pattern must match the start of the site's version (Updater\Update). */
function joomlaOffers(string $pattern, string $joomla): bool
{
    return preg_match('/^' . $pattern . '/', $joomla) === 1;
}

it('lets in the latest patch of every maintained line, and anything newer', function (string $joomla) {
    expect(joomlaPreflight($joomla, 'install'))->toBe([true, []]);
})->with(['5.4.12', '5.4.13', '6.2.2', '6.2.3-rc1', '6.3.0', '7.0.0']);

it('refuses a site below the minimum of its own line, and says what it runs and what it needs', function (string $joomla, string $type, string $needed) {
    expect(joomlaPreflight($joomla, $type))->toBe([false, [
        "error: Yoolab Maintenance Mode for YOOtheme Pro needs Joomla {$needed} or newer (this site runs {$joomla}). Nothing was installed.",
    ]]);
})->with([
    'one patch below, line 5' => ['5.4.11', 'install', '5.4.12'],
    'one patch below, line 6, an update' => ['6.2.1', 'update', '6.2.2'],
    'an older minor of line 6' => ['6.1.4', 'install', '6.2.2'],
    'a line that Joomla dropped' => ['4.4.14', 'update', '5.4.12'],
]);

it('never stands in the way of an uninstall', function () {
    expect(joomlaPreflight('5.3.0', 'uninstall'))->toBe([true, []]);
});

it('names the maintained lines in the update file, in the one form every plugin uses', function () {
    $root = dirname(__DIR__, 2);
    // This release's entry, and the entry of the last security release that stays listed after it.
    foreach (['bin/build.sh', 'bin/last-security-release.xml'] as $file) {
        preg_match_all('/<targetplatform name="joomla" version="([^"]+)"\/>/', (string) file_get_contents("{$root}/{$file}"), $found);
        expect($found[1])->toBe([JOOMLA_FEED], $file);
    }
});

it('is offered by the update file on the maintained lines, and on no other', function () {
    foreach (['5.4.12', '5.4.20', '6.2.2', '6.3.0', '6.9.5'] as $joomla) {
        expect(joomlaOffers(JOOMLA_FEED, $joomla))->toBeTrue($joomla);
    }
    // 6.0 and 6.1: the installer would refuse the package there. 7.0.0: the installer lets a new line in, the update
    // file waits until a release was tested on it.
    foreach (['4.4.14', '5.3.9', '5.40.0', '6.0.4', '6.1.4', '6.20.0', '7.0.0', '16.2.0'] as $joomla) {
        expect(joomlaOffers(JOOMLA_FEED, $joomla))->toBeFalse($joomla);
    }
});
