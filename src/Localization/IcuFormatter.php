<?php

declare(strict_types=1);

namespace SiloKit\Localization;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Localization\Formatter;
use SiloKit\Contracts\Localization\LocaleFormat;
use SiloKit\Contracts\Localization\LocaleRules;
use SiloKit\Contracts\Money\Money;
use SiloKit\Contracts\Time\Timestamp;

/**
 * Formatting (rule localization.format) with the CLDR data in PHP's intl, whose version this release pins.
 * Integers and money go through LocaleFormat with the locale's patterns and symbols read from intl, so an
 * amount is laid out from its minor units and the SiloKit currency registry's scale, never through a
 * float. Dates and times are ICU's short patterns in the time zone passed in, never the server's.
 */
final class IcuFormatter implements Formatter
{
    /** The CLDR version whose golden vectors this release passes (contracts `cldr.version`). */
    public const PINNED_CLDR = '41';

    /** @var array<string, array<string, mixed>> */
    private array $data = [];

    /** @throws ContractViolation VALIDATION_FAILED when intl's CLDR is not the pinned version */
    public function __construct()
    {
        self::checkCldr(self::intlCldrVersion());
    }

    /** @throws ContractViolation VALIDATION_FAILED unless $version is the pinned CLDR version */
    public static function checkCldr(string $version): void
    {
        if ($version !== self::PINNED_CLDR) {
            throw ContractViolation::validation('module-localization pins CLDR ' . self::PINNED_CLDR . "; this PHP's intl has CLDR {$version} (ICU " . INTL_ICU_VERSION . ').');
        }
    }

    public static function intlCldrVersion(): string
    {
        $bundle = \ResourceBundle::create('supplementalData', 'ICUDATA', false);
        $version = $bundle instanceof \ResourceBundle ? $bundle->get('cldrVersion') : null;

        return \is_string($version) ? $version : 'unknown';
    }

    public function cldrVersion(): string
    {
        return self::PINNED_CLDR;
    }

    /** Money is never negative (Money::of refuses it), so a sign is always the caller's to show. */
    public function money(Money $money, string $locale): string
    {
        $code = $money->currency->code;
        $data = $this->data($locale);
        $data['currency_symbols'] = [$code => self::currencySymbol($locale, $code)];

        return LocaleFormat::money((string) $money->minor, $code, $data);
    }

    public function integer(int|string $value, string $locale): string
    {
        return LocaleFormat::integer((string) $value, $this->data($locale));
    }

    public function date(Timestamp $at, string $timeZone, string $locale): string
    {
        return $this->dateTime($at, $timeZone, $locale, \IntlDateFormatter::SHORT, \IntlDateFormatter::NONE);
    }

    public function time(Timestamp $at, string $timeZone, string $locale): string
    {
        return $this->dateTime($at, $timeZone, $locale, \IntlDateFormatter::NONE, \IntlDateFormatter::SHORT);
    }

    /**
     * The locale's CLDR data in the shape of the contracts vectors' `cldr.locales`, without currency symbols.
     *
     * @return array<string, mixed>
     */
    public function data(string $locale): array
    {
        $locale = LocaleRules::canonical($locale);
        if (!isset($this->data[$locale])) {
            $icu = self::icu($locale);
            $dec = new \NumberFormatter($icu, \NumberFormatter::DECIMAL);
            $cur = new \NumberFormatter($icu, \NumberFormatter::CURRENCY);
            $d = new \IntlDateFormatter($icu, \IntlDateFormatter::SHORT, \IntlDateFormatter::NONE, 'UTC', \IntlDateFormatter::GREGORIAN);
            $t = new \IntlDateFormatter($icu, \IntlDateFormatter::NONE, \IntlDateFormatter::SHORT, 'UTC', \IntlDateFormatter::GREGORIAN);
            $a = new \IntlDateFormatter($icu, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', \IntlDateFormatter::GREGORIAN, 'a');
            $this->data[$locale] = [
                'decimal' => $dec->getSymbol(\NumberFormatter::DECIMAL_SEPARATOR_SYMBOL),
                'group' => $dec->getSymbol(\NumberFormatter::GROUPING_SEPARATOR_SYMBOL),
                'zero' => $dec->getSymbol(\NumberFormatter::ZERO_DIGIT_SYMBOL),
                'decimal_pattern' => $dec->getPattern(),
                'currency_pattern' => $cur->getPattern(),
                'date_short' => $d->getPattern(),
                'time_short' => $t->getPattern(),
                'am_pm' => [$a->format(3600), $a->format(13 * 3600)],
            ];
        }

        return $this->data[$locale];
    }

    public static function currencySymbol(string $locale, string $code): string
    {
        $f = new \NumberFormatter(self::icu(LocaleRules::canonical($locale)) . '@currency=' . $code, \NumberFormatter::CURRENCY);

        return $f->getSymbol(\NumberFormatter::CURRENCY_SYMBOL);
    }

    private function dateTime(Timestamp $at, string $timeZone, string $locale, int $date, int $time): string
    {
        try {
            new \DateTimeZone($timeZone);
        } catch (\Exception) {
            throw ContractViolation::validation("{$timeZone} is not an IANA time zone.");
        }
        $f = new \IntlDateFormatter(self::icu(LocaleRules::canonical($locale)), $date, $time, $timeZone, \IntlDateFormatter::GREGORIAN);
        $text = $f->format($at->value);
        if ($text === false) {
            throw ContractViolation::validation('ICU could not format the date.');
        }

        return $text;
    }

    private static function icu(string $locale): string
    {
        return str_replace('-', '_', $locale);
    }
}
