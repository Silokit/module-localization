# silokit/module-localization: Localization

> **Status: IN DEVELOPMENT ([D47](https://github.com/Silokit/docs/blob/main/decisions.md#d47), [D50](https://github.com/Silokit/docs/blob/main/decisions.md#d50)). Locale resolution, catalogues, message rendering and formatting are unit-tested and pass the contracts' localization vectors for CLDR 41 on PHP 8.2 with ICU 71.1. Not yet wired into Core or `symfony-bundle`; nothing has run in an application. Not released.**

| | |
| --- | --- |
| **Module ID** | `localization` (`$kit->extension('localization')`) |
| **Composer** | `silokit/module-localization` |
| **Platform** | Application Platform |
| **Scheduled** | Gate 4 with storage and communications ([D33](https://github.com/Silokit/docs/blob/main/decisions.md#d33)); built early on the adoption track ([D38](https://github.com/Silokit/docs/blob/main/decisions.md#d38), D47) |
| **Status** | IN DEVELOPMENT, 0.1.0-dev, not released |
| **Owner** | TBD (`silokit-localization`) |
| **Contracts** | amendment v12.1.17 (D50, approved 5 Dec 2026, decisions L1–L9); domain `localization` 0.1.0; rules `localization.*` |

## 1. Purpose

Let an application and SiloKit's own modules show text, numbers, money and dates in the language a person reads, with the same rules on the server, the web and the app: one locale format, one resolution order, one catalogue format, and formatting pinned to one CLDR version.

## 2. What this version does

- **Locales** (`SiloLocales`, contracts `Locales`): the supported locales and the default come from module-configuration settings `localization.default_locale` and `localization.supported_locales`, which a Silo may override. A request's locale is resolved once: an explicit choice, then the PERSON's preference, then `Accept-Language`, then the Silo default. It is never inferred from country, IP address or currency.
- **Catalogues** (`Catalogues`): JSON files `<namespace>.<locale>.json` of ICU MessageFormat messages, shipped in the release and never edited at run time (L5). An application's namespace is complete in its catalogue default locale. A SiloKit module's namespace (`silokit.<module>`) is complete in English.
- **Translator** (`IcuTranslator`, contracts `Translator`): looks a key up along the locale, its language, the Silo default and the namespace's complete locale. Each fallback is counted with the key and the locales, never the argument values. The message is rendered with the plural rules of the locale where it was found.
- **Rendering** (`MessageRenderer`): only the allowed ICU subset. Every printed value is wrapped in directional isolates (U+2068 … U+2069), including numbers, dates and a plural's `#`. Dates are shown in the time zone of their `ZonedTime`. Argument values are strings, integers or `ZonedTime`, never floats.
- **Formatter** (`IcuFormatter`, contracts `Formatter`):
  - Integers and money use the locale's patterns and symbols, read from intl. Money is laid out from its minor units and the SiloKit currency registry's scale, never through a float.
  - Dates and times use the locale's short patterns, in the time zone passed in.
  - Boot fails unless PHP's intl carries the pinned CLDR version (41).
- **Catalogue check** (`vendor/bin/silokit-catalogues [--default-locale=en] DIR...`): rule localization.completeness for CI. It checks names, keys, the ICU subset, a complete default catalogue and the same arguments in every translation, and lists what each translation lacks.

## 3. Using it

```php
$localization = $kit->extension('localization');
// Until Core hands modules each other's extensions, the framework integration connects them:
$locales = $localization->locales($kit->extension('configuration')->settings);
$translator = $localization->translator($locales);

$resolved = $locales->resolve($context, $request->query->get('lang'), $person['preferred_locale'] ?? null,
    $request->headers->get('Accept-Language'));
$text = $translator->text($context, 'shop.checkout.total', [
    'amount' => $localization->formatter->money($order->total, $resolved['locale']),
    'count' => $order->itemCount,
    'when' => ZonedTime::of($order->placedAt, $personTimeZone),
], $resolved['locale']);
```

Add `LocalizationModule::settingDefinitions($default, $supported)` to module-configuration's `definitions`. The `localization` section of the configuration takes:
- `catalogue_dirs`: the application's catalogue directories. This module's own directory is always added.
- `application_default_locale`: the locale in which the application's catalogues are complete (default `en`).

## 4. Scope and ownership

It owns locale resolution, catalogues and their fallback, message rendering and CLDR formatting. It does not own:
- a PERSON's preferred locale: Core's PERSON directory, `setPreferredLocale`;
- the settings store: module-configuration;
- outbound messages and their `locale`: module-communications;
- localized errors in problem responses: Core and the framework integration (rule localization.errors, not built yet).

It has no database, network, secrets or Policy actions.

## 5. Not built yet

- The `symfony-bundle` bridge, which maps the resolved locale onto the Symfony request and offers the catalogues to Symfony's translator.
- English catalogues for the other SiloKit modules, and localized `title` and `detail` in error responses (rule localization.errors).
- Core handing this module its configuration settings directly, instead of through the framework integration.
- Vectors for a CLDR version after 41. A PHP whose intl carries another CLDR version refuses to boot this module until those vectors exist.
