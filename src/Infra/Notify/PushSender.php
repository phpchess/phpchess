<?php

/**********************************************
 * SENDS ONE PUSH MESSAGE TO ONE SUBSCRIPTION *
 **********************************************/

declare(strict_types=1);

namespace PhpChess\Infra\Notify;

/**
 * Sends one push message to one subscription.
 *
 * WebPushSender is the real one, through the web-push library; tests use
 * a sender that only records. The push job never builds a sender while
 * the "push notifications" switch is off, so then no connection is made.
 *
 * Used by PushNotifications, WebPushSender and Kernel.
 */
interface PushSender
{
    public const string SENT = 'sent';
    public const string GONE = 'gone';
    public const string FAILED = 'failed';

    /*********************
     * PUSH SENDER: SEND *
     *********************/

    /**
     * Sends one message to one device and says how it went.
     *
     * @param array{endpoint: string, public_key: string, auth_secret: string} $subscription (PHPStan strict code check)
     * @return string SENT, GONE (the subscription no longer exists) or FAILED (try later)
     */
    public function send(array $subscription, string $payloadJson): string;
}
