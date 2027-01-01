<?php

declare(strict_types=1);

namespace MaintenanceMode\Listener;

use MaintenanceMode\Guard;
use MaintenanceMode\Texts;
use YOOtheme\Translator;

/** Adds our texts to YOOtheme's translator, so the customizer and the builder show them in the administrator's language. */
final class Translations
{
    public function __construct(private readonly Translator $translator) {}

    /** `customizer.init` */
    public function handle(): void
    {
        Guard::run('translations', function (): void {
            $file = Texts::file($this->translator->getLocale());
            // A damaged file would end YOOtheme's own loading of it with an error.
            if ($file !== null && is_array(json_decode((string) file_get_contents($file), true))) {
                $this->translator->addResource($file);
            }
        });
    }
}
