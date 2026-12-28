<?php

declare(strict_types=1);

namespace DotTest\Totp\TestData;

use Psr\Container\NotFoundExceptionInterface;
use RuntimeException;

final class ServiceNotFoundException extends RuntimeException implements NotFoundExceptionInterface
{
}
