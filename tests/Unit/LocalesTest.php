<?php

declare(strict_types=1);

namespace SiloKit\Localization\Tests\Unit;

use SiloKit\Localization\SiloLocales;
use SiloKit\Localization\Tests\Doubles\Contexts;
use SiloKit\Localization\Tests\Doubles\FixedSettings;

final class LocalesTest extends LocalizationTestCase
{
    public function testSupportedLocalesComeFromSettingsAndASiloMayOverrideThem(): void
    {
        $l = self::locales();

        self::assertSame(['default_locale' => 'en-ZA', 'supported_locales' => ['en-ZA', 'zu-ZA', 'en', 'ar']], $l->supported(Contexts::service()));
        self::assertSame('zu-ZA', $l->default(Contexts::service('SILO-ZULU')));
    }

    public function testResolutionOrder(): void
    {
        $l = self::locales();
        $ctx = Contexts::service();

        self::assertSame(['locale' => 'zu-ZA', 'source' => 'explicit', 'direction' => 'ltr'], $l->resolve($ctx, 'ZU-za', 'en', 'ar'));
        self::assertSame(['locale' => 'en', 'source' => 'preference', 'direction' => 'ltr'], $l->resolve($ctx, 'fr', 'en', 'ar'));
        self::assertSame(['locale' => 'ar', 'source' => 'negotiated', 'direction' => 'rtl'], $l->resolve($ctx, null, 'fr-FR', 'fr, ar-EG;q=0.5'));
        self::assertSame(['locale' => 'en-ZA', 'source' => 'default', 'direction' => 'ltr'], $l->resolve($ctx, null, null, 'fr'));
        self::assertSame(['locale' => 'zu-ZA', 'source' => 'default', 'direction' => 'ltr'], $l->resolve(Contexts::service('SILO-ZULU'), null, null, null));
    }

    public function testCanonicalAndDirection(): void
    {
        $l = self::locales();

        self::assertSame('sr-Latn-RS', $l->canonical('SR-latn-rs'));
        self::assertSame('rtl', $l->direction('he'));
        self::assertSame('rtl', $l->direction('AR-eg'), 'canonicalized first');
        self::assertSame('ltr', $l->direction('az-Latn'));
        self::assertRefused(fn () => $l->canonical('en-US-x-private'));
        self::assertRefused(fn () => $l->direction('en_US'));
    }

    public function testSettingsThatBreakTheRuleFailLoudly(): void
    {
        $outside = new SiloLocales(new FixedSettings(['localization.default_locale' => 'fr', 'localization.supported_locales' => ['en']]));
        $raw = new SiloLocales(new FixedSettings(['localization.default_locale' => 'en-za', 'localization.supported_locales' => ['en-za']]));

        self::assertRefused(fn () => $outside->resolve(Contexts::service(), null, null, null));
        self::assertRefused(fn () => $raw->default(Contexts::service()));
    }
}
