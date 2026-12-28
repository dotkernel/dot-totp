<?php

declare(strict_types=1);

namespace DotTest\Totp;

use Dot\Totp\TotpFactory;
use DotTest\Totp\TestData\ArrayContainer;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;

final class TotpFactoryTest extends TestCase
{
    /**
     * @param array<string, mixed> $config
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[DataProvider('validConfigProvider')]
    public function testInvokeReadsEachOption(array $config, int $period, int $digits, string $algorithm): void
    {
        $totp = (new TotpFactory())(new ArrayContainer(['config' => $config]));

        $this->assertSame($period, $totp->getPeriod());
        $this->assertSame($digits, $totp->getDigits());
        $this->assertSame($algorithm, $totp->getAlgorithm());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int, int, string}>
     */
    public static function validConfigProvider(): iterable
    {
        yield 'no configuration' => [[], 30, 6, 'sha1'];
        yield 'no options' => [['dot_totp' => []], 30, 6, 'sha1'];
        yield 'only period' => [['dot_totp' => ['options' => ['period' => 60]]], 60, 6, 'sha1'];
        yield 'only digits' => [['dot_totp' => ['options' => ['digits' => 8]]], 30, 8, 'sha1'];
        yield 'only algorithm' => [['dot_totp' => ['options' => ['algorithm' => 'sha256']]], 30, 6, 'sha256'];
        yield 'all options' => [
            ['dot_totp' => ['options' => ['period' => 60, 'digits' => 8, 'algorithm' => 'sha512']]],
            60,
            8,
            'sha512',
        ];
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function testInvokeRejectsPeriodThatIsNotNumeric(): void
    {
        $container = new ArrayContainer(['config' => ['dot_totp' => ['options' => ['period' => 'abc']]]]);

        $this->expectException(InvalidArgumentException::class);

        (new TotpFactory())($container);
    }
}
