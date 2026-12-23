<?php

/************************************************************
 * OUR OWN WEB PUSH: KEYS, ENCRYPTION AND THE SIGNED TICKET *
 ************************************************************/

declare(strict_types=1);

namespace PhpChess\Tests\Notify;

use PhpChess\Infra\Notify\PushEncryption;
use PhpChess\Infra\Notify\PushKeys;
use PhpChess\Infra\Notify\PushSender;
use PhpChess\Infra\Notify\VapidTicket;
use PhpChess\Infra\Notify\WebPushSender;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Our own Web Push: keys, encryption and the signed ticket.
 *
 * The encryption is compared with the complete example printed in the
 * standard (RFC 8291, appendix A): same keys and salt in, same bytes out.
 * Nothing is sent anywhere.
 */
final class WebPushTest extends TestCase
{
    private const string BROWSER_PUBLIC = 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4';
    private const string BROWSER_SECRET = 'BTBZMqHH6r4Tts7J_aSIgg';

    public function testTheExampleOfTheStandardGivesTheSameBytes(): void
    {
        $encrypted = PushEncryption::encrypt(
            'When I grow up, I want to be a watermelon',
            self::BROWSER_PUBLIC,
            self::BROWSER_SECRET,
            [
                'public' => PushKeys::fromText('BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8'),
                'private' => PushKeys::fromText('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw'),
            ],
            PushKeys::fromText('DGv6ra1nlYgDCS1FRnbzlw'),
            0,
        );

        self::assertSame(
            'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_'
            . 'yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN',
            PushKeys::toText($encrypted),
        );
    }

    public function testShortMessagesAllGetTheSameLengthAndNewKeys(): void
    {
        $first = PushEncryption::encrypt('a', self::BROWSER_PUBLIC, self::BROWSER_SECRET);
        $second = PushEncryption::encrypt(str_repeat('b', 500), self::BROWSER_PUBLIC, self::BROWSER_SECRET);

        self::assertSame(strlen($first), strlen($second));
        self::assertLessThanOrEqual(4096, strlen($first));
        // Salt (16 bytes) and our public key (from byte 21) are new for every message.
        self::assertNotSame(substr($first, 0, 16), substr($second, 0, 16));
        self::assertNotSame(substr($first, 21, 65), substr($second, 21, 65));
    }

    public function testTheLongestMessageStillFitsAndALongerOneIsRefused(): void
    {
        self::assertSame(4096, strlen(PushEncryption::encrypt(str_repeat('a', 3993), self::BROWSER_PUBLIC, self::BROWSER_SECRET)));

        $this->expectException(RuntimeException::class);
        PushEncryption::encrypt(str_repeat('a', 3994), self::BROWSER_PUBLIC, self::BROWSER_SECRET);
    }

    public function testABrokenBrowserKeyIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        PushEncryption::encrypt('hello', str_repeat('A', 40), self::BROWSER_SECRET);
    }

    public function testNewKeysHaveTheRightLengthAndTheServerCheckAgrees(): void
    {
        $keys = PushKeys::newPair();

        self::assertSame(65, strlen($keys['public']));
        self::assertSame("\x04", $keys['public'][0]);
        self::assertSame(32, strlen($keys['private']));
        self::assertTrue(PushKeys::canMakeKeys());
    }

    public function testTheTicketNamesThePushServiceAndItsSignatureIsRight(): void
    {
        $keys = PushKeys::newPair();
        // Many tickets: now and then OpenSSL gives a number that is shorter or longer than 32 bytes.
        for ($round = 0; $round < 300; $round++) {
            $authorization = VapidTicket::authorization(
                'https://fcm.googleapis.com/fcm/send/abc',
                'https://chess.example.org',
                PushKeys::toText($keys['public']),
                PushKeys::toText($keys['private']),
                1_800_000_000 + $round,
            );
            if (preg_match('/^vapid t=([\w-]+)\.([\w-]+)\.([\w-]+), k=([\w-]+)$/', $authorization, $parts) !== 1) {
                self::fail('Not a ticket: ' . $authorization);
            }
            $signature = PushKeys::fromText($parts[3]);
            self::assertSame(64, strlen($signature));
            self::assertSame(1, openssl_verify($parts[1] . '.' . $parts[2], self::packedSignature($signature), PushKeys::publicPem($keys['public']), OPENSSL_ALGO_SHA256));
            self::assertSame(['typ' => 'JWT', 'alg' => 'ES256'], json_decode(PushKeys::fromText($parts[1]), true));
            self::assertSame(
                ['aud' => 'https://fcm.googleapis.com', 'exp' => 1_800_043_200 + $round, 'sub' => 'https://chess.example.org'],
                json_decode(PushKeys::fromText($parts[2]), true),
            );
        }
    }

    public function testWhatTheAnswerOfThePushServiceMeans(): void
    {
        self::assertSame(PushSender::SENT, WebPushSender::resultOf(201));
        self::assertSame(PushSender::GONE, WebPushSender::resultOf(404));
        self::assertSame(PushSender::GONE, WebPushSender::resultOf(410));
        self::assertSame(PushSender::FAILED, WebPushSender::resultOf(429));
        self::assertSame(PushSender::FAILED, WebPushSender::resultOf(302));
        self::assertSame(PushSender::FAILED, WebPushSender::resultOf(500));
    }

    /** The two 32-byte numbers of a signature packed the way openssl_verify() wants them. */
    private static function packedSignature(string $signature): string
    {
        $packed = '';
        foreach (str_split($signature, 32) as $number) {
            $number = ltrim($number, "\0");
            // A first bit of 1 would mean a negative number, so such a number gets a zero in front.
            if (ord($number[0]) >= 128) {
                $number = "\0" . $number;
            }
            $packed .= "\x02" . chr(strlen($number)) . $number;
        }

        return "\x30" . chr(strlen($packed)) . $packed;
    }
}
