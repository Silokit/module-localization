<?php

declare(strict_types=1);

namespace SiloKit\Localization;

use SiloKit\Contracts\Configuration\Settings;
use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Localization\Formatter;
use SiloKit\Contracts\Localization\LocaleRules;
use SiloKit\Contracts\Localization\Locales;
use SiloKit\Contracts\Localization\Translator;
use SiloKit\Contracts\Module\Extension;
use SiloKit\Contracts\Module\Provider;
use SiloKit\Contracts\Module\Services;

/**
 * Translations and localization (D47, D50) as an application gets them: `$kit->extension('localization')`,
 * booted by Core. `->formatter` formats numbers, money and dates; `->catalogues` are the release's
 * catalogue files; `->fallbacks` counts run-time fallbacks for observability.
 *
 * Locales come from module-configuration settings, and Services gives a module no way to reach another
 * module's extension, so until Core does, the framework integration connects them:
 *
 *     $locales = $localization->locales($kit->extension('configuration')->settings);
 *     $translator = $localization->translator($locales);
 *
 * and declares the two settings with `settingDefinitions()` among configuration's definitions.
 *
 * Configuration (the `localization` section):
 *   catalogue_dirs: directories of `<namespace>.<locale>.json` files (the application's and its modules');
 *     this module's own catalogue directory is always added;
 *   application_default_locale: the locale whose catalogues are complete (default `en`).
 */
final class LocalizationModule implements Provider, Extension
{
    private function __construct(
        public readonly Formatter $formatter,
        public readonly Catalogues $catalogues,
        public readonly FallbackCounts $fallbacks,
    ) {
    }

    public static function name(): string
    {
        return 'localization';
    }

    public static function after(): array
    {
        return ['configuration'];
    }

    public static function boot(Services $services): Extension
    {
        $config = $services->config();
        $dirs = $config['catalogue_dirs'] ?? [];
        if (!\is_array($dirs) || !array_is_list($dirs)) {
            throw ContractViolation::validation('localization.catalogue_dirs is a list of directories.');
        }
        $default = $config['application_default_locale'] ?? Catalogues::MODULE_DEFAULT_LOCALE;

        return new self(new IcuFormatter(), new Catalogues([self::ownCatalogues(), ...$dirs], (string) $default), new FallbackCounts());
    }

    /** The directory of this module's own catalogues (namespace `silokit.localization`). */
    public static function ownCatalogues(): string
    {
        return \dirname(__DIR__, 2) . '/catalogues';
    }

    public function locales(Settings $settings): Locales
    {
        return new SiloLocales($settings);
    }

    public function translator(Locales $locales, ?FallbackCounter $counter = null): Translator
    {
        return new IcuTranslator($this->catalogues, $locales, $counter ?? $this->fallbacks);
    }

    /**
     * The settings this module reads (rule localization.supported), as contracts configuration/definition
     * documents with the application's choice as their defaults. Both are overridable per Silo and are not
     * sensitive. That the default is among the supported locales is checked when they are read.
     *
     * @param list<string> $supported
     * @return list<array<string, mixed>>
     */
    public static function settingDefinitions(string $default, array $supported): array
    {
        LocaleRules::checkSupported($default, $supported);

        return [
            [
                'key' => SiloLocales::DEFAULT_KEY,
                'type' => 'string',
                'description' => 'The locale a request reads when nothing better matches; one of the supported locales.',
                'default' => $default,
                'overridable_at' => ['application', 'silo'],
                'sensitive' => false,
                'max_length' => 11,
                'pattern' => '[a-z]{2,3}(-[A-Z][a-z]{3})?(-([A-Z]{2}|[0-9]{3}))?',
            ],
            [
                'key' => SiloLocales::SUPPORTED_KEY,
                'type' => 'string_list',
                'description' => 'The locales offered (1-50, canonical, no repeats), the default among them.',
                'default' => $supported,
                'overridable_at' => ['application', 'silo'],
                'sensitive' => false,
                'max_items' => LocaleRules::MAX_SUPPORTED,
                'item_max_length' => 11,
            ],
        ];
    }
}
