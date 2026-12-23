<?php

/************************************************
 * THE SIGNED TICKET THAT SAYS WHO SENDS A PUSH *
 ************************************************/

declare(strict_types=1);

namespace PhpChess\Infra\Notify;

use RuntimeException;

/**
 * The signed ticket that says who sends a push ("VAPID", RFC 8292).
 *
 * A browser subscribes for one site only, named by the site's public key.
 * With every push the site shows a ticket signed with the matching private
 * key, so nobody else can send to that browser. The ticket is a JSON Web
 * Token: three base64url texts with dots between them,
 *
 *     header . claims . signature
 *
 * This class only makes tickets, always signed with ES256. It can't read
 * one, and there is no way to ask it for an unsigned one.
 *
 * Used by WebPushSender.
 */
final class VapidTicket
{
    /** The standard allows a day at most; half of that leaves room for a wrong server clock. */
    private const int VALID_SECONDS = 43200;

    /**************************************
     * VAPID TICKET: AUTHORIZATION HEADER *
     **************************************/

    /**
     * The value of the request's Authorization header.
     *
     * @param string $endpoint    the browser's address at its push service
     * @param string $contact     how to reach the site: https address or "mailto:..."
     * @param string $publicKey   the site's public key, base64url
     * @param string $privateKey  the site's private key, base64url
     */
    public static function authorization(string $endpoint, string $contact, string $publicKey, string $privateKey, int $now): string
    {
        // A ticket is good for one push service, named by the start of its address.
        $service = 'https://' . parse_url($endpoint, PHP_URL_HOST);
        $port = parse_url($endpoint, PHP_URL_PORT);
        if (is_int($port)) {
            $service .= ':' . $port;
        }

        $header = self::jsonText(['typ' => 'JWT', 'alg' => 'ES256']);
        $claims = self::jsonText(['aud' => $service, 'exp' => $now + self::VALID_SECONDS, 'sub' => $contact]);
        $signature = self::sign($header . '.' . $claims, $publicKey, $privateKey);

        return 'vapid t=' . $header . '.' . $claims . '.' . PushKeys::toText($signature) . ', k=' . $publicKey;
    }

    /*************************
     * VAPID TICKET: HELPERS *
     *************************/

    /**
     * Values as JSON in base64url text.
     *
     * @param array<string, string|int> $values (PHPStan strict code check)
     */
    private static function jsonText(array $values): string
    {
        return PushKeys::toText(json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    /** Signs the text with ES256; the signature is two numbers of 32 bytes each. */
    private static function sign(string $text, string $publicKey, string $privateKey): string
    {
        $pem = PushKeys::privatePem(PushKeys::fromText($privateKey), PushKeys::fromText($publicKey));
        $signature = '';
        if (!openssl_sign($text, $signature, $pem, OPENSSL_ALGO_SHA256) || !is_string($signature)) {
            throw new RuntimeException('The push ticket could not be signed.');
        }

        // OpenSSL packs the two numbers as: 0x30, length, then for each number 0x02, its length, its bytes.
        $firstLength = ord($signature[3]);
        $first = substr($signature, 4, $firstLength);
        $second = substr($signature, 4 + $firstLength + 2);

        return self::to32Bytes($first) . self::to32Bytes($second);
    }

    /** OpenSSL drops zeros at the start of a number, or adds one; the ticket needs exactly 32 bytes. */
    private static function to32Bytes(string $number): string
    {
        return str_pad(ltrim($number, "\0"), 32, "\0", STR_PAD_LEFT);
    }
}
