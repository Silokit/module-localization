<?php

declare(strict_types=1);

namespace SiloKit\Localization\Tests\Conformance;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Localization\LocaleFormat;
use SiloKit\Contracts\Localization\ZonedTime;
use SiloKit\Contracts\Money\Money;
use SiloKit\Contracts\Time\Timestamp;
use SiloKit\Localization\Catalogues;
use SiloKit\Localization\IcuFormatter;
use SiloKit\Localization\MessageRenderer;

/** The module against `conformance/vectors/localization.json` at the pinned contracts commit. */
final class LocalizationVectorsTest extends ContractsTestCase
{
    /** @return array<string, mixed> */
    private static function vectors(): array
    {
        return json_decode((string) file_get_contents(self::dir() . '/conformance/vectors/localization.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testThePinnedCldrIsTheVectorsAndIntlsDataIsTheVectorsData(): void
    {
        $cldr = self::vectors()['cldr'];
        $f = new IcuFormatter();

        self::assertSame($cldr['version'], $f->cldrVersion());
        foreach ($cldr['locales'] as $locale => $expected) {
            $data = $f->data($locale);
            foreach (array_keys($expected['currency_symbols']) as $code) {
                $data['currency_symbols'][$code] = IcuFormatter::currencySymbol($locale, $code);
            }
            ksort($data);
            ksort($expected);
            self::assertSame($expected, $data, $locale);
        }
    }

    public function testFormattingCases(): void
    {
        $cldr = self::vectors()['cldr'];
        $f = new IcuFormatter();
        $n = 0;
        foreach ($cldr['money'] as $c) {
            self::assertSame($c['text'], $f->money(Money::of((int) $c['amount'], $c['currency']), $c['locale']), json_encode($c, JSON_UNESCAPED_UNICODE));
            ++$n;
        }
        foreach ($cldr['integers'] as $c) {
            self::assertSame($c['text'], $f->integer($c['value'], $c['locale']), json_encode($c, JSON_UNESCAPED_UNICODE));
            ++$n;
        }
        foreach ($cldr['dates'] as $c) {
            $at = Timestamp::parse($c['at']);
            $text = match ($c['style']) {
                'date_short' => $f->date($at, $c['time_zone'], $c['locale']),
                'time_short' => $f->time($at, $c['time_zone'], $c['locale']),
            };
            self::assertSame($c['text'], $text, json_encode($c, JSON_UNESCAPED_UNICODE));
            // and the contracts' own formatter, from the data intl gives, agrees with ICU
            self::assertSame($c['text'], LocaleFormat::dateTime($c['at'], $c['time_zone'], $c['style'], $f->data($c['locale'])));
            ++$n;
        }
        self::assertSame(\count($cldr['money']) + \count($cldr['integers']) + \count($cldr['dates']), $n);
    }

    public function testRenderCases(): void
    {
        foreach (self::vectors()['render'] as $c) {
            $render = static fn (): string => MessageRenderer::render($c['message'], $c['params'], 'en');
            if (($c['error'] ?? null) === 'UNSUPPORTED_BY_REFERENCE') {
                // the reference renders simple arguments only; ICU renders typed ones, isolated like the rest
                self::assertSame("\u{2068}1\u{2069}", $render(), $c['name']);
            } elseif (isset($c['error'])) {
                self::assertRefusedWith($c['error'], $render, $c['name']);
            } else {
                self::assertSame($c['text'], $render(), $c['name']);
            }
        }
    }

    public function testEveryAllowedMessageRendersAndEveryRefusedOneIsRefused(): void
    {
        $zoned = ZonedTime::of(Timestamp::parse('2026-01-01T13:00:00Z'), 'Africa/Johannesburg');
        foreach (self::vectors()['messages'] as $c) {
            $render = static function () use ($c, $zoned): string {
                $params = [];
                foreach ($c['arguments'] ?? [] as $name => $kind) {
                    $params[$name] = match ($kind) {
                        'simple', 'select' => 'female',
                        'number', 'plural', 'selectordinal' => 2,
                        'date', 'time' => $zoned,
                    };
                }

                return MessageRenderer::render($c['message'], $params, 'en');
            };
            if (isset($c['error'])) {
                self::assertRefusedWith($c['error'], $render, $c['name']);
            } else {
                self::assertIsString($render(), $c['name']);
            }
        }
    }

    public function testCatalogueFilesAndCompleteness(): void
    {
        $tmp = sys_get_temp_dir() . '/silokit-vec-' . bin2hex(random_bytes(4));
        mkdir($tmp);
        try {
            foreach (self::vectors()['catalogues'] as $c) {
                array_map('unlink', glob($tmp . '/*') ?: []);
                $check = function () use ($c, $tmp): array {
                    foreach ($c['catalogues'] as $locale => $messages) {
                        file_put_contents("{$tmp}/{$c['namespace']}.{$locale}.json",
                            json_encode(['namespace' => $c['namespace'], 'locale' => (string) $locale, 'messages' => (object) $messages]));
                    }

                    return (new Catalogues([$tmp], $c['default_locale']))->check()[$c['namespace']] ?? [];
                };
                if (isset($c['error'])) {
                    self::assertRefusedWith($c['error'], $check, $c['name']);
                } else {
                    self::assertSame($c['missing'], $check(), $c['name']);
                }
            }
            foreach (['valid', 'invalid'] as $kind) {
                foreach (glob(self::dir() . "/fixtures/{$kind}/localization__catalogue__*.json") ?: [] as $fixture) {
                    array_map('unlink', glob($tmp . '/*') ?: []);
                    $doc = json_decode((string) file_get_contents($fixture), true);
                    $check = static function () use ($doc, $tmp, $fixture): void {
                        copy($fixture, "{$tmp}/{$doc['namespace']}.{$doc['locale']}.json");
                        (new Catalogues([$tmp], 'en'))->of($doc['namespace']);
                    };
                    if ($kind === 'valid') {
                        $check();
                        self::assertTrue(true);
                    } else {
                        self::assertRefusedWith('VALIDATION_FAILED', $check, basename($fixture));
                    }
                }
            }
        } finally {
            array_map('unlink', glob($tmp . '/*') ?: []);
            rmdir($tmp);
        }
    }

    private static function assertRefusedWith(string $code, callable $f, string $name): void
    {
        try {
            $f();
        } catch (ContractViolation $e) {
            self::assertSame($code, $e->errorCode->value, $name);

            return;
        }
        self::fail("{$name} was not refused.");
    }
}
