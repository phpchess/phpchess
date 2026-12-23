<?php

/********************************
 * THE KEY PAIRS WEB PUSH NEEDS *
 ********************************/

declare(strict_types=1);

namespace PhpChess\Infra\Notify;

use RuntimeException;

/**
 * The key pairs Web Push needs: made with PHP's own openssl extension.
 *
 * Web Push uses one kind of key only, the curve P-256 ("prime256v1"). A key
 * pair is two pieces of raw bytes:
 *   - the public key, 65 bytes: the byte 4, then the point's x and y, 32 bytes each;
 *   - the private key, 32 bytes: one large secret number.
 * Browsers and settings hold these bytes as base64url text. The openssl
 * functions want them as PEM text instead (the "-----BEGIN ..." format), so
 * this class changes one into the other.
 *
 * Used by PushEncryption, VapidTicket, WebPushSender and ServerSupport.
 */
final class PushKeys
{
    public const int PUBLIC_KEY_BYTES = 65;
    public const int PRIVATE_KEY_BYTES = 32;

    /** The fixed bytes a PEM file has around a P-256 key; they say "this is a key on the curve P-256". */
    private const string PUBLIC_PEM_START = '3059301306072a8648ce3d020106082a8648ce3d030107034200';
    private const string PRIVATE_PEM_START = '30770201010420';
    private const string PRIVATE_PEM_MIDDLE = 'a00a06082a8648ce3d030107a144034200';

    private static ?bool $canMakeKeys = null; // the answer of canMakeKeys(), kept for the rest of the request

    /***********************
     * PUSH KEYS: NEW PAIR *
     ***********************/

    /**
     * Makes a new key pair, as raw bytes.
     *
     * The curve is given inside "ec", so PHP makes the key without reading
     * an openssl.cnf file; on many Windows servers it would not find one.
     *
     * @return array{public: string, private: string} (PHPStan strict code check)
     */
    public static function newPair(): array
    {
        $key = openssl_pkey_new(['ec' => ['curve_name' => 'prime256v1']]);
        $details = $key === false ? false : openssl_pkey_get_details($key);
        $numbers = is_array($details) ? ($details['ec'] ?? null) : null;
        if (!is_array($numbers) || !is_string($numbers['x'] ?? null) || !is_string($numbers['y'] ?? null) || !is_string($numbers['d'] ?? null)) {
            throw new RuntimeException('This server\'s OpenSSL could not make a P-256 key pair.');
        }

        // OpenSSL leaves out zeros at the start of a number; the raw form always has 32 bytes.
        return [
            'public' => "\x04" . self::to32Bytes($numbers['x']) . self::to32Bytes($numbers['y']),
            'private' => self::to32Bytes($numbers['d']),
        ];
    }

    /****************************
     * PUSH KEYS: CAN MAKE KEYS *
     ****************************/

    /** True when this server can really make such a key pair (tried once per request). */
    public static function canMakeKeys(): bool
    {
        if (self::$canMakeKeys === null) {
            try {
                self::newPair();
                self::$canMakeKeys = true;
            } catch (RuntimeException) {
                self::$canMakeKeys = false;
            }
        }

        return self::$canMakeKeys;
    }

    /********************************
     * PUSH KEYS: PUBLIC KEY AS PEM *
     ********************************/

    /** The public key as PEM text for the openssl functions. */
    public static function publicPem(string $publicKey): string
    {
        self::checkLength($publicKey, self::PUBLIC_KEY_BYTES);

        return self::pem('PUBLIC KEY', hex2bin(self::PUBLIC_PEM_START) . $publicKey);
    }

    /*********************************
     * PUSH KEYS: PRIVATE KEY AS PEM *
     *********************************/

    /** The private key as PEM text; the format also holds the public key. */
    public static function privatePem(string $privateKey, string $publicKey): string
    {
        self::checkLength($privateKey, self::PRIVATE_KEY_BYTES);
        self::checkLength($publicKey, self::PUBLIC_KEY_BYTES);

        return self::pem('EC PRIVATE KEY', hex2bin(self::PRIVATE_PEM_START) . $privateKey . hex2bin(self::PRIVATE_PEM_MIDDLE) . $publicKey);
    }

    /****************************
     * PUSH KEYS: BYTES TO TEXT *
     ****************************/

    /** Bytes as base64url text: base64 with "-" and "_" and without "=" at the end. */
    public static function toText(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /****************************
     * PUSH KEYS: TEXT TO BYTES *
     ****************************/

    /** The bytes of a base64url text. */
    public static function fromText(string $text): string
    {
        $bytes = base64_decode(strtr(rtrim($text, '='), '-_', '+/'), true);
        if ($bytes === false) {
            throw new RuntimeException('A push key is not valid base64url text.');
        }

        return $bytes;
    }

    /**********************
     * PUSH KEYS: HELPERS *
     **********************/

    private static function to32Bytes(string $number): string
    {
        return str_pad($number, 32, "\0", STR_PAD_LEFT);
    }

    private static function checkLength(string $key, int $expectedBytes): void
    {
        if (strlen($key) !== $expectedBytes) {
            throw new RuntimeException('A push key has ' . strlen($key) . ' bytes instead of ' . $expectedBytes . '.');
        }
    }

    private static function pem(string $label, string $bytes): string
    {
        return "-----BEGIN {$label}-----\n" . chunk_split(base64_encode($bytes), 64, "\n") . "-----END {$label}-----\n";
    }
}
