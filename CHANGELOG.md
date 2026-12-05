# Changelog

## Unreleased (0.1.0-dev)

- `IcuTranslator::textWithDefault()`: text for a request with no Silo context yet (public pages, sign-in), with the
  application layer's default locale in place of the Silo's. Used by `symfony-bundle`.

- **Translations and localization (D47, D50 L1–L9).** Contracts pinned at `860f52d`; needs
  `silokit/module-core-contracts` with the localization interfaces (`f5dd04b` or later).
  `LocalizationModule` (provider, `$kit->extension('localization')`):
  - `SiloLocales` (contracts `Locales`, from module-configuration settings, overridable per Silo);
  - `Catalogues` (`<namespace>.<locale>.json`, checked lazily per namespace, fully by `check()`);
  - `IcuTranslator` (contracts `Translator`; fallback chain, fallbacks counted in `FallbackCounts` or an
    application's `FallbackCounter`);
  - `MessageRenderer` (the ICU subset with every printed value isolated, dates in each `ZonedTime`'s zone);
  - `IcuFormatter` (contracts `Formatter`; CLDR 41 from intl, money from minor units, boot refused on
    another CLDR version);
  - `bin/silokit-catalogues` (rule localization.completeness in CI);
  - `LocalizationModule::settingDefinitions()` for module-configuration;
  - an English catalogue for `silokit.localization`.
- Tests: 30 pass (unit and conformance), on PHP 8.2.0 with ICU 71.1 (CLDR 41), on 5 Dec 2026. They cover:
  - every `cldr` vector (252 money, 60 integers, 192 dates and times);
  - intl's CLDR data, which equals the vectors' data for every vector locale;
  - the render, message and catalogue vectors, and the catalogue fixtures;
  - the manifest, the setting definitions and the module's catalogue, against the schemas.
  - A mutation pass (34 mutants) leaves one alive: the constructor's CLDR check, which cannot fail on a PHP
    whose intl has CLDR 41. `checkCldr()` itself is tested.
- Not wired into Core or `symfony-bundle` yet; nothing has run in an application.
