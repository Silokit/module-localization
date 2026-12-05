<?php

declare(strict_types=1);

namespace SiloKit\Localization\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Localization\Catalogues;
use SiloKit\Localization\FallbackCounts;
use SiloKit\Localization\IcuTranslator;
use SiloKit\Localization\SiloLocales;
use SiloKit\Localization\Tests\Doubles\FixedSettings;

abstract class LocalizationTestCase extends TestCase
{
    protected const FSI = "\u{2068}";
    protected const PDI = "\u{2069}";

    protected static function fixtures(): string
    {
        return \dirname(__DIR__) . '/fixtures/catalogues';
    }

    /** Silo SILO-SHOP defaults to en-ZA; SILO-ZULU overrides it to zu-ZA. */
    protected static function locales(): SiloLocales
    {
        return new SiloLocales(new FixedSettings(
            ['localization.default_locale' => 'en-ZA', 'localization.supported_locales' => ['en-ZA', 'zu-ZA', 'en', 'ar']],
            ['SILO-ZULU' => ['localization.default_locale' => 'zu-ZA']],
        ));
    }

    protected static function translator(?FallbackCounts $counts = null, string $applicationDefault = 'en'): IcuTranslator
    {
        return new IcuTranslator(new Catalogues([self::fixtures()], $applicationDefault), self::locales(), $counts ?? new FallbackCounts());
    }

    protected static function i(string $value): string
    {
        return self::FSI . $value . self::PDI;
    }

    protected static function assertRefused(callable $f, string $code = 'VALIDATION_FAILED'): void
    {
        try {
            $f();
        } catch (ContractViolation $e) {
            self::assertSame($code, $e->errorCode->value);

            return;
        }
        self::fail('Expected a ContractViolation.');
    }
}
