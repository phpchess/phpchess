<?php

/**********************************
 * THE SITE'S ONE TRUSTED ADDRESS *
 **********************************/

declare(strict_types=1);

namespace PhpChess\Domain\System;

use PhpChess\Infra\System\SettingsRepository;

/**
 * The site's one trusted address, such as "https://example.org/chess".
 *
 * Every link that leaves the page uses it: emails (verification, password
 * reset, move emails), pushes, invitation links, PGN "Site" tags and
 * calendar files. It is never taken from the Host header of a visitor's
 * request, because anyone can send any Host header: a forged
 * one would put a foreign address into a password reset email.
 *
 * Where the address comes from:
 *   - the installer stores it while the admin installs (save);
 *   - the admin can see and correct it on the settings page (save);
 *   - an older install whose address was never confirmed takes it once from
 *     the next page a logged-in admin opens (fillFromAdminVisit).
 *
 * Stored as the setting "site.base_url"; "site.base_url_confirmed" says
 * that it came from the installer or the admin.
 *
 * Used in many places, among them Kernel, AccountController and
 * SettingsController.
 */
final class SiteAddress
{
    public const string SETTING = 'site.base_url';
    public const string CONFIRMED_SETTING = 'site.base_url_confirmed';

    public function __construct(
        private readonly SettingsRepository $settings, // the settings table
    ) {
    }

    /*********************
     * SITE ADDRESS: URL *
     *********************/

    /**
     * The stored address without a slash at the end, such as
     * "https://example.org/chess"; "" while none is known.
     */
    public function url(): string
    {
        return self::cleaned($this->settings->getString(self::SETTING)) ?? '';
    }

    /**********************
     * SITE ADDRESS: HOST *
     **********************/

    /** Only the server name of the stored address, such as "example.org"; "" while none is known. */
    public function host(): string
    {
        $host = parse_url($this->url(), PHP_URL_HOST);

        return is_string($host) ? $host : '';
    }

    /******************************
     * SITE ADDRESS: IS CONFIRMED *
     ******************************/

    /** True when the installer or the admin set the address. */
    public function isConfirmed(): bool
    {
        return $this->settings->getBool(self::CONFIRMED_SETTING, false);
    }

    /**********************
     * SITE ADDRESS: SAVE *
     **********************/

    /**
     * Stores an address from the installer or the admin and marks it as
     * confirmed. False (and nothing stored) when the address is not a plain
     * "http://" or "https://" address.
     */
    public function save(string $address): bool
    {
        $cleaned = self::cleaned($address);
        if ($cleaned === null) {
            return false;
        }
        $this->settings->set(self::SETTING, $cleaned);
        $this->settings->set(self::CONFIRMED_SETTING, true);

        return true;
    }

    /***************************************
     * SITE ADDRESS: FILL FROM ADMIN VISIT *
     ***************************************/

    /**
     * For older installs: while the address is not confirmed, the address a
     * logged-in admin used to open a page becomes the site's address. Only
     * the Kernel calls this, and only for admins; visitors never change it.
     */
    public function fillFromAdminVisit(string $requestAddress): void
    {
        if ($this->isConfirmed()) {
            return;
        }
        $this->save(self::withoutPublicFolder($requestAddress));
    }

    /***************************************
     * SITE ADDRESS: WITHOUT PUBLIC FOLDER *
     ***************************************/

    /**
     * The address of the install folder: without a "/public" at the end,
     * which appears when public/ is opened directly.
     */
    public static function withoutPublicFolder(string $address): string
    {
        return str_ends_with($address, '/public') ? substr($address, 0, -strlen('/public')) : $address;
    }

    /*************************
     * SITE ADDRESS: CLEANED *
     *************************/

    /**
     * The address in its plain form ("http" or "https", a server name, an
     * optional port and folder, no slash at the end), or null when it is
     * something else: a login inside, a "?" or "#" part, odd characters.
     */
    public static function cleaned(string $address): ?string
    {
        $address = rtrim(trim($address), '/');
        $pattern = '#^(https?)://([a-z0-9]([a-z0-9.-]*[a-z0-9])?|\[[0-9a-f:.]+\])(:[0-9]{1,5})?(/[a-z0-9._~%!$&\'()*+,;=:@/-]*)?$#iD';
        if (preg_match($pattern, $address, $parts) !== 1) {
            return null;
        }

        return strtolower($parts[1]) . '://' . strtolower($parts[2]) . ($parts[4] ?? '') . ($parts[5] ?? '');
    }
}
