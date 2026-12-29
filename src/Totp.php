<?php

declare(strict_types=1);

namespace Dot\Totp;

use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;
use InvalidArgumentException;
use Random\RandomException;

use function array_map;
use function array_values;
use function chr;
use function hash;
use function hash_equals;
use function hash_hmac;
use function hash_hmac_algos;
use function in_array;
use function intdiv;
use function ord;
use function pack;
use function password_hash;
use function password_verify;
use function preg_replace;
use function random_int;
use function rawurlencode;
use function sprintf;
use function str_pad;
use function strlen;
use function strpos;
use function strtolower;
use function strtoupper;
use function substr;
use function time;
use function trim;

use const PASSWORD_DEFAULT;
use const STR_PAD_LEFT;

class Totp
{
    public const string BASE32_CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const int MIN_DIGEST_BYTES = 20;

    public function __construct(
        protected int $period = 30,
        protected int $digits = 6,
        protected string $algorithm = 'sha1'
    ) {
        if ($period < 1) {
            throw new InvalidArgumentException(sprintf('The period must be 1 or more, %d given.', $period));
        }
        if ($digits < 1) {
            throw new InvalidArgumentException(sprintf('The number of digits must be 1 or more, %d given.', $digits));
        }
        if (
            ! in_array(strtolower($algorithm), hash_hmac_algos(), true)
            || strlen(hash($algorithm, '', true)) < self::MIN_DIGEST_BYTES
        ) {
            throw new InvalidArgumentException(sprintf('The algorithm "%s" is not supported.', $algorithm));
        }
    }

    /**
     * @throws RandomException
     */
    public function generateSecretBase32(int $length = 16): string
    {
        if ($length < 1) {
            throw new InvalidArgumentException(sprintf('The secret length must be 1 or more, %d given.', $length));
        }

        $secret = '';
        for ($i = 0; $i < $length; $i++) {
            $secret .= self::BASE32_CHARS[random_int(0, 31)];
        }
        return $secret;
    }

    /**
     * Generate a TOTP code for a given secret and timestamp
     */
    public function getCode(string $secret, ?int $timestamp = null): string
    {
        $timestamp = $timestamp ?? time();
        $counter   = intdiv($timestamp, $this->period);
        $secretKey = $this->base32Decode($secret);

        if ($secretKey === '') {
            throw new InvalidArgumentException('The secret does not contain a usable Base32 value.');
        }

        $binaryCounter = pack('N*', 0) . pack('N*', $counter);
        $hash          = hash_hmac($this->algorithm, $binaryCounter, $secretKey, true);
        $offset        = ord(substr($hash, -1)) & 0x0F;
        $truncatedHash = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        $code = $truncatedHash % (10 ** $this->digits);

        return str_pad((string) $code, $this->digits, '0', STR_PAD_LEFT);
    }

    /**
     * Verify a TOTP code with timing window tolerance
     */
    public function verifyCode(string $secret, string $code, int $window = 1): bool
    {
        return $this->findTimeStep($secret, $code, $window) !== null;
    }

    /**
     * Return the time step that the code matches, or null when the code is not valid.
     * Store the step and reject a step that is not greater, so that a code works only once.
     */
    public function findTimeStep(string $secret, string $code, int $window = 1): ?int
    {
        if ($this->base32Decode($secret) === '') {
            return null;
        }

        $currentStep = intdiv(time(), $this->period);
        $code        = trim($code);

        for ($step = $currentStep - $window; $step <= $currentStep + $window; $step++) {
            if (hash_equals($this->getCode($secret, $step * $this->period), $code)) {
                return $step;
            }
        }

        return null;
    }

    /**
     * Generate the otpauth:// URI for QR code scanning
     */
    public function getProvisioningUri(
        string $label,
        string $issuer,
        string $secret
    ): string {
        $label         = rawurlencode($label);
        $issuerEncoded = rawurlencode($issuer);

        return sprintf(
            'otpauth://totp/%s?secret=%s&issuer=%s&period=%d&digits=%d&algorithm=%s',
            $label,
            $this->normalizeSecret($secret),
            $issuerEncoded,
            $this->period,
            $this->digits,
            strtoupper($this->algorithm)
        );
    }

    /**
     * Generate an inline SVG QR code
     */
    public function generateInlineSvgQr(string $data, int $size = 180): string
    {
        $writer = new SvgWriter();
        $qrCode = new QrCode(
            data: $data,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: $size,
            margin: 0
        );

        $result = $writer->write($qrCode, options: [
            SvgWriter::WRITER_OPTION_EXCLUDE_XML_DECLARATION => true,
        ]);
        return $result->getString();
    }

    private function normalizeSecret(string $secret): string
    {
        return preg_replace('/[^A-Z2-7]/', '', strtoupper($secret)) ?? '';
    }

    /**
     * Decode a base32-encoded string to binary
     */
    private function base32Decode(string $secret): string
    {
        $secret = $this->normalizeSecret($secret);

        $bits     = '';
        $value    = 0;
        $bitCount = 0;

        for ($i = 0; $i < strlen($secret); $i++) {
            $char  = $secret[$i];
            $index = strpos(self::BASE32_CHARS, $char);

            if ($index !== false) {
                $value     = ($value << 5) | $index;
                $bitCount += 5;

                if ($bitCount >= 8) {
                    $bitCount -= 8;
                    $bits     .= chr(($value >> $bitCount) & 0xFF);
                }
            }
        }

        return $bits;
    }

    /**
     * @return list<string>
     * @throws RandomException
     */
    public function generateRecoveryCodes(int $count = 8, int $length = 10, string $separator = '-'): array
    {
        if ($length < 1) {
            throw new InvalidArgumentException(sprintf('The code length must be 1 or more, %d given.', $length));
        }

        $codes = [];

        for ($i = 0; $i < $count; $i++) {
            $code = '';
            for ($j = 0; $j < $length; $j++) {
                $code .= self::BASE32_CHARS[random_int(0, strlen(self::BASE32_CHARS) - 1)];
            }

            $half    = intdiv(strlen($code), 2);
            $code    = substr($code, 0, $half) . $separator . substr($code, $half);
            $codes[] = $code;
        }

        return $codes;
    }

    /**
     * @param array<string> $codes
     * @return array<string>
     */
    public function hashRecoveryCodes(array $codes): array
    {
        return array_map(static fn($code) => password_hash($code, PASSWORD_DEFAULT), $codes);
    }

    /**
     * @param array<string> $hashedCodes
     */
    public function validateRecoveryCode(string $inputCode, array &$hashedCodes): bool
    {
        $normalizedCode = strtoupper(trim($inputCode));

        foreach ($hashedCodes as $index => $hash) {
            if (
                password_verify($inputCode, $hash)
                || ($normalizedCode !== $inputCode && password_verify($normalizedCode, $hash))
            ) {
                unset($hashedCodes[$index]);
                $hashedCodes = array_values($hashedCodes);
                return true;
            }
        }
        return false;
    }

    public function getPeriod(): int
    {
        return $this->period;
    }

    public function getDigits(): int
    {
        return $this->digits;
    }

    public function getAlgorithm(): string
    {
        return $this->algorithm;
    }
}
