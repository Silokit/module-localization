<?php

declare(strict_types=1);

namespace SiloKit\Localization;

/**
 * Where run-time fallbacks are counted (rule localization.fallback): the key, the locale asked for and the
 * locale whose catalogue had it; never the argument values.
 */
interface FallbackCounter
{
    public function fellBack(string $key, string $requested, string $found): void;
}
