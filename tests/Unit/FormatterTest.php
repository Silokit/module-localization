<?php

declare(strict_types=1);

namespace SiloKit\Localization\Tests\Unit;

use SiloKit\Contracts\Money\Money;
use SiloKit\Contracts\Time\Timestamp;
use SiloKit\Localization\IcuFormatter;

final class FormatterTest extends LocalizationTestCase
{
    public function testItStatesThePinnedCldrVersionWhichIsIntls(): void
    {
        self::assertSame('41', (new IcuFormatter())->cldrVersion());
        self::assertSame('41', IcuFormatter::intlCldrVersion());
        IcuFormatter::checkCldr('41');
        self::assertRefused(fn () => IcuFormatter::checkCldr('42'));
    }

    public function testMoneyComesFromMinorUnitsWithTheRegistryScale(): void
    {
        $f = new IcuFormatter();

        self::assertSame("R\u{00A0}1\u{00A0}234,56", $f->money(Money::of(123456, 'ZAR'), 'en-ZA'));
        self::assertSame('$1,234.56', $f->money(Money::of(123456, 'USD'), 'en'));
        self::assertSame('¥1,234,567', $f->money(Money::of(1234567, 'JPY'), 'en'), 'scale 0');
        self::assertSame("R\u{00A0}9\u{00A0}999\u{00A0}999\u{00A0}999\u{00A0}999\u{00A0}999,99", $f->money(Money::of(999999999999999999, 'ZAR'), 'en-ZA'), 'exact for 18 digits');
    }

    public function testIntegersAndTheirLimits(): void
    {
        $f = new IcuFormatter();

        self::assertSame('1,234,567', $f->integer(1234567, 'en'));
        self::assertSame('999,999,999,999,999,999', $f->integer('999999999999999999', 'en'));
        self::assertSame('١٬٢٣٤', $f->integer(1234, 'ar-EG'));
        self::assertRefused(fn () => $f->integer(-1, 'en'));
        self::assertRefused(fn () => $f->integer('1e3', 'en'));
        self::assertRefused(fn () => $f->integer(1, 'en_ZA'));
    }

    public function testDatesAndTimesUseTheZoneGivenNeverTheServers(): void
    {
        $f = new IcuFormatter();
        $at = Timestamp::parse('2026-12-05T22:30:00Z');
        $server = date_default_timezone_get();
        date_default_timezone_set('Pacific/Kiritimati');
        try {
            self::assertSame('2026/12/06', $f->date($at, 'Africa/Johannesburg', 'en-ZA'));
            self::assertSame('00:30', $f->time($at, 'Africa/Johannesburg', 'en-ZA'));
            self::assertSame('12/5/26', $f->date($at, 'America/New_York', 'en'));
            self::assertSame('5:30 PM', $f->time($at, 'America/New_York', 'en'));
        } finally {
            date_default_timezone_set($server);
        }
        self::assertRefused(fn () => $f->date($at, 'Mars/Olympus', 'en'));
    }
}
