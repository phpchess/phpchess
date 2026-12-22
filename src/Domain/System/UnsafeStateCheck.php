<?php

/****************************************************************
 * THE UNSAFE-STATE CHECK BEHIND THE BANNER ON EVERY ADMIN PAGE *
 ****************************************************************/

declare(strict_types=1);

namespace PhpChess\Domain\System;

use PhpChess\Infra\Migration\MigrationRunner;
use PhpChess\Infra\System\JobRepository;
use PhpChess\Infra\System\SettingsRepository;
use PhpChess\Kernel\Config;

/**
 * The unsafe-state check behind the banner on every admin page.
 *
 * Lists what is wrong with the install. Each warning is a key in lang/en.php
 * (admin.warning.*); the admin pages show it in words. This is the
 * check; its warnings are shown as a banner on the admin pages.
 * It lives outside src/Install/ because the installer deletes itself.
 *
 * Settings read:
 * - install.protection_result  the last self-test result ("protected", "unknown")
 * - mail.configured            set by the mail settings page (later chunk)
 *
 * Used by DashboardController and Services.
 */
final class UnsafeStateCheck
{
    private const int JOBS_SILENT_SECONDS = 86400;

    /**
     * The warning (its language key) when database updates wait. The admin banner shows it with
     * the button "Run updates now" (no expert needed).
     */
    public const string UPDATES_WAITING = 'admin.warning.updates_waiting';

    public function __construct(
        private readonly string $appRoot,
        private readonly SettingsRepository $settings, // reads and writes the site settings (settings table)
        private readonly JobRepository $jobRecords, // the background jobs and their last runs (jobs table)
        private readonly MigrationRunner $migrations, // runs the database updates
    ) {
    }

    /********************************
     * UNSAFE STATE CHECK: WARNINGS *
     ********************************/

    /**
     * Returns one warning (a language key) per problem found; empty when all is well.
     *
     * @return list<string> (PHPStan strict code check)
     */
    public function warnings(bool $isHttps, int $now): array
    {
        $warnings = [];

        if ($this->settings->getString('install.protection_result') !== 'protected') {
            $warnings[] = 'admin.warning.folders_reachable';
        }
        if (is_dir($this->appRoot . '/src/Install') || is_dir($this->appRoot . '/templates/install')) {
            $warnings[] = 'admin.warning.installer_present';
        }
        if (is_writable(Config::filePath($this->appRoot))) {
            $warnings[] = 'admin.warning.config_writable';
        }
        $displayErrors = strtolower((string) ini_get('display_errors'));
        if (in_array($displayErrors, ['1', 'on', 'stdout', 'stderr'], true)) {
            $warnings[] = 'admin.warning.display_errors';
        }
        if (!$isHttps) {
            $warnings[] = 'admin.warning.no_https';
        }
        // Only a server that sends email needs it set up (a school may switch email off).
        $needsMail = $this->settings->getBool('switch.' . FeatureSwitches::EMAIL_REQUIREMENT, true);
        if ($needsMail && !$this->settings->getBool('mail.configured', false)) {
            $warnings[] = 'admin.warning.no_email';
        }

        $lastJobRun = $this->jobRecords->lastFinishedAtOfAnyJob();
        if ($lastJobRun === null || $now - $lastJobRun > self::JOBS_SILENT_SECONDS) {
            $warnings[] = 'admin.warning.jobs_silent';
        }

        if ($this->migrations->pendingStepCount() > 0) {
            $warnings[] = self::UPDATES_WAITING;
        }

        return $warnings;
    }
}
