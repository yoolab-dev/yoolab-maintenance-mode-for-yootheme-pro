<?php

declare(strict_types=1);

// The texts of the plugin in Brazilian Portuguese, Spanish and German: complete, and English when something is missing.

use MaintenanceMode\Listener\CustomizerPanel;
use MaintenanceMode\Listener\Translations;
use MaintenanceMode\Tests\FakeTranslator;
use MaintenanceMode\Texts;

require_once __DIR__ . '/../doubles/wordpress.php';
require_once __DIR__ . '/../doubles/language-files.php';

const ROOT = __DIR__ . '/../..';
const LANGUAGES = ROOT . '/modules/maintenancemode/languages';

// YOOtheme's own words: it translates them itself.
const YOOTHEME_WORDS = ['Status', 'Mode', 'Page', 'Article', 'Layout'];

/** @return list<string> every text the plugin shows through Texts or YOOtheme's translator */
function ownTexts(): array
{
    $texts = ['Maintenance Mode']; // the name of the panel
    foreach (['wordpress', 'joomla'] as $cms) {
        $translated = [];
        $fields = CustomizerPanel::fields($cms, [3 => ''], 'https://example.test/', function (string $english) use (&$translated): string {
            $translated[] = $english;

            return $english;
        });
        unset($fields['yoolab_maintenance.page']['description'], $fields['yoolab_maintenance.page']['options']['(no title) (#3)']); // put together from $translated
        foreach ($fields as $field) {
            array_push($texts, ...array_values(array_intersect_key($field, ['label' => 1, 'text' => 1, 'description' => 1])), ...array_keys($field['options'] ?? []));
        }
        array_push($texts, ...$translated);
    }
    preg_match_all("/->get\\('((?:[^'\\\\]|\\\\.)+)'/", (string) file_get_contents(ROOT . '/modules/maintenancemode-joomla/src/Gate.php'), $gate);
    array_push($texts, ...array_filter(array_map(stripslashes(...), $gate[1]), static fn(string $text): bool => str_contains($text, ' ')));

    return array_values(array_diff(array_unique($texts), YOOTHEME_WORDS));
}

it('picks the language file: the exact language, another region of it, or none', function (string $locale, ?string $expected) {
    $file = Texts::file($locale);

    expect($file === null ? null : basename($file))->toBe($expected);
})->with([
    ['pt_BR', 'pt_BR.json'],
    ['pt-BR', 'pt_BR.json'],
    ['pt_PT', 'pt_BR.json'],
    ['pt', 'pt_BR.json'],
    ['es_MX', 'es_ES.json'],
    ['es-ES', 'es_ES.json'],
    ['de_DE_formal', 'de_DE.json'],
    ['de-AT', 'de_DE.json'],
    ['en_US', null],
    ['nl_NL', null],
    ['../pt', null],
    ['pt/../../pt_BR', null],
    ["pt_BR\n", null],
    ['PT', null],
    ['', null],
]);

it('has every text of ours in every language, with the same placeholders and tags', function (string $language) {
    $strings = json_decode((string) file_get_contents(LANGUAGES . "/{$language}.json"), true, flags: JSON_THROW_ON_ERROR);

    expect(array_keys($strings))->toEqualCanonicalizing(ownTexts());
    foreach ($strings as $english => $text) {
        expect(trim($text))->not->toBe('', $english)->and(placeholders($text))->toBe(placeholders($english));
    }
})->with(['pt_BR', 'es_ES', 'de_DE']);

it('prefers the exact region to another one of the same language', function (string $region, string $expected) {
    // A language of this process alone: the runs of the mutation test use one folder at the same time.
    $language = 'q' . chr(97 + intdiv(getmypid(), 26) % 26) . chr(97 + getmypid() % 26);
    $files = [];
    foreach (['BA', 'BB'] as $known) {
        $files[] = $file = LANGUAGES . "/{$language}_{$known}.json";
        file_put_contents($file, json_encode(['One' => "One ({$known})"]));
    }
    try {
        expect(basename((string) Texts::file($language . $region)))->toBe("{$language}_{$expected}.json")
            ->and((new Texts($language . $region))->get('One'))->toBe("One ({$expected})");
    } finally {
        array_map(unlink(...), $files);
    }
})->with([['_BB', 'BB'], ['-BB', 'BB'], ['_BA', 'BA'], ['_BC', 'BA'], ['', 'BA']]);

it('stays English when a language file is damaged', function (string $content) {
    // A language of this process alone: the runs of the mutation test use one folder at the same time.
    $language = 'q' . chr(97 + intdiv(getmypid(), 26) % 26) . chr(97 + getmypid() % 26) . '_AA';
    $file = LANGUAGES . "/{$language}.json";
    file_put_contents($file, $content);
    try {
        expect((new Texts($language))->get('%s, 100', 'x'))->toBe('x, 100');
        // YOOtheme would end with an error on a file that is no list of texts.
        $translator = new FakeTranslator($language);
        (new Translations($translator))->handle();
        expect($translator->files)->toBe(is_array(json_decode($content, true)) ? ["{$language}.json"] : []);
    } finally {
        unlink($file);
    }
})->with(['empty' => [''], 'cut short' => ['{"%s, 100": "x'], 'no map' => ['7'], 'not a text' => ['{"%s, 100": ["x"]}']]);

it('ships every WordPress text in every language, in the file WordPress reads', function (string $locale) {
    $texts = wordpressTexts(
        ROOT . '/build/wordpress/yoolab-maintenance-mode-for-yootheme-pro.php',
        ...(glob(ROOT . '/modules/maintenancemode-wordpress/src/*.php') ?: []),
    );
    $file = ROOT . "/build/wordpress/languages/yoolab-maintenance-mode-for-yootheme-pro-{$locale}";
    $strings = poTexts("{$file}.po");

    expect(array_keys($strings))->toEqualCanonicalizing($texts);
    foreach ($strings as $english => $text) {
        expect(trim($text))->not->toBe('', $english)->and(placeholders($text))->toBe(placeholders($english));
    }
    $built = moTexts("{$file}.mo");
    ksort($built);
    ksort($strings);
    expect($built)->toBe($strings); // msgfmt ran after the last change
})->with(['pt_BR', 'es_ES', 'de_DE']);

it('names every Joomla text in every language', function (string $tag, string $file) {
    $english = iniTexts(ROOT . "/build/joomla/language/en-GB/{$file}");
    $texts = iniTexts(ROOT . "/build/joomla/language/{$tag}/{$file}");

    expect($english)->not->toBe([])->and(array_keys($texts))->toBe(array_keys($english));
    foreach ($texts as $key => $text) {
        expect(trim($text))->not->toBe('', $key)->and(placeholders($text))->toBe(placeholders($english[$key]));
    }
})->with(['pt-BR', 'es-ES', 'de-DE'])->with(['plg_system_maintenancemode.ini', 'plg_system_maintenancemode.sys.ini']);

it('uses in Joomla only names the language files have, and has none in vain', function () {
    $options = iniTexts(ROOT . '/build/joomla/language/en-GB/plg_system_maintenancemode.ini');
    $installer = iniTexts(ROOT . '/build/joomla/language/en-GB/plg_system_maintenancemode.sys.ini');
    $source = '';
    foreach (['maintenancemode.xml', 'script.php', 'services/provider.php'] as $file) {
        $source .= file_get_contents(ROOT . "/build/joomla/{$file}");
    }
    preg_match_all('/PLG_SYSTEM_MAINTENANCEMODE_\w+/', $source, $used);
    expect(array_keys($options + $installer))->toEqualCanonicalizing(array_values(array_unique($used[0])));

    // The installer has each English text a second time, for a package whose language files are missing.
    preg_match_all("/text\\('(\\w+)', '([^']+)'/", (string) file_get_contents(ROOT . '/build/joomla/script.php'), $own);
    expect($own[1])->toHaveCount(4)->and(array_intersect_key($installer, array_flip($own[1])))->toEqual(array_combine($own[1], $own[2]));
});

it('gives the customizer our texts in its language, and nothing in a language we do not have', function (string $locale, array $files) {
    $translator = new FakeTranslator($locale);
    (new Translations($translator))->handle();

    expect($translator->files)->toBe($files);
})->with([['pt_BR', ['pt_BR.json']], ['es_MX', ['es_ES.json']], ['de_DE', ['de_DE.json']], ['en_US', []]]);

it('translates what YOOtheme cannot: names for screen readers, a page without a title, the preview link', function () {
    $texts = new Texts('pt_BR');
    $fields = CustomizerPanel::fields('wordpress', [3 => '', 4 => 'Início'], 'https://example.test/?a=1&b=2', $texts->get(...));

    expect($fields['yoolab_maintenance.retry_after']['attrs'])->toBe(['aria-label' => 'Retorno previsto'])
        ->and(array_keys($fields['yoolab_maintenance.page']['options']))->toBe(['— Choose a page —', '(sem título) (#3)', 'Início (#4)'])
        ->and($fields['yoolab_maintenance.page']['description'])->toEndWith(' <a href="https://example.test/?a=1&amp;b=2" target="_blank" rel="noopener">Ver como os visitantes veem</a> (salve antes).');
});
