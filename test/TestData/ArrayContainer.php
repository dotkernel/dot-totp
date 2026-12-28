<?php

declare(strict_types=1);

namespace DotTest\Totp\TestData;

use Psr\Container\ContainerInterface;

use function array_key_exists;

final class ArrayContainer implements ContainerInterface
{
    /**
     * @param array<string, mixed> $services
     */
    public function __construct(
        private readonly array $services = [],
    ) {
    }

    public function get(string $id): mixed
    {
        return $this->services[$id] ?? throw new ServiceNotFoundException($id);
    }

    public function has(string $id): bool
    {
        return array_key_exists($id, $this->services);
    }
}
