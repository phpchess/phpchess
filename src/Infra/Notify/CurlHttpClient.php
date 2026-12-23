<?php

/********************************************************
 * SENDS ONE REQUEST TO A PUSH SERVICE, WITH PHP'S CURL *
 ********************************************************/

declare(strict_types=1);

namespace PhpChess\Infra\Notify;

/**
 * Sends one request to a push service, with PHP's curl.
 *
 * WebPushSender hands over the address, the headers and the encrypted body
 * and gets the status number of the answer. It is only used while the "push
 * notifications" switch is on. Only https addresses work, and a redirect to
 * another address is not followed.
 *
 * Used by WebPushSender.
 */
final class CurlHttpClient
{
    private const int TIMEOUT_SECONDS = 10;

    /**************************
     * CURL HTTP CLIENT: POST *
     **************************/

    /**
     * Sends the request and returns the HTTP status of the answer.
     *
     * @param list<string> $headers lines such as "TTL: 86400" (PHPStan strict code check)
     */
    public function post(string $address, array $headers, string $body): int
    {
        $handle = curl_init($address);
        if ($handle === false) {
            throw new CurlRequestFailed('curl could not start.');
        }
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        if (curl_exec($handle) === false) {
            throw new CurlRequestFailed('The push service could not be reached: ' . curl_error($handle));
        }

        return (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    }
}
