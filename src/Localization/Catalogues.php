<?php

declare(strict_types=1);

namespace SiloKit\Localization;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Localization\LocaleRules;

/**
 * The catalogue files a release ships (rule localization.catalogue; D50 L5: never edited at run time).
 * Directories are listed at boot; a namespace's files are read and checked the first time one of its keys
 * is asked for. The full check (every namespace, completeness and argument parity) is `check()`, which
 * `bin/silokit-catalogues` runs in CI.
 *
 * A namespace's complete locale is the application's catalogue default, except a SiloKit module's
 * namespace (`silokit.<module>`), whose complete catalogue is English (`en`).
 */
final class Catalogues
{
    public const MODULE_DEFAULT_LOCALE = 'en';
    private const MAX_MESSAGES = 5000;
    private const MAX_FILE_BYTES = 2_000_000;
    private const FILE = '/^(silokit\.[a-z0-9_]+|[a-z0-9_]+)\.([A-Za-z0-9-]+)\.json$/D';

    /** @var array<string, array<string, string>> namespace => locale => path */
    private array $files = [];
    /** @var array<string, array<string, array<string, string>>> namespace => locale => key => message */
    private array $loaded = [];

    /** @param list<string> $directories */
    public function __construct(array $directories, public readonly string $applicationDefault)
    {
        if (LocaleRules::canonical($applicationDefault) !== $applicationDefault) {
            throw ContractViolation::validation('The application default locale is a canonical locale.');
        }
        foreach ($directories as $dir) {
            if (!\is_string($dir) || !is_dir($dir)) {
                throw ContractViolation::validation('A catalogue directory does not exist: ' . (\is_string($dir) ? $dir : '?'));
            }
            foreach (scandir($dir) ?: [] as $name) {
                if (!str_ends_with($name, '.json')) {
                    continue;
                }
                if (preg_match(self::FILE, $name, $m) !== 1) {
                    throw ContractViolation::validation("{$name} is not named <namespace>.<locale>.json.");
                }
                [, $namespace, $locale] = $m;
                if (LocaleRules::catalogueFileName($namespace, $locale) !== $name) {
                    throw ContractViolation::validation("{$name} is not named by its canonical locale.");
                }
                if (isset($this->files[$namespace][$locale])) {
                    throw ContractViolation::validation("Two catalogue files are named {$name}.");
                }
                $this->files[$namespace][$locale] = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $name;
            }
        }
    }

    /** @return list<string> */
    public function namespaces(): array
    {
        $names = array_keys($this->files);
        sort($names, SORT_STRING);

        return $names;
    }

    /** The locale whose catalogue holds every key of the namespace. */
    public function completeLocale(string $namespace): string
    {
        return str_starts_with($namespace, 'silokit.') ? self::MODULE_DEFAULT_LOCALE : $this->applicationDefault;
    }

    /**
     * The namespace a key belongs to: its first segment, or its first two for `silokit.<module>`. An
     * application never uses `silokit`, so no key can belong to two namespaces.
     */
    public function namespaceOf(string $key): string
    {
        $parts = explode('.', $key);
        $namespace = $parts[0] === 'silokit' ? 'silokit.' . ($parts[1] ?? '') : $parts[0];
        if (!isset($this->files[$namespace])) {
            throw ContractViolation::validation("No catalogue has the namespace of {$key}.");
        }

        return $namespace;
    }

    /** @return array<string, array<string, string>> locale => key => message */
    public function of(string $namespace): array
    {
        if (!isset($this->loaded[$namespace])) {
            $catalogues = [];
            foreach ($this->files[$namespace] ?? [] as $locale => $path) {
                $catalogues[$locale] = self::read($path, $namespace, $locale);
            }
            $this->loaded[$namespace] = $catalogues;
        }

        return $this->loaded[$namespace];
    }

    /**
     * Rule localization.completeness for every namespace shipped. Returns, per namespace, the keys each
     * other locale lacks (they fall back at run time).
     *
     * @return array<string, array<string, list<string>>>
     */
    public function check(): array
    {
        $missing = [];
        foreach ($this->namespaces() as $namespace) {
            $missing[$namespace] = LocaleRules::checkCatalogues($namespace, $this->completeLocale($namespace), $this->of($namespace));
        }

        return $missing;
    }

    /** @return array<string, string> key => message, checked against contracts localization/catalogue */
    public static function read(string $path, string $namespace, string $locale): array
    {
        $size = @filesize($path);
        if ($size === false || $size > self::MAX_FILE_BYTES) {
            throw ContractViolation::validation("Catalogue {$namespace}.{$locale} cannot be read or is too large.");
        }
        try {
            $doc = json_decode((string) file_get_contents($path), true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw ContractViolation::validation("Catalogue {$namespace}.{$locale} is not JSON.");
        }
        if (!\is_array($doc) || !self::sameKeys($doc)) {
            throw ContractViolation::validation("Catalogue {$namespace}.{$locale} has exactly namespace, locale and messages.");
        }
        if ($doc['namespace'] !== $namespace || $doc['locale'] !== $locale) {
            throw ContractViolation::validation("Catalogue {$namespace}.{$locale} names another namespace or locale.");
        }
        $messages = $doc['messages'];
        if (!\is_array($messages) || $messages === [] || array_is_list($messages) || \count($messages) > self::MAX_MESSAGES) {
            throw ContractViolation::validation("Catalogue {$namespace}.{$locale} has 1–5,000 messages.");
        }
        $out = [];
        foreach ($messages as $key => $message) {
            LocaleRules::messageKey($namespace, (string) $key);
            LocaleRules::messageArguments($message);
            $out[(string) $key] = $message;
        }

        return $out;
    }

    /** @param array<mixed> $doc */
    private static function sameKeys(array $doc): bool
    {
        $keys = array_keys($doc);
        sort($keys);

        return $keys === ['locale', 'messages', 'namespace'];
    }
}
