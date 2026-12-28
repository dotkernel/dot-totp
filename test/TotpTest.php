<?php

declare(strict_types=1);

namespace DotTest\Totp;

use Dot\Totp\Totp;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\RandomException;

use function explode;
use function hash_hmac;
use function intdiv;
use function ord;
use function pack;
use function password_verify;
use function str_pad;
use function strlen;
use function time;

use const STR_PAD_LEFT;

final class TotpTest extends TestCase
{
    private const string SECRET = 'JBSWY3DPEHPK3PXP';

    public function testConstructorDefaults(): void
    {
        $totp = new Totp();

        $this->assertSame(30, $totp->getPeriod());
        $this->assertSame(6, $totp->getDigits());
        $this->assertSame('sha1', $totp->getAlgorithm());
    }

    public function testConstructorCustomValues(): void
    {
        $totp = new Totp(60, 8, 'sha256');

        $this->assertSame(60, $totp->getPeriod());
        $this->assertSame(8, $totp->getDigits());
        $this->assertSame('sha256', $totp->getAlgorithm());
    }

    #[DataProvider('invalidOptionProvider')]
    public function testConstructorRejectsInvalidOptions(int $period, int $digits, string $algorithm): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Totp($period, $digits, $algorithm);
    }

    /**
     * @return iterable<string, array{int, int, string}>
     */
    public static function invalidOptionProvider(): iterable
    {
        yield 'period of zero' => [0, 6, 'sha1'];
        yield 'negative period' => [-30, 6, 'sha1'];
        yield 'zero digits' => [30, 0, 'sha1'];
        yield 'negative digits' => [30, -1, 'sha1'];
        yield 'empty algorithm' => [30, 6, ''];
        yield 'unknown algorithm' => [30, 6, 'test'];
        yield 'algorithm that is not valid for HMAC' => [30, 6, 'crc32'];
        yield 'digest that is too short' => [30, 6, 'md5'];
    }

    public function testAlgorithmIsNotCaseSensitive(): void
    {
        $this->assertSame(
            (new Totp(30, 6, 'sha256'))->getCode(self::SECRET, 59),
            (new Totp(30, 6, 'SHA256'))->getCode(self::SECRET, 59)
        );
    }

    /**
     * @throws RandomException
     */
    public function testGenerateSecretBase32(): void
    {
        $totp = new Totp();

        $this->assertMatchesRegularExpression('/^[A-Z2-7]{16}$/', $totp->generateSecretBase32());
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $totp->generateSecretBase32(32));
    }

    /**
     * @throws RandomException
     */
    #[DataProvider('invalidLengthProvider')]
    public function testGenerateSecretBase32RejectsInvalidLength(int $length): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Totp())->generateSecretBase32($length);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidLengthProvider(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-5];
    }

    #[DataProvider('rfc6238Provider')]
    public function testGetCodeMatchesRfc6238(string $algorithm, string $secret, int $timestamp, string $code): void
    {
        $this->assertSame($code, (new Totp(30, 8, $algorithm))->getCode($secret, $timestamp));
    }

    /**
     * The test vectors from RFC 6238, appendix B, with the secrets in Base32.
     *
     * @return iterable<string, array{string, string, int, string}>
     */
    public static function rfc6238Provider(): iterable
    {
        $sha1   = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $sha256 = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQGEZA';
        $sha512 = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'
            . 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQGEZDGNA';

        yield 'sha1 at 59' => ['sha1', $sha1, 59, '94287082'];
        yield 'sha1 at 1111111109' => ['sha1', $sha1, 1_111_111_109, '07081804'];
        yield 'sha1 at 1111111111' => ['sha1', $sha1, 1_111_111_111, '14050471'];
        yield 'sha1 at 1234567890' => ['sha1', $sha1, 1_234_567_890, '89005924'];
        yield 'sha1 at 2000000000' => ['sha1', $sha1, 2_000_000_000, '69279037'];
        yield 'sha1 at 20000000000' => ['sha1', $sha1, 20_000_000_000, '65353130'];
        yield 'sha256 at 59' => ['sha256', $sha256, 59, '46119246'];
        yield 'sha256 at 1111111109' => ['sha256', $sha256, 1_111_111_109, '68084774'];
        yield 'sha256 at 1111111111' => ['sha256', $sha256, 1_111_111_111, '67062674'];
        yield 'sha256 at 1234567890' => ['sha256', $sha256, 1_234_567_890, '91819424'];
        yield 'sha256 at 2000000000' => ['sha256', $sha256, 2_000_000_000, '90698825'];
        yield 'sha256 at 20000000000' => ['sha256', $sha256, 20_000_000_000, '77737706'];
        yield 'sha512 at 59' => ['sha512', $sha512, 59, '90693936'];
        yield 'sha512 at 1111111109' => ['sha512', $sha512, 1_111_111_109, '25091201'];
        yield 'sha512 at 1111111111' => ['sha512', $sha512, 1_111_111_111, '99943326'];
        yield 'sha512 at 1234567890' => ['sha512', $sha512, 1_234_567_890, '93441116'];
        yield 'sha512 at 2000000000' => ['sha512', $sha512, 2_000_000_000, '38618901'];
        yield 'sha512 at 20000000000' => ['sha512', $sha512, 20_000_000_000, '47863826'];
    }

    public function testGetCodeAndVerifyCode(): void
    {
        $totp = new Totp();
        $code = $totp->getCode(self::SECRET);

        $this->assertTrue($totp->verifyCode(self::SECRET, $code));
        $this->assertTrue($totp->verifyCode(self::SECRET, ' ' . $code . ' '));
        $this->assertFalse($totp->verifyCode(self::SECRET, 'not-a-code'));
        $this->assertFalse($totp->verifyCode(self::SECRET, ''));
    }

    #[DataProvider('unusableSecretProvider')]
    public function testGetCodeRejectsUnusableSecret(string $secret): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Totp())->getCode($secret);
    }

    #[DataProvider('unusableSecretProvider')]
    public function testVerifyCodeRejectsUnusableSecret(string $secret): void
    {
        // Each of these codes is correct for an empty HMAC key at one of the accepted time steps.
        $step = intdiv(time(), 30);
        for ($i = -1; $i <= 2; $i++) {
            $code = $this->calculateCodeForEmptyKey($step + $i);

            $this->assertFalse((new Totp())->verifyCode($secret, $code));
            $this->assertNull((new Totp())->findTimeStep($secret, $code));
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unusableSecretProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'less than one byte' => ['A'];
        yield 'no Base32 character' => ['0189!'];
    }

    /**
     * @param int<-1, 1> $offset
     */
    #[DataProvider('acceptedOffsetProvider')]
    public function testFindTimeStepReturnsMatchingStep(int $offset): void
    {
        // A long period makes it improbable that a time step ends during the test.
        $period = 86400;
        $totp   = new Totp($period, 8);
        $before = intdiv(time(), $period);
        $code   = $totp->getCode(self::SECRET, ($before + $offset) * $period);
        $step   = $totp->findTimeStep(self::SECRET, $code);

        if (intdiv(time(), $period) !== $before) {
            $this->markTestSkipped('A time step ended during the test.');
        }

        $this->assertSame($before + $offset, $step);
        $this->assertTrue($totp->verifyCode(self::SECRET, $code));
    }

    /**
     * @return iterable<string, array{int<-1, 1>}>
     */
    public static function acceptedOffsetProvider(): iterable
    {
        yield 'previous step' => [-1];
        yield 'current step' => [0];
        yield 'next step' => [1];
    }

    public function testCodeOutsideWindowIsRejected(): void
    {
        $totp = new Totp(86400, 8);
        $code = $totp->getCode(self::SECRET, time() - 3 * 86400);

        $this->assertNull($totp->findTimeStep(self::SECRET, $code));
        $this->assertFalse($totp->verifyCode(self::SECRET, $code));
        $this->assertTrue($totp->verifyCode(self::SECRET, $code, 4));
    }

    public function testFindTimeStepReturnsNullForWrongCode(): void
    {
        $this->assertNull((new Totp())->findTimeStep(self::SECRET, 'not-a-code'));
    }

    public function testGetProvisioningUri(): void
    {
        $totp = new Totp(30, 6, 'sha1');

        $this->assertSame(
            'otpauth://totp/test%40example.com?secret=JBSWY3DPEHPK3PXP'
                . '&issuer=My%20App&period=30&digits=6&algorithm=SHA1',
            $totp->getProvisioningUri('test@example.com', 'My App', self::SECRET)
        );
    }

    public function testGetProvisioningUriNormalizesSecret(): void
    {
        $uri = (new Totp())->getProvisioningUri('test@example.com', 'Example', 'jbsw y3dp====');

        $this->assertStringContainsString('?secret=JBSWY3DP&issuer=Example&', $uri);
    }

    public function testGenerateInlineSvgQr(): void
    {
        $totp = new Totp();
        $svg  = $totp->generateInlineSvgQr('test-data', 100);

        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringContainsString('xmlns="http://www.w3.org/2000/svg"', $svg);
        $this->assertStringContainsString('width="100px"', $svg);
        $this->assertStringContainsString('height="100px"', $svg);
    }

    /**
     * @throws RandomException
     */
    public function testGenerateRecoveryCodes(): void
    {
        $totp = new Totp();

        $count     = 5;
        $length    = 8;
        $separator = '-';

        $codes = $totp->generateRecoveryCodes($count, $length, $separator);

        $this->assertCount($count, $codes);

        foreach ($codes as $code) {
            $parts = explode($separator, $code);
            $this->assertCount(2, $parts);
            $this->assertSame(intdiv($length, 2), strlen($parts[0]));
            $this->assertSame(intdiv($length, 2), strlen($parts[1]));
        }
    }

    /**
     * @throws RandomException
     */
    #[DataProvider('invalidLengthProvider')]
    public function testGenerateRecoveryCodesRejectsInvalidLength(int $length): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Totp())->generateRecoveryCodes(2, $length);
    }

    public function testHashRecoveryCodes(): void
    {
        $totp   = new Totp();
        $codes  = ['TEST-RECO', 'RECO-TEST'];
        $hashed = $totp->hashRecoveryCodes($codes);

        $this->assertCount(2, $hashed);

        foreach ($hashed as $i => $hash) {
            $this->assertNotSame($codes[$i], $hash);
            $this->assertTrue(password_verify($codes[$i], $hash));
        }
    }

    public function testValidateRecoveryCode(): void
    {
        $totp = new Totp();

        $codes  = ['TEST-RECO', 'RECO-TEST'];
        $hashed = $totp->hashRecoveryCodes($codes);

        $input  = 'TEST-RECO';
        $result = $totp->validateRecoveryCode($input, $hashed);

        $this->assertTrue($result);
        $this->assertCount(1, $hashed);
        $this->assertFalse(password_verify($input, $hashed[0]));

        $invalid       = 'TEST-TEST';
        $resultInvalid = $totp->validateRecoveryCode($invalid, $hashed);

        $this->assertFalse($resultInvalid);
        $this->assertCount(1, $hashed);
    }

    #[DataProvider('recoveryCodeInputProvider')]
    public function testValidateRecoveryCodeNormalizesInput(string $storedCode, string $input): void
    {
        $totp   = new Totp();
        $hashed = $totp->hashRecoveryCodes([$storedCode]);

        $this->assertTrue($totp->validateRecoveryCode($input, $hashed));
        $this->assertSame([], $hashed);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function recoveryCodeInputProvider(): iterable
    {
        yield 'lowercase input' => ['A2C4E-6GH7J', 'a2c4e-6gh7j'];
        yield 'outer spaces' => ['A2C4E-6GH7J', ' A2C4E-6GH7J '];
        yield 'custom lowercase code' => ['custom-code', 'custom-code'];
    }

    private function calculateCodeForEmptyKey(int $step): string
    {
        $hash   = hash_hmac('sha1', pack('J', $step), '', true);
        $offset = ord($hash[19]) & 0x0F;
        $number = (ord($hash[$offset]) & 0x7F) << 24
            | ord($hash[$offset + 1]) << 16
            | ord($hash[$offset + 2]) << 8
            | ord($hash[$offset + 3]);

        return str_pad((string) ($number % 1_000_000), 6, '0', STR_PAD_LEFT);
    }
}
