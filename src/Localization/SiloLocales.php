<?php

declare(strict_types=1);

namespace SiloKit\Localization;

use SiloKit\Contracts\Configuration\Settings;
use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Localization\LocaleRules;
use SiloKit\Contracts\Localization\Locales;

/**
 * Locales from module-configuration settings `localization.default_locale` and
 * `localization.supported_locales` (rule localization.supported), so a Silo can override the
 * application's choice. A Silo's country never selects a locale. Settings that break the rule (a default
 * outside the list, a non-canonical tag) fail loudly rather than guess.
 */
final class SiloLocales implements Locales
{
    public const DEFAULT_KEY = 'localization.default_locale';
    public const SUPPORTED_KEY = 'localization.supported_locales';

    public function __construct(private readonly Settings $settings)
    {
    }

    public function supported(SiloContext $context): array
    {
        $default = $this->settings->value($context, self::DEFAULT_KEY);

        return [
            'default_locale' => $default,
            'supported_locales' => LocaleRules::checkSupported($default, $this->settings->value($context, self::SUPPORTED_KEY)),
        ];
    }

    public function default(SiloContext $context): string
    {
        return $this->supported($context)['default_locale'];
    }

    public function resolve(SiloContext $context, ?string $explicit, ?string $preference, ?string $acceptLanguage): array
    {
        $s = $this->supported($context);

        return LocaleRules::resolve($explicit, $preference, $acceptLanguage, $s['default_locale'], $s['supported_locales']);
    }

    public function canonical(string $tag): string
    {
        return LocaleRules::canonical($tag);
    }

    public function direction(string $tag): string
    {
        return LocaleRules::direction($tag); // canonicalizes, refusing anything but a locale
    }
}
