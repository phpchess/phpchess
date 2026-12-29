<?php

/*********************************************************************
 * SENDS WEB PUSH MESSAGES THROUGH THE BROWSER MAKERS' PUSH SERVICES *
 *********************************************************************/

declare(strict_types=1);

namespace PhpChess\Infra\Notify;

use PhpChess\Domain\System\SiteAddress;
use PhpChess\Domain\Notify\PushServices;
use PhpChess\Infra\System\SettingsRepository;
use Throwable;

/**
 * Sends Web Push messages through the browser makers' push services.
 *
 * One push is one https request: the body is the message, encrypted for the
 * one browser it is meant for (PushEncryption), and a header holds a ticket
 * signed with the site's key pair, so the push service knows it comes from
 * this site (VapidTicket). No library is needed, only PHP's openssl and curl.
 *
 * The site's key pair is made once, the first time it is needed, and kept
 * in the settings ("push.vapid_public" and "push.vapid_private"). The
 * browser gets the public key when it subscribes. A new pair would cut off
 * every device that has subscribed, so it is never changed.
 *
 * Used by NotificationsController and Kernel.
 */
final class WebPushSender implements PushSender
{
    /** How long the push service keeps a message for a phone that is off: one day. */
    private const int KEEP_SECONDS = 86400;

    public function __construct(
        private readonly SettingsRepository $settings, // reads and writes the site settings (settings table)
        private readonly CurlHttpClient $httpClient = new CurlHttpClient(), // sends the request to the push service
    ) {
    }

    /*************************
     * WEB PUSH SENDER: SEND *
     *************************/

    /**
     * Sends one message to one device and says how it went; only the browser
     * makers' push services are contacted.
     */
    public function send(array $subscription, string $payloadJson): string
    {
        // Checked again here: only the browser makers' push services are ever contacted.
        if (!PushServices::isAllowed($subscription['endpoint'])) {
            return self::GONE;
        }
        try {
            self::ensureKeys($this->settings);
            $ticket = VapidTicket::authorization(
                $subscription['endpoint'],
                $this->contact(),
                $this->settings->getString('push.vapid_public'),
                $this->settings->getString('push.vapid_private'),
                time(),
            );
            $body = PushEncryption::encrypt($payloadJson, $subscription['public_key'], $subscription['auth_secret']);
            $status = $this->httpClient->post($subscription['endpoint'], [
                'Authorization: ' . $ticket,
                'Content-Type: application/octet-stream',
                'Content-Encoding: aes128gcm',
                'TTL: ' . self::KEEP_SECONDS,
            ], $body);
        } catch (Throwable) {
            return self::FAILED;
        }

        return self::resultOf($status);
    }

    /***************************************
     * WEB PUSH SENDER: RESULT OF A STATUS *
     ***************************************/

    /** What the push service's status number means: 2xx taken, 404 or 410 no such device any more. */
    public static function resultOf(int $status): string
    {
        return match (true) {
            $status >= 200 && $status < 300 => self::SENT,
            $status === 404, $status === 410 => self::GONE,
            default => self::FAILED,
        };
    }

    /*******************************
     * WEB PUSH SENDER: PUBLIC KEY *
     *******************************/

    /** The site's public key, for the browser's subscribe call; made on first use. */
    public static function publicKey(SettingsRepository $settings): string
    {
        self::ensureKeys($settings);

        return $settings->getString('push.vapid_public');
    }

    /****************************
     * WEB PUSH SENDER: HELPERS *
     ****************************/

    /** Who to contact about our pushes: the site's address, or its mail address. */
    private function contact(): string
    {
        $siteUrl = (new SiteAddress($this->settings))->url();
        if (str_starts_with($siteUrl, 'https://')) {
            return $siteUrl;
        }

        return 'mailto:' . $this->settings->getString('mail.from_address', 'admin@example.org');
    }

    /** Makes the site's key pair once and keeps it in the settings. */
    private static function ensureKeys(SettingsRepository $settings): void
    {
        if ($settings->getString('push.vapid_public') !== '') {
            return;
        }
        $keys = PushKeys::newPair();
        $settings->set('push.vapid_public', PushKeys::toText($keys['public']));
        $settings->set('push.vapid_private', PushKeys::toText($keys['private']));
    }
}
