<?php

/*********************
 * PRE-FLIGHT CHECKS *
 *********************/

declare(strict_types=1);

namespace PhpChess\Install;

use PhpChess\Domain\Language\Translator;
use PhpChess\Domain\System\ServerSupport;
use PhpChess\Infra\Database;

/**
 * Pre-flight checks: can this server run phpChess? (installer step 1)
 *
 * Checks PHP's version and extensions, the writable folders and HTTPS before
 * anything is written. The database version and sql_mode are checked once the
 * database details are known (checkDatabase, installer step 3). Whether the
 * private folders are protected is the job of ProtectionSelfTest (step 2).
 * Every line's texts come from lang/en.php (install.check.*).
 *
 * Used by InstallerController.
 */
final class PreflightCheck
{
    public const string MINIMUM_PHP = '8.3.0';
    public const string MINIMUM_MARIADB = '10.11.0';
    public const string MINIMUM_MYSQL = '8.0.0';

    /** PHP extensions phpChess cannot run without. */
    private const array REQUIRED_EXTENSIONS = ['pdo_mysql', 'mbstring', 'json', 'ctype'];

    private readonly Translator $texts;

    public function __construct(private readonly string $appRoot, ?Translator $texts = null)
    {
        $this->texts = $texts ?? InstallerController::englishTexts();
    }

    /*********************************
     * PREFLIGHT CHECK: CHECK SERVER *
     *********************************/

    /**
     * Every check of the server, as a list of results.
     *
     * @return list<CheckResult> (PHPStan strict code check)
     */
    public function checkServer(bool $isHttps): array
    {
        $results = [];

        $t = $this->texts;
        $results[] = new CheckResult(
            $t->text('install.check.php_version'),
            version_compare(PHP_VERSION, self::MINIMUM_PHP, '>='),
            true,
            $t->text('install.check.php_version_detail', ['version' => PHP_VERSION, 'minimum' => self::MINIMUM_PHP]),
            $t->text('install.check.php_version_fix'),
        );

        foreach (self::REQUIRED_EXTENSIONS as $extension) {
            $results[] = new CheckResult(
                $t->text('install.check.extension', ['extension' => $extension]),
                extension_loaded($extension),
                true,
                $t->text(extension_loaded($extension) ? 'install.check.available' : 'install.check.missing'),
                $t->text('install.check.extension_fix', ['extension' => $extension]),
            );
        }

        foreach (['storage', 'config'] as $folder) {
            $path = $this->appRoot . '/' . $folder;
            $isWritable = is_dir($path) && is_writable($path);
            $results[] = new CheckResult(
                $t->text('install.check.folder', ['folder' => $folder]),
                $isWritable,
                $folder === 'storage',
                $t->text($isWritable ? 'install.check.writable' : 'install.check.not_writable'),
                $t->text($folder === 'storage' ? 'install.check.storage_fix' : 'install.check.config_fix'),
            );
        }

        // Optional extras (ServerSupport): without them the feature simply stays off.
        $hasImages = ServerSupport::has(ServerSupport::IMAGES);
        $results[] = new CheckResult(
            $t->text('install.check.images'),
            $hasImages,
            false,
            $t->text($hasImages ? 'install.check.available' : 'install.check.images_missing'),
            $t->text('install.check.images_fix'),
        );
        $hasPush = ServerSupport::has(ServerSupport::PUSH);
        $results[] = new CheckResult(
            $t->text('install.check.push'),
            $hasPush,
            false,
            $t->text($hasPush ? 'install.check.available' : 'install.check.push_missing'),
            $t->text('install.check.push_fix'),
        );

        $results[] = new CheckResult(
            $t->text('install.check.https'),
            $isHttps,
            false,
            $t->text($isHttps ? 'install.check.https_on' : 'install.check.https_off'),
            $t->text('install.check.https_fix'),
        );

        return $results;
    }

    /***********************************
     * PREFLIGHT CHECK: CHECK DATABASE *
     ***********************************/

    /**
     * Checks the database server's version and that strict SQL mode works.
     *
     * @return list<CheckResult> (PHPStan strict code check)
     */
    public function checkDatabase(Database $database): array
    {
        $versionText = $database->serverVersion();
        $results = [self::checkDatabaseVersion($versionText, $this->texts)];

        $sqlMode = $database->sessionSqlMode();
        $isStrict = str_contains($sqlMode, 'STRICT_ALL_TABLES');
        $results[] = new CheckResult(
            $this->texts->text('install.check.strict'),
            $isStrict,
            true,
            $this->texts->text($isStrict ? 'install.check.strict_on' : 'install.check.strict_off'),
            $this->texts->text('install.check.strict_fix'),
        );

        return $results;
    }

    /*******************************************
     * PREFLIGHT CHECK: CHECK DATABASE VERSION *
     *******************************************/

    /** Compares a server version text such as "10.11.8-MariaDB" with the minimum. */
    public static function checkDatabaseVersion(string $versionText, ?Translator $texts = null): CheckResult
    {
        $texts ??= InstallerController::englishTexts();
        // MariaDB sometimes reports "5.5.5-10.11.8-MariaDB" for old clients.
        $cleanVersion = (string) preg_replace('/^5\.5\.5-/', '', $versionText);
        $isMariaDb = stripos($cleanVersion, 'mariadb') !== false;
        preg_match('/^\d+\.\d+\.\d+/', $cleanVersion, $numbers);
        $number = $numbers[0] ?? '0.0.0';

        $minimum = $isMariaDb ? self::MINIMUM_MARIADB : self::MINIMUM_MYSQL;
        $serverName = $isMariaDb ? 'MariaDB' : 'MySQL';

        return new CheckResult(
            $texts->text('install.check.database_version'),
            version_compare($number, $minimum, '>='),
            true,
            $texts->text('install.check.database_version_detail', ['server' => $serverName, 'version' => $number, 'minimum' => $minimum]),
            $texts->text('install.check.database_version_fix'),
        );
    }
}
