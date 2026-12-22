<?php

/*******************************************************************
 * THROWN BY CURLHTTPCLIENT WHEN THE PUSH SERVICE CAN'T BE REACHED *
 *******************************************************************/

declare(strict_types=1);

namespace PhpChess\Infra\Notify;

use Psr\Http\Client\ClientExceptionInterface;
use RuntimeException;

/**
 * Thrown by CurlHttpClient when the push service can't be reached.
 * web-push catches it and reports the push as failed; it is tried again later.
 *
 * Used by CurlHttpClient.
 */
final class CurlRequestFailed extends RuntimeException implements ClientExceptionInterface
{
}
