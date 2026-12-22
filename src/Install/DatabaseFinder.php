<?php

/**********************************************
 * FINDS OR CREATES THE DATABASE FOR PHPCHESS *
 **********************************************/

declare(strict_types=1);

namespace PhpChess\Install;

use PhpChess\Domain\Language\Translator;
use PDOException;
use PhpChess\Infra\DatabaseServer;

/**
 * Finds or creates the database for phpChess, so the installer needs no database skills.
 *
 * The visitor gives what every host shows on its database page: the server,
 * a user name and a password. The database name is optional. Then, in order:
 *
 * 1. **Connect.** When "localhost" fails, "127.0.0.1" is tried too, and the
 *    other way round (hosts differ in which one works).
 * 2. **A name was given**: use it; when it doesn't exist yet, create it.
 * 3. **No name given**:
 *    a. a database called "phpchess" (or "something_phpchess") exists: use it;
 *    b. try to create "phpchess", then "<account>_phpchess" for hosts that put
 *       the account name in front (cPanel style: "jane_phpchess");
 *    c. the account sees exactly one database: use it (phpChess's own table
 *       prefix keeps it apart from anything else in there);
 *    d. it sees several: the visitor picks one from a list;
 *    e. it sees none: plain-language help on creating one in the control panel.
 *
 * The database server may be on another machine than PHP; the host field
 * then holds that machine's name, as the hosting panel shows it.
 *
 * Used by InstallerController.
 */
final class DatabaseFinder
{
    public const string FOUND = 'found';
    public const string CHOOSE = 'choose';
    public const string CANNOT_CONNECT = 'cannot_connect';
    public const string NO_DATABASE = 'no_database';

    /** The name phpChess uses when it creates its own database. */
    public const string DEFAULT_NAME = 'phpchess';

    /*************************
     * DATABASE FINDER: FIND *
     *************************/

    /**
     * Works out the database to use.
     *
     * @return array{status: string, host: string, name: string, choices: list<string>, message: string} (PHPStan strict code check)
     */
    public static function find(string $host, int $port, string $user, string $password, string $wantedName, ?Translator $texts = null): array
    {
        // The messages come from lang/en.php (install.finder.*).
        $texts ??= InstallerController::englishTexts();

        // --- 1. Connect, trying the other spelling of "this machine" too ---
        $server = null;
        $usedHost = $host;
        $errors = [];
        foreach (self::hostsToTry($host) as $candidateHost) {
            try {
                $server = DatabaseServer::connect($candidateHost, $port, $user, $password);
                $usedHost = $candidateHost;
                break;
            } catch (PDOException $error) {
                $errors[] = $error->getMessage();
            }
        }
        if ($server === null) {
            return self::result(self::CANNOT_CONNECT, $host, '', [], self::explainConnectionErrors($errors, $texts));
        }

        $visible = $server->visibleDatabases();

        // --- 2. A name was given ---
        if ($wantedName !== '') {
            if (!DatabaseServer::isSafeDatabaseName($wantedName)) {
                return self::result(self::NO_DATABASE, $usedHost, '', $visible, $texts->text('install.finder.bad_name'));
            }
            if (in_array($wantedName, $visible, true) || $server->tryCreateDatabase($wantedName)) {
                return self::result(self::FOUND, $usedHost, $wantedName, [], '');
            }

            return self::result(self::NO_DATABASE, $usedHost, '', $visible, $texts->text('install.finder.cannot_create', ['name' => $wantedName]));
        }

        // --- 3a. An existing phpChess database ---
        foreach ($visible as $name) {
            if ($name === self::DEFAULT_NAME || str_ends_with($name, '_' . self::DEFAULT_NAME)) {
                return self::result(self::FOUND, $usedHost, $name, [], '');
            }
        }

        // --- 3b. Create one ---
        foreach (self::namesToCreate($user) as $name) {
            if ($server->tryCreateDatabase($name)) {
                return self::result(self::FOUND, $usedHost, $name, [], '');
            }
        }

        // --- 3c to 3e. Use what the account already has ---
        if (count($visible) === 1) {
            return self::result(self::FOUND, $usedHost, $visible[0], [], '');
        }
        if (count($visible) > 1) {
            return self::result(self::CHOOSE, $usedHost, '', $visible, $texts->text('install.finder.choose'));
        }

        return self::result(
            self::NO_DATABASE,
            $usedHost,
            '',
            [],
            $texts->text('install.finder.none'),
        );
    }

    /****************************
     * DATABASE FINDER: HELPERS *
     ****************************/

    /**
     * @return list<string> (PHPStan strict code check)
     */
    private static function hostsToTry(string $host): array
    {
        $host = trim($host) === '' ? 'localhost' : trim($host);

        return match ($host) {
            'localhost' => ['localhost', '127.0.0.1'],
            '127.0.0.1' => ['127.0.0.1', 'localhost'],
            default => [$host],
        };
    }

    /**
     * "phpchess", and "<account>_phpchess" when the user name looks like "account_something".
     *
     * @return list<string> (PHPStan strict code check)
     */
    private static function namesToCreate(string $user): array
    {
        $names = [self::DEFAULT_NAME];
        $underscore = strpos($user, '_');
        if ($underscore !== false && $underscore > 0) {
            $names[] = substr($user, 0, $underscore) . '_' . self::DEFAULT_NAME;
        }

        return array_values(array_filter($names, DatabaseServer::isSafeDatabaseName(...)));
    }

    /**
     * Turns the servers' errors into advice a non-expert can follow.
     *
     * When two host names were tried, the most telling error wins: a server
     * that answered "access denied" was reached, so the password is the
     * problem, even if the other name could not be reached at all.
     *
     * @param list<string> $errors one message per host tried (PHPStan strict code check)
     */
    private static function explainConnectionErrors(array $errors, Translator $texts): string
    {
        foreach ($errors as $error) {
            if (str_contains($error, 'Access denied')) {
                return self::explainConnectionError($error, $texts);
            }
        }

        return self::explainConnectionError($errors[0] ?? '', $texts);
    }

    /** Turns one server error into advice a non-expert can follow. */
    private static function explainConnectionError(string $error, Translator $texts): string
    {
        if (str_contains($error, 'Access denied')) {
            return $texts->text('install.finder.access_denied');
        }
        if (str_contains($error, 'getaddrinfo') || str_contains($error, 'Unknown') || str_contains($error, 'refused')
            || str_contains($error, 'timed out') || str_contains($error, "Can't connect")) {
            return $texts->text('install.finder.unreachable');
        }

        return $texts->text('install.finder.other_error', ['error' => $error]);
    }

    /**
     * @param list<string> $choices (PHPStan strict code check)
     * @return array{status: string, host: string, name: string, choices: list<string>, message: string} (PHPStan strict code check)
     */
    private static function result(string $status, string $host, string $name, array $choices, string $message): array
    {
        return ['status' => $status, 'host' => $host, 'name' => $name, 'choices' => $choices, 'message' => $message];
    }
}
