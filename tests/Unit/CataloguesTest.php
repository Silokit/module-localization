<?php

declare(strict_types=1);

namespace SiloKit\Localization\Tests\Unit;

use SiloKit\Localization\Catalogues;
use SiloKit\Localization\LocalizationModule;

final class CataloguesTest extends LocalizationTestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/silokit-cat-' . bin2hex(random_bytes(4));
        mkdir($this->tmp);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->tmp . '/*') ?: []);
        rmdir($this->tmp);
    }

    public function testTheShippedCataloguesPassAndListWhatEachTranslationLacks(): void
    {
        $c = new Catalogues([LocalizationModule::ownCatalogues(), self::fixtures()], 'en');

        self::assertSame(['shop', 'silokit.demo', 'silokit.localization'], $c->namespaces());
        $missing = $c->check();
        self::assertSame(['silokit.demo' => [], 'silokit.localization' => []], array_diff_key($missing, ['shop' => 1]));
        self::assertSame(['shop.apostrophe', 'shop.cart', 'shop.guests', 'shop.hash', 'shop.nested_hash', 'shop.only_en', 'shop.owner', 'shop.pay', 'shop.quoted', 'shop.ready', 'shop.share'], $missing['shop']['ar']);
        self::assertNotContains('shop.pay', $missing['shop']['zu-ZA']);
    }

    public function testAKeyBelongsToOneNamespace(): void
    {
        $this->write('silokit.demo', 'en', ['silokit.demo.x' => 'x']);
        $this->write('silokit.demo_more', 'en', ['silokit.demo_more.x' => 'y']);
        $this->write('shop', 'en', ['shop.x' => 'z']);
        $c = new Catalogues([$this->tmp], 'en');

        self::assertSame('silokit.demo_more', $c->namespaceOf('silokit.demo_more.x'));
        self::assertSame('silokit.demo', $c->namespaceOf('silokit.demo.x.y'));
        self::assertSame('shop', $c->namespaceOf('shop.x'));
        self::assertRefused(fn () => $c->namespaceOf('silokit.x'));
        self::assertRefused(fn () => $c->namespaceOf('silokit'));
        self::assertRefused(fn () => $c->namespaceOf('cart.x'));
    }

    public function testFilesThatBreakTheRulesAreRefused(): void
    {
        $cases = [
            'wrong name' => fn () => file_put_contents($this->tmp . '/shop_en.json', '{}'),
            'non-canonical locale' => fn () => $this->write('shop', 'en-za', ['shop.x' => 'x']),
            'reserved namespace' => fn () => $this->write('silokit', 'en', ['silokit.x' => 'x']),
            'names another locale' => fn () => file_put_contents($this->tmp . '/shop.en.json', json_encode(['namespace' => 'shop', 'locale' => 'zu', 'messages' => ['shop.x' => 'x']])),
            'extra member' => fn () => file_put_contents($this->tmp . '/shop.en.json', json_encode(['namespace' => 'shop', 'locale' => 'en', 'messages' => ['shop.x' => 'x'], 'x' => 1])),
            'no messages' => fn () => file_put_contents($this->tmp . '/shop.en.json', json_encode(['namespace' => 'shop', 'locale' => 'en', 'messages' => []])),
            'key of another namespace' => fn () => $this->write('shop', 'en', ['cart.x' => 'x']),
            'markup' => fn () => $this->write('shop', 'en', ['shop.x' => 'Click <a href="x">here</a>']),
            'not a string' => fn () => file_put_contents($this->tmp . '/shop.en.json', json_encode(['namespace' => 'shop', 'locale' => 'en', 'messages' => ['shop.x' => ['x']]])),
            'not JSON' => fn () => file_put_contents($this->tmp . '/shop.en.json', '{'),
            'default incomplete' => function (): void {
                $this->write('shop', 'en', ['shop.x' => 'x']);
                $this->write('shop', 'zu', ['shop.y' => 'y']);
            },
            'argument parity' => function (): void {
                $this->write('shop', 'en', ['shop.x' => 'Pay {amount}']);
                $this->write('shop', 'zu', ['shop.x' => 'Khokha {imali}']);
            },
            'no default catalogue' => fn () => $this->write('shop', 'zu', ['shop.x' => 'x']),
        ];
        foreach ($cases as $name => $make) {
            array_map('unlink', glob($this->tmp . '/*') ?: []);
            $make();
            try {
                (new Catalogues([$this->tmp], 'en'))->check();
                self::fail("{$name} passed.");
            } catch (\SiloKit\Contracts\Error\ContractViolation $e) {
                self::assertSame('VALIDATION_FAILED', $e->errorCode->value, $name);
            }
        }
        self::assertRefused(fn () => new Catalogues([$this->tmp . '/none'], 'en'));
        self::assertRefused(fn () => new Catalogues([], 'EN'));
    }

    public function testTheCheckToolExitsByResult(): void
    {
        $bin = \dirname(__DIR__, 2) . '/bin/silokit-catalogues';
        $run = static function (array $args) use ($bin): array {
            $p = proc_open([PHP_BINARY, $bin, ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);

            return [proc_close($p), $out];
        };

        [$code, $out] = $run([self::fixtures()]);
        self::assertSame(0, $code, $out);
        self::assertStringContainsString('ok shop (complete in en)', $out);
        self::assertMatchesRegularExpression('/^  zu falls back for: [a-z_., ]*shop\.guests/m', $out);
        $this->write('shop', 'en', ['shop.x' => 'Bold</b>']);
        [$code, $out] = $run([$this->tmp]);
        self::assertSame(1, $code);
        self::assertStringStartsWith('FAIL ', $out);
        self::assertSame(2, $run([])[0]);
        self::assertSame(2, $run(['--strict', self::fixtures()])[0]);
        self::assertSame(1, $run(['--default-locale=zu', self::fixtures()])[0], 'zu is not complete');
    }

    /** @param array<string, mixed> $messages */
    private function write(string $namespace, string $locale, array $messages): void
    {
        file_put_contents("{$this->tmp}/{$namespace}.{$locale}.json", json_encode(['namespace' => $namespace, 'locale' => $locale, 'messages' => $messages]));
    }
}
