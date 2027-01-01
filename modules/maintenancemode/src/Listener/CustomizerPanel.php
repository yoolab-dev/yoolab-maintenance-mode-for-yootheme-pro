<?php

declare(strict_types=1);

namespace MaintenanceMode\Listener;

use MaintenanceMode\Guard;
use MaintenanceMode\Mode;
use MaintenanceMode\Platform;
use MaintenanceMode\Settings;
use YOOtheme\Config;
use YOOtheme\Translator;

/** "Settings > Maintenance Mode" in the YOOtheme customizer. Field names are theme-config keys. */
final class CustomizerPanel
{
    public const PANEL = 'yoolab-maintenance';

    /** Pages listed in the picker; a site with more picks among the first ones by title. */
    public const PAGE_LIMIT = 500;

    public function __construct(
        private Config $config,
        private Platform $platform,
        private Translator $translator,
    ) {}

    /** `customizer.init`, after YOOtheme builds its own panels. */
    public function handle(): void
    {
        Guard::run('customizer', $this->addPanel(...));
    }

    private function addPanel(): void
    {
        $fields = self::fields($this->platform->cms(), $this->platform->pages(self::PAGE_LIMIT), $this->platform->previewUrl(), fn(string $english): string => $this->translator->trans($english));

        $this->config->set('customizer.sections.settings.fields.settings.items.' . self::PANEL, 'Maintenance Mode');
        $this->config->set('customizer.panels.' . self::PANEL, ['title' => 'Maintenance Mode', 'width' => 400, 'fields' => $fields]);
    }

    /**
     * YOOtheme translates labels, texts, options and descriptions itself. What it cannot know is translated here: attributes,
     * and texts that a page title or an address is put into.
     *
     * @param array<int, string> $pages id => title
     * @param (\Closure(string): string)|null $translate null: English
     * @return array<string, array<string, mixed>>
     */
    public static function fields(string $cms, array $pages, string $previewUrl, ?\Closure $translate = null): array
    {
        $t = $translate ?? static fn(string $english): string => $english;
        $key = Settings::KEY;
        $wordpress = $cms === 'wordpress';

        $options = [($wordpress ? '— Choose a page —' : '— Choose an article —') => ''];
        foreach ($pages as $id => $title) {
            // Labels are the option keys: the id keeps two pages with one title apart.
            $options[sprintf('%s (#%d)', $title === '' ? $t('(no title)') : $title, $id)] = (string) $id;
        }

        $fields = [];
        if ($wordpress) {
            $fields["$key.enabled"] = [
                'label' => 'Status',
                'type' => 'checkbox',
                'text' => 'Close the site to visitors',
                'description' => 'Visitors get the page below at every address. People with the bypass permission keep seeing the real site.',
            ];
        } else {
            $fields["_{$key}_switch"] = [
                'type' => 'description',
                'description' => 'Turn the mode on and off with Joomla\'s own switch: System → Global Configuration → Site Offline. Settings of the default site style apply.',
            ];
        }
        // YOOtheme draws a select without a name of its own: a screen reader would say only "combo box". The label is said again.
        $fields["$key.mode"] = [
            'label' => 'Mode',
            'type' => 'select',
            'attrs' => ['aria-label' => $t('Mode')],
            'options' => [
                'Maintenance (site paused, HTTP 503)' => Mode::Maintenance->value,
                'Coming soon (not launched yet, HTTP 200)' => Mode::ComingSoon->value,
            ],
            'description' => 'Maintenance tells search engines to come back later. Use coming soon for a site that is not launched yet: a long maintenance pause makes search engines drop pages.',
        ];
        $fields["$key.page"] = [
            'label' => $wordpress ? 'Page' : 'Article',
            'type' => 'select',
            'attrs' => ['aria-label' => $t($wordpress ? 'Page' : 'Article')],
            'options' => $options,
            'description' => $t($wordpress ? 'Design it with the YOOtheme builder. It may stay private: it is shown only through this mode.' : 'A published article designed with the YOOtheme builder.') . ' '
                . sprintf($t('%1$sPreview as visitors see it%2$s (save first).'), '<a href="' . htmlspecialchars($previewUrl, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener">', '</a>'),
        ];
        $fields["$key.retry_after"] = [
            'label' => 'Expected return',
            'type' => 'select',
            'attrs' => ['aria-label' => $t('Expected return')],
            'options' => ['15 minutes' => '900', '1 hour' => '3600', '6 hours' => '21600', '1 day' => '86400', '1 week' => '604800'],
            'description' => 'Sent to search engines as Retry-After.',
            'show' => "$key.mode !== 'coming_soon'",
        ];
        $fields["$key.index"] = [
            'label' => 'Search engines',
            'type' => 'checkbox',
            'text' => 'Let search engines index the home page',
            'description' => 'Other addresses show the same page and stay out of search results.',
            'show' => "$key.mode === 'coming_soon'",
        ];
        $fields["$key.show_chrome"] = [
            'label' => 'Layout',
            'type' => 'checkbox',
            'text' => 'Show the header and footer',
            'description' => 'Hidden by default, together with the top, bottom and sidebar positions, so visitors see no menu, title or link of the closed site.',
        ];

        return $fields;
    }
}
