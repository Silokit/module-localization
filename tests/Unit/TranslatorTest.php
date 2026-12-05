<?php

declare(strict_types=1);

namespace SiloKit\Localization\Tests\Unit;

use SiloKit\Contracts\Localization\ZonedTime;
use SiloKit\Contracts\Time\Timestamp;
use SiloKit\Localization\Catalogues;
use SiloKit\Localization\FallbackCounts;
use SiloKit\Localization\IcuTranslator;
use SiloKit\Localization\LocalizationModule;
use SiloKit\Localization\Tests\Doubles\Contexts;

final class TranslatorTest extends LocalizationTestCase
{
    public function testTheRequestedLocaleWinsAndValuesAreIsolated(): void
    {
        $counts = new FallbackCounts();
        $text = self::translator($counts)->text(Contexts::service(), 'shop.pay', ['amount' => 'R 10,00', 'name' => 'שרה'], 'zu-ZA');

        self::assertSame('Khokha ' . self::i('R 10,00') . ' ku ' . self::i('שרה'), $text);
        self::assertSame([], $counts->counts(), 'no fallback, nothing counted');
    }

    public function testAMissingKeyFallsBackAlongTheChainAndIsCountedWithoutValues(): void
    {
        $counts = new FallbackCounts();
        $t = self::translator($counts);
        $ctx = Contexts::service();

        self::assertSame('Inqola', $t->text($ctx, 'shop.cart', [], 'ZU-za'), 'zu-ZA lacks it: the language');
        self::assertSame('Trolley', $t->text($ctx, 'shop.cart', [], 'af-ZA'), 'af has nothing: the Silo default en-ZA');
        self::assertSame('English only', $t->text($ctx, 'shop.only_en', [], 'zu-ZA'), 'then the complete locale');
        self::assertSame('English only', $t->text(Contexts::service('SILO-ZULU'), 'shop.only_en', [], 'zu-ZA'));
        self::assertSame([
            ['key' => 'shop.cart', 'requested' => 'zu-ZA', 'found' => 'zu', 'count' => 1],
            ['key' => 'shop.cart', 'requested' => 'af-ZA', 'found' => 'en-ZA', 'count' => 1],
            ['key' => 'shop.only_en', 'requested' => 'zu-ZA', 'found' => 'en', 'count' => 2],
        ], $counts->drain());
        self::assertSame([], $counts->counts());
    }

    public function testTheSiloDefaultComesBeforeTheApplicationDefault(): void
    {
        $t = self::translator();

        self::assertSame('Khokha ' . self::i('1') . ' ku ' . self::i('x'),
            $t->text(Contexts::service('SILO-ZULU'), 'shop.pay', ['amount' => '1', 'name' => 'x'], 'fr'), 'fr: the Silo default zu-ZA');
        self::assertSame('Pay ' . self::i('1') . ' to ' . self::i('x'),
            $t->text(Contexts::service(), 'shop.pay', ['amount' => '1', 'name' => 'x'], 'fr'), 'fr: the Silo default en-ZA lacks it, then en');
        self::assertSame('Cart', $t->text(Contexts::service('SILO-ZULU'), 'shop.cart', [], 'fr'), 'the chain has the Silo default, not its language');
    }

    public function testWithoutASiloTheApplicationDefaultStandsInForTheSilos(): void
    {
        $counts = new FallbackCounts();
        $t = self::translator($counts);

        self::assertSame('Trolley', $t->textWithDefault('en-ZA', 'shop.cart', [], 'af'));
        self::assertSame('Inqola', $t->textWithDefault('EN-za', 'shop.cart', [], 'zu-ZA'));
        self::assertSame(['key' => 'shop.cart', 'requested' => 'af', 'found' => 'en-ZA', 'count' => 1], $counts->counts()[0]);
        self::assertRefused(fn () => $t->textWithDefault('en_ZA', 'shop.cart', [], 'en'));
    }

    public function testPluralsUseTheRulesOfTheLocaleTheMessageWasFoundIn(): void
    {
        $t = self::translator();
        $ctx = Contexts::service();

        self::assertSame(self::i('1') . ' item', $t->text($ctx, 'shop.items', ['count' => 1], 'en'));
        self::assertSame(self::i('1,234') . ' items', $t->text($ctx, 'shop.items', ['count' => 1234], 'en'));
        self::assertSame('عنصران', $t->text($ctx, 'shop.items', ['count' => 2], 'ar'));
        self::assertSame(self::i('٣') . ' عناصر', $t->text($ctx, 'shop.items', ['count' => 3], 'ar'), 'Arabic plural few, Arabic digits');
        self::assertSame(self::i('1') . ' item', $t->text($ctx, 'shop.items', ['count' => 1], 'zu-ZA'), 'found in en: English plural rules');
        self::assertSame(self::i('1') . ' item', $t->text($ctx, 'shop.items', ['count' => 1], 'ja'), 'not Japanese rules, which have only other');
    }

    public function testOffsetsExactCasesAndNestedArguments(): void
    {
        $t = self::translator();
        $ctx = Contexts::service();

        self::assertSame('nobody', $t->text($ctx, 'shop.guests', ['count' => 0, 'host' => 'Thandi'], 'en'));
        self::assertSame(self::i('Thandi'), $t->text($ctx, 'shop.guests', ['count' => 1, 'host' => 'Thandi'], 'en'));
        self::assertSame(self::i('Thandi') . ' and ' . self::i('1') . ' other', $t->text($ctx, 'shop.guests', ['count' => 2, 'host' => 'Thandi'], 'en'));
        self::assertSame(self::i('Thandi') . ' and ' . self::i('4') . ' others', $t->text($ctx, 'shop.guests', ['count' => 5, 'host' => 'Thandi'], 'en'));
        self::assertSame('# is ' . self::i('2'), $t->text($ctx, 'shop.hash', ['count' => 2], 'en'), "'#' is quoted in a plural case");
        self::assertSame('# stays', $t->text($ctx, 'shop.nested_hash', ['count' => 2, 'who' => 'x'], 'en'), 'a # in a nested select is text, as in ICU');
        self::assertSame("It's ready", $t->text($ctx, 'shop.apostrophe', [], 'en'), 'quoting is undone even without arguments');
        self::assertSame('Cart', $t->text($ctx, 'shop.cart', [], 'en'));
        self::assertSame('her shop', $t->text($ctx, 'shop.owner', ['gender' => 'female'], 'en'));
        self::assertSame('their shop', $t->text($ctx, 'shop.owner', ['gender' => 'unknown'], 'en'));
        self::assertSame("It's {literal} for " . self::i('Sipho'), $t->text($ctx, 'shop.quoted', ['name' => 'Sipho'], 'en'));
        self::assertSame(self::i('2,500%') . ' of ' . self::i('12,000'), $t->text($ctx, 'shop.share', ['share' => 25, 'total' => 12000], 'en'),
            'percent multiplies by 100, as ICU does: pass a whole-number ratio');
    }

    public function testDatesAndTimesAreShownInTheirOwnZone(): void
    {
        $at = Timestamp::parse('2026-12-05T22:30:00Z');
        $t = self::translator();
        $ctx = Contexts::service();

        self::assertSame('Ready on ' . self::i('12/6/26') . ' at ' . self::i('12:30 AM'),
            $t->text($ctx, 'shop.ready', ['day' => ZonedTime::of($at, 'Africa/Johannesburg'), 'at' => ZonedTime::of($at, 'Africa/Johannesburg')], 'en'));
        self::assertSame('Ready on ' . self::i('12/5/26') . ' at ' . self::i('12:30 AM'),
            $t->text($ctx, 'shop.ready', ['day' => ZonedTime::of($at, 'America/New_York'), 'at' => ZonedTime::of($at, 'Africa/Johannesburg')], 'en'),
            'each argument in its own zone');
    }

    public function testMissingOrMistypedValuesAndUnknownKeysAreRefused(): void
    {
        $t = self::translator();
        $ctx = Contexts::service();
        $at = ZonedTime::of(Timestamp::parse('2026-12-05T22:30:00Z'), 'UTC');

        self::assertRefused(fn () => $t->text($ctx, 'shop.pay', ['amount' => 'R 1'], 'en'));
        self::assertRefused(fn () => $t->text($ctx, 'shop.pay', ['amount' => 10, 'name' => 'x'], 'en'), 'VALIDATION_FAILED');
        self::assertRefused(fn () => $t->text($ctx, 'shop.items', ['count' => 1.0], 'en'), 'VALIDATION_FAILED');
        self::assertRefused(fn () => $t->text($ctx, 'shop.items', ['count' => '1'], 'en'));
        self::assertRefused(fn () => $t->text($ctx, 'shop.ready', ['day' => $at, 'at' => '10:00'], 'en'));
        self::assertRefused(fn () => $t->text($ctx, 'shop.nope', [], 'en'));
        self::assertRefused(fn () => $t->text($ctx, 'other.key', [], 'en'));
        self::assertRefused(fn () => $t->text($ctx, 'shop.cart', [], 'en_ZA'));
    }

    public function testAModuleNamespaceIsCompleteInEnglishWhateverTheApplicationDefault(): void
    {
        $catalogues = new Catalogues([LocalizationModule::ownCatalogues(), self::fixtures()], 'zu');
        $t = new IcuTranslator($catalogues, self::locales(), new FallbackCounts());

        self::assertSame('en', $catalogues->completeLocale('silokit.localization'));
        self::assertSame('zu', $catalogues->completeLocale('shop'));
        self::assertSame('Language', $t->text(Contexts::service('SILO-ZULU'), 'silokit.localization.switcher.label', [], 'zu-ZA'));
        self::assertSame(self::i('fr') . ' is not one of the languages offered here.',
            $t->text(Contexts::service(), 'silokit.localization.errors.unsupported_locale', ['locale' => 'fr'], 'fr'));
    }
}
