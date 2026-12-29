<?php

/*******************************************************
 * TESTS WHICH SITE ADDRESSES ARE ACCEPTED AND CLEANED *
 *******************************************************/

declare(strict_types=1);

namespace PhpChess\Tests\Kernel;

use PhpChess\Domain\System\SiteAddress;
use PHPUnit\Framework\TestCase;

/**
 * Tests which site addresses are accepted and how they are cleaned
 * (no database needed): a plain "http://" or "https://" address with a
 * server name, an optional port and folder; nothing else.
 */
final class SiteAddressTest extends TestCase
{
    public function testPlainAddressesAreKeptInTheirPlainForm(): void
    {
        $cases = [
            'https://example.org' => 'https://example.org',
            'https://example.org/' => 'https://example.org',
            ' HTTPS://Example.ORG/Chess/ ' => 'https://example.org/Chess',
            'http://127.0.0.1/pc6sub/phpchess' => 'http://127.0.0.1/pc6sub/phpchess',
            'http://localhost:8080/chess' => 'http://localhost:8080/chess',
            'https://[2001:db8::1]/chess' => 'https://[2001:db8::1]/chess',
            'https://school-server.local/my_chess-club' => 'https://school-server.local/my_chess-club',
        ];
        foreach ($cases as $address => $cleaned) {
            self::assertSame($cleaned, SiteAddress::cleaned($address), $address);
        }
    }

    public function testAnythingElseIsRefused(): void
    {
        $refused = [
            '', 'example.org', '//example.org', 'javascript:alert(1)', 'ftp://example.org',
            'https://user:pass@example.org', 'https://example.org/?next=x', 'https://example.org/#top',
            'https://exa mple.org', "https://example.org\r\nX-Header: y", 'https://-example.org',
            'https://example.org:port', 'https://example.org/<script>',
        ];
        foreach ($refused as $address) {
            self::assertNull(SiteAddress::cleaned($address), $address);
        }
    }

    public function testTheInstallFolderIsTheAddressWithoutPublic(): void
    {
        self::assertSame('https://example.org/chess', SiteAddress::withoutPublicFolder('https://example.org/chess/public'));
        self::assertSame('https://example.org/chess', SiteAddress::withoutPublicFolder('https://example.org/chess'));
    }
}
