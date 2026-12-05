---
name: silokit-module-localization
description: Use when an app needs translated text, a request's locale, or locale-aware numbers, money and dates (D50).
---

1. Reach this module only through Core: `$kit->extension('localization')`. Never import its classes in
   application code; use the `SiloKit\Contracts\Localization` interfaces.
2. Resolve the locale once per request with `Locales::resolve()` (explicit choice, the PERSON's
   preference, `Accept-Language`, the Silo default). Never pick a locale from country, IP or currency.
3. Ship catalogues as `<namespace>.<locale>.json` in the release and run `vendor/bin/silokit-catalogues`
   in CI. The default-locale catalogue must be complete.
4. Pass message arguments as strings, integers (never floats) or `ZonedTime`. Format money with
   `Formatter::money()` from a `Money` (minor units), never from a float.
5. Text is never HTML: escape it where you render it.
