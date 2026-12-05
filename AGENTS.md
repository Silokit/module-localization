# Instructions for agents

- Contracts first: `Silokit/contracts` at `contracts.lock.json` (domain `localization`, rules
  `localization.*`, vectors `conformance/vectors/localization.json`), then `silokit/module-core-contracts`
  (`Localization\Locales`, `Translator`, `Formatter`, `LocaleRules`, `LocaleFormat`, `ZonedTime`).
- Stay inside what this module owns (D50 L1): locale resolution, catalogues and their fallback, message
  rendering, CLDR formatting. It never takes on: a PERSON's preferred locale (Core's PERSON directory),
  the settings store (module-configuration), outbound messages (module-communications), machine
  translation, or translations edited at run time (D50 L5).
- No floats: money is formatted from minor units with the registry's scale; message arguments are
  strings, integers or `ZonedTime`. Formatting is display only; never parse formatted text back.
- The CLDR version is pinned (`IcuFormatter::PINNED_CLDR`). Moving it needs the contracts' vectors for the
  new version first.
- Widen `silokit-module.json` permissions only with the code and tests that need them. It has no
  database, network, secrets or actions today.
- Never Raw: no raw database, HTTP, shell or environment access outside approved adapters.
