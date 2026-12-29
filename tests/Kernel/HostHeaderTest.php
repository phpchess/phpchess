<?php

/***********************************************************
 * TESTS THAT A FORGED HOST HEADER CHANGES NO EMAILED LINK *
 ***********************************************************/

declare(strict_types=1);

namespace PhpChess\Tests\Kernel;

use PhpChess\Domain\System\SiteAddress;
use PhpChess\Tests\Support\InstalledSite;
use PhpChess\Tests\Support\TestBrowser;
use PHPUnit\Framework\TestCase;

/**
 * Tests that a forged Host header changes no emailed link and not the
 * stored site address.
 *
 * Anyone can send a request with "Host: evil.example". Links in emails
 * (password reset, email verification) must still point at the site's
 * stored address, and the stored address must stay as it is. Only an
 * older install whose address was never confirmed takes it, once, from a
 * logged-in admin's visit; the admin can always correct it in the settings.
 */
final class HostHeaderTest extends TestCase
{
    private const string FORGED_HOST = 'evil.example';

    private InstalledSite $site;

    protected function setUp(): void
    {
        $this->site = new InstalledSite($this);
    }

    protected function tearDown(): void
    {
        if (isset($this->site)) {
            $this->site->remove();
        }
    }

    // --- Emailed links ---

    public function testAForgedHostCannotChangeThePasswordResetLink(): void
    {
        $this->site->createUser('victim');
        $attacker = $this->forgedBrowser();

        $attacker->submit('/forgot-password', '/forgot-password', ['email' => 'victim@example.test']);

        self::assertCount(1, $this->site->mailer->sent);
        $text = $this->site->mailer->sent[0]->text;
        self::assertStringContainsString(InstalledSite::SITE_ADDRESS . '/reset-password?token=', $text);
        self::assertStringNotContainsString(self::FORGED_HOST, $text);
        self::assertSame(InstalledSite::SITE_ADDRESS, $this->storedAddress());
    }

    public function testAForgedHostCannotChangeTheVerificationLink(): void
    {
        $attacker = $this->forgedBrowser();

        // The first email comes with the registration, the second with "send the link again".
        $attacker->submit('/register', '/register', [
            'username' => 'newcomer',
            'email' => 'newcomer@example.test',
            'password' => InstalledSite::PASSWORD,
            'password_again' => InstalledSite::PASSWORD,
        ]);
        $attacker->submit('/login', '/verify-email/send', ['name_or_email' => 'newcomer']);

        self::assertCount(2, $this->site->mailer->sent);
        foreach ($this->site->mailer->sent as $email) {
            self::assertStringContainsString(InstalledSite::SITE_ADDRESS . '/verify-email?token=', $email->text);
            self::assertStringNotContainsString(self::FORGED_HOST, $email->text);
        }
        self::assertSame(InstalledSite::SITE_ADDRESS, $this->storedAddress());
    }

    // --- The stored site address ---

    public function testVisitorsAndPlayersWithAForgedHostCannotChangeTheSiteAddress(): void
    {
        $this->site->createUser('player');
        $visitor = $this->forgedBrowser();
        $player = $this->site->loggedInBrowser('player');
        $player->host = self::FORGED_HOST;

        foreach (['/', '/login', '/register', '/forgot-password'] as $path) {
            $visitor->get($path);
        }
        $player->get('/');
        $player->get('/account/preferences');

        self::assertSame(InstalledSite::SITE_ADDRESS, $this->storedAddress());
    }

    public function testAConfirmedAddressIsNotChangedEvenByAnAdminsVisit(): void
    {
        $admin = $this->site->loggedInBrowser(InstalledSite::ADMIN_NAME);
        $admin->host = 'other-name.example';

        $admin->get('/');

        self::assertSame(InstalledSite::SITE_ADDRESS, $this->storedAddress());
    }

    public function testAnOlderInstallLearnsItsAddressOnlyFromALoggedInAdmin(): void
    {
        // An older install: an address a visitor once sent, never confirmed.
        $this->site->settings()->set(SiteAddress::SETTING, 'http://old-forged.example');
        $this->site->settings()->set(SiteAddress::CONFIRMED_SETTING, false);
        $this->site->createUser('player');

        $this->forgedBrowser()->get('/');
        $player = $this->site->loggedInBrowser('player');
        $player->host = self::FORGED_HOST;
        $player->get('/');
        self::assertSame('http://old-forged.example', $this->storedAddress(), 'visitors and players change nothing');

        $admin = $this->site->loggedInBrowser(InstalledSite::ADMIN_NAME);
        $admin->get('/');
        self::assertSame(InstalledSite::SITE_ADDRESS, $this->storedAddress(), 'the admin\'s visit sets it');
        self::assertTrue($this->site->settings()->getBool(SiteAddress::CONFIRMED_SETTING));

        $player->get('/');
        self::assertSame(InstalledSite::SITE_ADDRESS, $this->storedAddress(), 'and from then on it stays');
    }

    // --- The admin settings field ---

    public function testTheAdminCanCorrectTheSiteAddress(): void
    {
        $admin = $this->site->loggedInBrowser(InstalledSite::ADMIN_NAME, true);

        $saved = $admin->submit('/admin/settings', '/admin/settings', $this->settingsFields('https://Chess.Example.org/club/'));

        self::assertSame(303, $saved->status);
        self::assertSame('https://chess.example.org/club', $this->storedAddress());
        self::assertStringContainsString('value="https://chess.example.org/club"', $admin->get('/admin/settings')->body);
    }

    public function testTheAdminSettingsRefuseAnAddressThatIsNotPlain(): void
    {
        $admin = $this->site->loggedInBrowser(InstalledSite::ADMIN_NAME, true);

        $notPlain = ['', 'example.org', 'javascript:alert(1)', 'ftp://example.org', 'https://user@example.org',
            'https://example.org/?next=x', 'https://example.org/#top', 'https://exa mple.org', "https://example.org\r\nX: y"];
        foreach ($notPlain as $address) {
            $admin->submit('/admin/settings', '/admin/settings', ['site_name' => 'Renamed'] + $this->settingsFields($address));
            self::assertSame(InstalledSite::SITE_ADDRESS, $this->storedAddress(), $address);
            self::assertSame('phpChess', $this->site->settings()->getString('site.name', 'phpChess'), 'nothing else was saved either');
        }
    }

    // --- Helpers ---

    /** A visitor whose every request says "Host: evil.example". */
    private function forgedBrowser(): TestBrowser
    {
        $browser = $this->site->browser();
        $browser->host = self::FORGED_HOST;

        return $browser;
    }

    private function storedAddress(): string
    {
        return $this->site->settings()->getString(SiteAddress::SETTING);
    }

    /**
     * The fields of the admin settings form, with the given site address.
     *
     * @return array<string, string> (PHPStan strict code check)
     */
    private function settingsFields(string $siteAddress): array
    {
        return [
            'site_name' => 'phpChess',
            'site_language' => 'en',
            'skin' => 'default',
            'site_address' => $siteAddress,
        ];
    }
}
