<?php

declare(strict_types=1);

namespace SiloKit\Localization\Tests\Doubles;

use SiloKit\Contracts\Configuration\Settings;
use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Idempotency\IdempotencyKey;

/** Effective setting values per Silo (the Silo layer over the application layer); reads only. */
final class FixedSettings implements Settings
{
    /**
     * @param array<string, mixed> $application key => value
     * @param array<string, array<string, mixed>> $silos silo id => key => value
     */
    public function __construct(private readonly array $application, private readonly array $silos = [])
    {
    }

    public function value(SiloContext $context, string $key, ?string $scope = null): mixed
    {
        $silo = $this->silos[$context->siloId->value] ?? [];

        return \array_key_exists($key, $silo) ? $silo[$key] : ($this->application[$key] ?? throw new \LogicException("No setting {$key}."));
    }

    public function setting(SiloContext $context, string $key, ?string $scope = null): array
    {
        throw new \LogicException('Not used.');
    }

    public function settings(SiloContext $context, ?string $scope = null): array
    {
        throw new \LogicException('Not used.');
    }

    public function versions(SiloContext $context, string $key, ?string $scope = null): array
    {
        throw new \LogicException('Not used.');
    }

    public function set(SiloContext $context, array $request, IdempotencyKey $key): array
    {
        throw new \LogicException('Not used.');
    }

    public function clear(SiloContext $context, array $request, IdempotencyKey $key): array
    {
        throw new \LogicException('Not used.');
    }

    public function rollback(SiloContext $context, array $request, IdempotencyKey $key): array
    {
        throw new \LogicException('Not used.');
    }

    public function overrides(SiloContext $context, string $key): array
    {
        throw new \LogicException('Not used.');
    }
}
