<?php

declare(strict_types=1);

namespace SiloKit\Localization;

/**
 * Fallbacks counted in the process, for an observability exporter to read and reset. The default counter;
 * an application can pass its own (a metrics client) instead.
 */
final class FallbackCounts implements FallbackCounter
{
    /** @var array<string, int> "key requested found" => count */
    private array $counts = [];

    public function fellBack(string $key, string $requested, string $found): void
    {
        $this->counts["{$key} {$requested} {$found}"] = ($this->counts["{$key} {$requested} {$found}"] ?? 0) + 1;
    }

    /** @return list<array{key: string, requested: string, found: string, count: int}> */
    public function counts(): array
    {
        $out = [];
        foreach ($this->counts as $id => $count) {
            [$key, $requested, $found] = explode(' ', $id);
            $out[] = ['key' => $key, 'requested' => $requested, 'found' => $found, 'count' => $count];
        }

        return $out;
    }

    /** @return list<array{key: string, requested: string, found: string, count: int}> the counts, then zero */
    public function drain(): array
    {
        $out = $this->counts();
        $this->counts = [];

        return $out;
    }
}
