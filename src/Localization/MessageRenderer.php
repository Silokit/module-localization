<?php

declare(strict_types=1);

namespace SiloKit\Localization;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Localization\LocaleRules;
use SiloKit\Contracts\Localization\ZonedTime;

/**
 * Renders one catalogue message (rules localization.message and localization.isolate) with PHP's ICU.
 *
 * ICU formats dates in one time zone per formatter and never isolates what it inserts, so every argument
 * that prints a value is replaced before ICU sees the message: `{n, number}`, `{t, date, short}`,
 * `{t, time}` and a plural's `#` become simple arguments holding text formatted here (dates in the
 * ZonedTime's own zone), and every printed value is wrapped in U+2068 … U+2069. ICU then only chooses
 * plural, selectordinal and select cases and undoes apostrophe quoting. Values are strings for simple and
 * select arguments, integers for number and plural arguments (never floats), ZonedTime for date and time.
 */
final class MessageRenderer
{
    private const DATE_STYLES = [
        'short' => \IntlDateFormatter::SHORT,
        'medium' => \IntlDateFormatter::MEDIUM,
        'long' => \IntlDateFormatter::LONG,
        'full' => \IntlDateFormatter::FULL,
    ];

    /** @var array<string, string|int> values ICU gets, by argument name */
    private array $values = [];
    private int $synthetic = 0;

    /** @param array<string, mixed> $params */
    private function __construct(
        private readonly string $s,
        private readonly string $icuLocale,
        private readonly array $params,
    ) {
    }

    /**
     * @param array<string, mixed> $params
     * @throws ContractViolation VALIDATION_FAILED for a message outside the subset, or a missing or mistyped value
     */
    public static function render(string $message, array $params, string $locale): string
    {
        $locale = LocaleRules::canonical($locale);
        foreach (LocaleRules::messageArguments($message) as $name => $kind) {
            $value = $params[$name] ?? null;
            $ok = match ($kind) {
                'simple', 'select' => \is_string($value),
                'number', 'plural', 'selectordinal' => \is_int($value),
                'date', 'time' => $value instanceof ZonedTime,
            };
            if (!$ok) {
                $expected = match ($kind) {
                    'simple', 'select' => 'a string',
                    'number', 'plural', 'selectordinal' => 'an integer',
                    'date', 'time' => 'a ZonedTime',
                };
                throw ContractViolation::validation("Argument {$name} needs {$expected}.");
            }
        }
        $renderer = new self($message, str_replace('-', '_', $locale), $params);
        [$pattern] = $renderer->message(0, false, null);
        if ($renderer->values === [] && $pattern === $message && !str_contains($message, "'")) {
            return $message;
        }
        $text = \MessageFormatter::formatMessage($renderer->icuLocale, $pattern, $renderer->values);
        if ($text === false) {
            throw ContractViolation::validation('ICU could not render the message: ' . intl_get_error_message());
        }

        return $text;
    }

    /**
     * Copies message text up to its end (or the `}` closing a case when $nested), replacing printed
     * arguments. $pound is the plural whose `#` this text prints: [name, offset], for a plural's own cases only.
     *
     * @param array{0: string, 1: int}|null $pound
     * @return array{0: string, 1: int}
     */
    private function message(int $i, bool $nested, ?array $pound): array
    {
        $s = $this->s;
        $n = \strlen($s);
        $out = '';
        while ($i < $n) {
            $c = $s[$i];
            if ($c === "'") {
                $next = substr($s, $i + 1, 1);
                if ($next === "'") {
                    $out .= "''";
                    $i += 2;
                } elseif ($next === '{' || $next === '}' || ($pound !== null && $next === '#')) {
                    $j = (int) strpos($s, "'", $i + 1);
                    $out .= substr($s, $i, $j - $i + 1);
                    $i = $j + 1;
                } else {
                    $out .= "'";
                    ++$i;
                }
            } elseif ($c === '{') {
                [$arg, $i] = $this->argument($i + 1);
                $out .= $arg;
            } elseif ($c === '}' && $nested) {
                return [$out, $i];
            } elseif ($c === '#' && $pound !== null) {
                $out .= $this->printed($this->number('integer', $this->params[$pound[0]] - $pound[1]));
                ++$i;
            } else {
                $out .= $c;
                ++$i;
            }
        }

        return [$out, $i];
    }

    /** @return array{0: string, 1: int} the replacement and the offset after the argument's `}` */
    private function argument(int $i): array
    {
        $s = $this->s;
        [$name, $i] = $this->match($i, '\s*([a-z][a-z0-9_]*)\s*');
        if ($s[$i] === '}') {
            return [$this->printed((string) $this->params[$name]), $i + 1];
        }
        [$kind, $i] = $this->match($i + 1, '\s*([a-z]+)\s*');
        if (\in_array($kind, ['number', 'date', 'time'], true)) {
            $style = null;
            if ($s[$i] === ',') {
                [$style, $i] = $this->match($i + 1, '\s*([a-z]+)\s*');
            }
            $value = $this->params[$name];
            $text = $kind === 'number' ? $this->number($style ?? 'decimal', $value) : $this->dateTime($kind, $style ?? 'medium', $value);

            return [$this->printed($text), $i + 1];
        }
        // plural, selectordinal or select: keep the header and cases, rewrite each case's text.
        $plural = $kind !== 'select';
        $this->values[$name] = $this->params[$name];
        $out = '{' . $name . ', ' . $kind . ',';
        $offset = 0;
        ++$i;
        if ($plural && preg_match('/\G\s*offset:([0-9]+)/', $s, $m, 0, $i) === 1) {
            $offset = (int) $m[1];
            $out .= ' offset:' . $m[1];
            $i += \strlen($m[0]);
        }
        while (true) {
            [$case, $i] = $this->match($i, '\s*(=[0-9]+|[a-z0-9_]+|)\s*');
            if ($case === '') {
                break;
            }
            [$text, $i] = $this->message($i + 1, true, $plural ? [$name, $offset] : null);
            $out .= ' ' . $case . ' {' . $text . '}';
            ++$i;
        }

        return [$out . '}', $i + 1];
    }

    /** A simple argument holding already formatted text, isolated. */
    private function printed(string $text): string
    {
        $name = 'Z' . ++$this->synthetic; // argument names in catalogues are lowercase, so this never clashes
        $this->values[$name] = LocaleRules::FSI . $text . LocaleRules::PDI;

        return '{' . $name . '}';
    }

    private function number(string $style, int $value): string
    {
        $f = new \NumberFormatter($this->icuLocale, $style === 'percent' ? \NumberFormatter::PERCENT : \NumberFormatter::DECIMAL);
        $text = $f->format($value, \NumberFormatter::TYPE_INT64);
        if ($text === false) {
            throw ContractViolation::validation('ICU could not format the number.');
        }

        return $text;
    }

    private function dateTime(string $kind, string $style, ZonedTime $value): string
    {
        $f = new \IntlDateFormatter(
            $this->icuLocale,
            $kind === 'date' ? self::DATE_STYLES[$style] : \IntlDateFormatter::NONE,
            $kind === 'time' ? self::DATE_STYLES[$style] : \IntlDateFormatter::NONE,
            $value->timeZone,
            \IntlDateFormatter::GREGORIAN,
        );
        $text = $f->format($value->at->value);
        if ($text === false) {
            throw ContractViolation::validation('ICU could not format the date.');
        }

        return $text;
    }

    /** @return array{0: string, 1: int} the first group and the offset after the whole match */
    private function match(int $i, string $pattern): array
    {
        if (preg_match('/\G' . $pattern . '/', $this->s, $m, 0, $i) !== 1) {
            throw ContractViolation::validation('The message is outside the ICU MessageFormat subset SiloKit allows.');
        }

        return [$m[1], $i + \strlen($m[0])];
    }
}
