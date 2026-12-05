<?php

declare(strict_types=1);

namespace SiloKit\Localization;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Localization\LocaleRules;
use SiloKit\Contracts\Localization\Locales;
use SiloKit\Contracts\Localization\Translator;

/**
 * Text by key (rules localization.fallback, message, isolate). The key is looked up along the locale, its
 * language, the Silo's default and the namespace's complete locale; the message is rendered with the plural
 * rules of the locale it was found in, so the grammar matches the words.
 */
final class IcuTranslator implements Translator
{
    public function __construct(
        private readonly Catalogues $catalogues,
        private readonly Locales $locales,
        private readonly FallbackCounter $fallbacks,
    ) {
    }

    public function text(SiloContext $context, string $key, array $params, string $locale): string
    {
        $locale = LocaleRules::canonical($locale);
        $namespace = $this->catalogues->namespaceOf($key);
        LocaleRules::messageKey($namespace, $key);
        $chain = LocaleRules::fallbackChain($locale, $this->locales->default($context), $this->catalogues->completeLocale($namespace));
        try {
            $found = LocaleRules::lookup($key, $chain, $this->catalogues->of($namespace));
        } catch (ContractViolation) {
            throw ContractViolation::validation("Unknown message key {$key}.");
        }
        if ($found['locale'] !== $locale) {
            $this->fallbacks->fellBack($key, $locale, $found['locale']);
        }

        return MessageRenderer::render($found['message'], $params, $found['locale']);
    }
}
