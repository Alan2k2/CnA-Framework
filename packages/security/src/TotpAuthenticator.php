<?php

declare(strict_types=1);

namespace CnA\Security;

/**
 * Zero-dependency RFC 6238 / RFC 4226 TOTP Two-Factor Authentication (2FA/MFA).
 * Compatible with Google Authenticator, Authy, 1Password, and Apple Passwords.
 */
class TotpAuthenticator
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(int $length = 32): string
    {
        $secret = '';
        $max = strlen(self::BASE32_ALPHABET) - 1;
        for ($i = 0; $i < $length; $i++) {
            $secret .= self::BASE32_ALPHABET[random_int(0, $max)];
        }
        return $secret;
    }

    /**
     * Generate cryptographically random single-use recovery codes.
     *
     * @return array<int, string>
     */
    public static function generateRecoveryCodes(int $count = 8): array
    {
        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $codes[] = strtoupper(bin2hex(random_bytes(3)) . '-' . bin2hex(random_bytes(3)));
        }
        return $codes;
    }

    public static function getProvisioningUri(string $secret, string $accountName, string $issuer = 'CnA Framework'): string
    {
        $label = rawurlencode("{$issuer}:{$accountName}");
        return sprintf(
            'otpauth://totp/%s?secret=%s&issuer=%s&algorithm=SHA1&digits=6&period=30',
            $label,
            rawurlencode($secret),
            rawurlencode($issuer)
        );
    }

    public static function generateCode(string $base32Secret, ?int $timestamp = null, int $period = 30, int $digits = 6): string
    {
        $timestamp ??= time();
        $counter = intdiv($timestamp, $period);
        $secretKey = self::base32Decode($base32Secret);

        $binaryCounter = pack('N*', 0) . pack('N*', $counter);
        $hash = hash_hmac('sha1', $binaryCounter, $secretKey, true);
        $offset = ord(substr($hash, -1)) & 0x0F;
        $truncated = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        );

        $otp = $truncated % (10 ** $digits);
        return str_pad((string) $otp, $digits, '0', STR_PAD_LEFT);
    }

    public static function verifyCode(string $base32Secret, string $code, int $window = 1, ?int $timestamp = null, int $period = 30): bool
    {
        $cleanCode = preg_replace('/\s+/', '', $code) ?? '';
        if (strlen($cleanCode) !== 6 || !ctype_digit($cleanCode)) {
            return false;
        }

        $timestamp ??= time();
        for ($i = -$window; $i <= $window; $i++) {
            $expected = self::generateCode($base32Secret, $timestamp + ($i * $period), $period);
            if (hash_equals($expected, $cleanCode)) {
                return true;
            }
        }
        return false;
    }

    protected static function base32Decode(string $secret): string
    {
        $secret = strtoupper(rtrim($secret, '='));
        $bits = '';
        $len = strlen($secret);
        for ($i = 0; $i < $len; $i++) {
            $pos = strpos(self::BASE32_ALPHABET, $secret[$i]);
            if ($pos === false) {
                throw new \InvalidArgumentException('Invalid Base32 character in TOTP secret.');
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }

        $output = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $output .= chr(bindec($byte));
            }
        }
        return $output;
    }
}
