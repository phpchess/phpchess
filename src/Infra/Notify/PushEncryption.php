<?php

/*******************************************
 * ENCRYPTS A PUSH MESSAGE FOR ONE BROWSER *
 *******************************************/

declare(strict_types=1);

namespace PhpChess\Infra\Notify;

use RuntimeException;

/**
 * Encrypts a push message for one browser.
 *
 * The push service of the browser maker carries the message but must not be
 * able to read it. The internet standard RFC 8291 says how (RFC 8188 for the
 * layout of the result); all the mathematics is done by PHP's own functions:
 *
 *   1. make a key pair for this one message;
 *   2. our private key and the browser's public key give a shared secret; the
 *      browser gets the same one from its private and our public key;
 *   3. mix in the secret text the browser gave us when it subscribed;
 *   4. work out the encryption key and the start value from it;
 *   5. encrypt with AES-128-GCM, which also notices any change on the way.
 *
 * Used by WebPushSender.
 */
final class PushEncryption
{
    /** Shorter messages are filled up to this length, so their length says nothing about their text. */
    private const int FILLED_LENGTH = 2820;

    /** A push service takes 4096 bytes: 86 go to the header, 16 to the check code and 1 to the end mark. */
    private const int LONGEST_MESSAGE = 3993;

    private const int RECORD_SIZE = 4096;

    /****************************
     * PUSH ENCRYPTION: ENCRYPT *
     ****************************/

    /**
     * The encrypted message, ready to be the body of the request.
     *
     * The last three values are only given by tests, which compare the result
     * with the example printed in the standard.
     *
     * @param string $browserPublicKey  from the browser's subscription ("p256dh"), base64url
     * @param string $browserSecret     from the browser's subscription ("auth"), base64url
     * @param array{public: string, private: string}|null $messageKeys  the key pair for this message; null = a new one (PHPStan strict code check)
     * @param string|null $salt         16 random bytes; null = new ones
     */
    public static function encrypt(
        string $message,
        string $browserPublicKey,
        string $browserSecret,
        ?array $messageKeys = null,
        ?string $salt = null,
        int $filledLength = self::FILLED_LENGTH,
    ): string {
        if (strlen($message) > self::LONGEST_MESSAGE) {
            throw new RuntimeException('The push message is too long.');
        }
        $browserKey = PushKeys::fromText($browserPublicKey);
        $messageKeys ??= PushKeys::newPair();
        $salt ??= random_bytes(16);

        // The secret only we and this browser can work out.
        $sharedSecret = openssl_pkey_derive(
            PushKeys::publicPem($browserKey),
            PushKeys::privatePem($messageKeys['private'], $messageKeys['public']),
        );
        if ($sharedSecret === false) {
            throw new RuntimeException('The browser\'s push key can\'t be used.');
        }

        // hash_hkdf() makes keys of the wanted length out of a secret; the text says what each is for.
        $mixedSecret = hash_hkdf('sha256', $sharedSecret, 32, "WebPush: info\0" . $browserKey . $messageKeys['public'], PushKeys::fromText($browserSecret));
        $encryptionKey = hash_hkdf('sha256', $mixedSecret, 16, "Content-Encoding: aes128gcm\0", $salt);
        $startValue = hash_hkdf('sha256', $mixedSecret, 12, "Content-Encoding: nonce\0", $salt);

        // The byte 2 marks the end of the message; the zeros after it are filling.
        $filledMessage = str_pad($message . "\x02", $filledLength, "\0");
        $checkCode = '';
        $encrypted = openssl_encrypt($filledMessage, 'aes-128-gcm', $encryptionKey, OPENSSL_RAW_DATA, $startValue, $checkCode);
        if ($encrypted === false) {
            throw new RuntimeException('The push message could not be encrypted.');
        }

        // The header tells the browser the salt, the record size and our public key with its length.
        $header = $salt . pack('N', self::RECORD_SIZE) . chr(PushKeys::PUBLIC_KEY_BYTES) . $messageKeys['public'];

        return $header . $encrypted . $checkCode;
    }
}
