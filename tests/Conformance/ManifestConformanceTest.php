<?php

declare(strict_types=1);

namespace SiloKit\Localization\Tests\Conformance;

use Opis\JsonSchema\Validator;

final class ManifestConformanceTest extends ContractsTestCase
{
    public function testTheModuleManifestIsValidAndLeastPrivilege(): void
    {
        $manifest = json_decode((string) file_get_contents(\dirname(__DIR__, 2) . '/silokit-module.json'));
        $v = new Validator();
        $v->resolver()->registerPrefix('https://silokit.local/contracts/', self::dir() . '/');
        self::assertTrue($v->validate($manifest, 'https://silokit.local/contracts/schemas/module/manifest.schema.json')->isValid());
        self::assertSame('optional', $manifest->class);
        self::assertSame('none', $manifest->permissions->database, 'catalogues ship as files; nothing is stored');
        self::assertSame([], $manifest->permissions->network_hosts);
        self::assertSame([], $manifest->permissions->secrets);
        self::assertSame([], $manifest->permissions->actions);
        self::assertSame([], $manifest->events->publishes);
        foreach ($manifest->capabilities as $c) {
            self::assertTrue(interface_exists($c->extension_contract), $c->extension_contract);
        }
    }

    public function testItsOwnCataloguesAndSettingDefinitionsMatchTheContracts(): void
    {
        $v = new Validator();
        $v->resolver()->registerPrefix('https://silokit.local/contracts/', self::dir() . '/');
        foreach (glob(\SiloKit\Localization\LocalizationModule::ownCatalogues() . '/*.json') ?: [] as $file) {
            $doc = json_decode((string) file_get_contents($file));
            self::assertTrue($v->validate($doc, 'https://silokit.local/contracts/schemas/localization/catalogue.schema.json')->isValid(), $file);
        }
        foreach (\SiloKit\Localization\LocalizationModule::settingDefinitions('en-ZA', ['en-ZA', 'zu-ZA']) as $d) {
            $doc = json_decode((string) json_encode($d));
            self::assertTrue($v->validate($doc, 'https://silokit.local/contracts/schemas/configuration/definition.schema.json')->isValid(), $d['key']);
        }
        $supported = json_decode('{"default_locale":"en-ZA","supported_locales":["en-ZA","zu-ZA"]}');
        self::assertTrue($v->validate($supported, 'https://silokit.local/contracts/schemas/localization/supported-locales.schema.json')->isValid());
    }
}
