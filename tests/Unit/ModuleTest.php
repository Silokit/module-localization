<?php

declare(strict_types=1);

namespace SiloKit\Localization\Tests\Unit;

use SiloKit\Contracts\Configuration\SettingRules;
use SiloKit\Contracts\Module\Services;
use SiloKit\Localization\LocalizationModule;
use SiloKit\Localization\Tests\Doubles\Contexts;
use SiloKit\Localization\Tests\Doubles\FixedSettings;

final class ModuleTest extends LocalizationTestCase
{
    public function testItBootsFromItsConfigurationAndConnectsToSettings(): void
    {
        $ext = LocalizationModule::boot(self::services(['catalogue_dirs' => [self::fixtures()], 'application_default_locale' => 'en']));

        self::assertInstanceOf(LocalizationModule::class, $ext);
        self::assertSame('localization', $ext::name());
        self::assertSame(['configuration'], LocalizationModule::after());
        self::assertContains('silokit.localization', $ext->catalogues->namespaces(), 'its own catalogue is always there');
        $settings = new FixedSettings(['localization.default_locale' => 'en', 'localization.supported_locales' => ['en', 'zu']]);
        $translator = $ext->translator($ext->locales($settings));
        self::assertSame('Inqola', $translator->text(Contexts::service(), 'shop.cart', [], 'zu-ZA'));
        self::assertSame(['key' => 'shop.cart', 'requested' => 'zu-ZA', 'found' => 'zu', 'count' => 1], $ext->fallbacks->counts()[0]);
        self::assertSame('41', $ext->formatter->cldrVersion());
    }

    public function testBadConfigurationIsRefused(): void
    {
        self::assertRefused(fn () => LocalizationModule::boot(self::services(['catalogue_dirs' => 'x'])));
        self::assertRefused(fn () => LocalizationModule::boot(self::services(['catalogue_dirs' => ['app' => self::fixtures()]])));
        self::assertRefused(fn () => LocalizationModule::boot(self::services(['application_default_locale' => 'en_GB'])));
        self::assertRefused(fn () => LocalizationModule::boot(self::services(['catalogue_dirs' => [self::fixtures(), self::fixtures()]]))); // the same file twice
    }

    public function testItsSettingDefinitionsAreValidDefinitions(): void
    {
        $definitions = LocalizationModule::settingDefinitions('en-ZA', ['en-ZA', 'zu-ZA']);

        foreach ($definitions as $d) {
            SettingRules::checkDefinition($d);
        }
        self::assertSame(['localization.default_locale', 'localization.supported_locales'], array_column($definitions, 'key'));
        self::assertSame(['en-ZA', 'zu-ZA'], $definitions[1]['default']);
        self::assertSame('zhx-Hant-419', SettingRules::checkValue($definitions[0], 'zhx-Hant-419'), 'the longest locale, 12 characters');
        self::assertSame(['zhx-Hant-419'], SettingRules::checkValue($definitions[1], ['zhx-Hant-419']));
        self::assertRefused(fn () => SettingRules::checkValue($definitions[0], 'en-za'));
        self::assertRefused(fn () => LocalizationModule::settingDefinitions('fr', ['en']));
    }

    /** @param array<string, mixed> $config */
    private static function services(array $config): Services
    {
        return new class ($config) implements Services {
            public function __construct(private readonly array $config)
            {
            }

            public function config(): array
            {
                return $this->config;
            }

            public function clock(): \SiloKit\Contracts\Time\Clock { throw new \LogicException(); }
            public function work(): \SiloKit\Contracts\Database\SiloWork { throw new \LogicException(); }
            public function authorization(): \SiloKit\Contracts\Policy\Authorization { throw new \LogicException(); }
            public function ownSessionAuthorization(): \SiloKit\Contracts\Policy\Authorization { throw new \LogicException(); }
            public function ownSessionAudit(): \SiloKit\Contracts\Audit\AuditWriter { throw new \LogicException(); }
            public function hub(): \PDO { throw new \LogicException(); }
            public function freezes(): \SiloKit\Contracts\Security\FreezeCheck { throw new \LogicException(); }
            public function signals(): \SiloKit\Contracts\Security\SecuritySignals { throw new \LogicException(); }
            public function recoveryPause(): \SiloKit\Contracts\Recovery\RecoveryPause { throw new \LogicException(); }
            public function approvedChanges(): \SiloKit\Contracts\Change\ApprovedChanges { throw new \LogicException(); }
            public function environment(): string { throw new \LogicException(); }
            public function securityMode(): string { throw new \LogicException(); }
            public function connectionFor(\SiloKit\Contracts\Identifier\SiloId $siloId): string { throw new \LogicException(); }
            public function platformSiloId(): \SiloKit\Contracts\Identifier\SiloId { throw new \LogicException(); }
        };
    }
}
