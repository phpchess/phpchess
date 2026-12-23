<?php

/*******************************************************************
 * THROWN BY CURLHTTPCLIENT WHEN THE PUSH SERVICE CAN'T BE REACHED *
 *******************************************************************/

declare(strict_types=1);

namespace PhpChess\Infra\Notify;

use RuntimeException;

/**
 * Thrown by CurlHttpClient when the push service can't be reached.
 * WebPushSender catches it and reports the push as failed.
 *
 * Used by CurlHttpClient.
 */
final class CurlRequestFailed extends RuntimeException
{
}
