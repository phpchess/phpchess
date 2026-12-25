<?php

/******************
 * PLAY-TEST SEED *
 ******************/

declare(strict_types=1);

use PhpChess\Domain\Identity\PasswordRules;
use PhpChess\Domain\Identity\User;
use PhpChess\Infra\Database;
use PhpChess\Infra\Identity\OwnDataRepository;
use PhpChess\Infra\Identity\UserRepository;
use PhpChess\Kernel\Config;

/**
 * Run by hand before the browser tests (tests/browser/run.py), against an
 * installed phpChess site on this machine:
 *
 *   php tests/browser/seed.php --site=C:/path/to/installed/phpchess          creates or resets the accounts
 *   php tests/browser/seed.php --site=C:/path/to/installed/phpchess --remove deletes every pt_ account
 *
 * It reads the accounts from seed.json and uses the site's own code and
 * config (its vendor/autoload.php and config/config.php), so the accounts
 * match that site's version. Running it twice changes nothing new: an
 * existing account gets its role, state and password back.
 *
 * --remove deletes and anonymises every account whose name starts with
 * pt_, including accounts the tests registered themselves; games they
 * played stay, under an anonymous name, as for any deleted account.
 */

/**************************************************
 * PLAY-TEST SEED: SETTINGS FROM THE COMMAND LINE *
 **************************************************/

$sitePath = '';
$removeAccounts = false;
foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--site=')) {
        $sitePath = rtrim(substr($argument, strlen('--site=')), '/\\');
    } elseif ($argument === '--remove') {
        $removeAccounts = true;
    }
}
if ($sitePath === '' || !is_file($sitePath . '/config/config.php')) {
    fwrite(STDERR, "Give the installed site's folder: --site=C:/path/to/phpchess (it must contain config/config.php)\n");
    exit(1);
}

require $sitePath . '/vendor/autoload.php';

$config = Config::load($sitePath);
if ($config === null) {
    fwrite(STDERR, "The site's config/config.php could not be read.\n");
    exit(1);
}
$database = Database::connect($config);
$users = new UserRepository($database);
$seed = readSeedFile(__DIR__ . '/seed.json');

if ($removeAccounts) {
    removeTestAccounts($users, new OwnDataRepository($database), $seed['name_prefix']);
} else {
    foreach ($seed['accounts'] as $account) {
        createOrResetAccount($users, $account);
    }
}
exit(0);

/**************************************
 * PLAY-TEST SEED: READ THE SEED FILE *
 **************************************/

/**
 * Reads seed.json and returns the prefix and the accounts. Stops the script
 * with a message when the file is broken.
 *
 * @return array{name_prefix: string, accounts: list<array{username: string, role: string, email: ?string, password: string}>} (PHPStan strict code check)
 */
function readSeedFile(string $path): array
{
    $data = json_decode((string) file_get_contents($path), true);
    if (!is_array($data) || !is_string($data['name_prefix'] ?? null) || !is_array($data['accounts'] ?? null)) {
        fwrite(STDERR, "seed.json is broken.\n");
        exit(1);
    }

    $accounts = [];
    foreach ($data['accounts'] as $entry) {
        if (!is_array($entry) || !is_string($entry['username'] ?? null) || !is_string($entry['role'] ?? null) || !is_string($entry['password'] ?? null)) {
            fwrite(STDERR, "seed.json: an account needs username, role and password.\n");
            exit(1);
        }
        $email = $entry['email'] ?? null;
        $accounts[] = [
            'username' => $entry['username'],
            'role' => $entry['role'],
            'email' => is_string($email) ? $email : null,
            'password' => $entry['password'],
        ];
    }

    return ['name_prefix' => $data['name_prefix'], 'accounts' => $accounts];
}

/***********************************************
 * PLAY-TEST SEED: CREATE OR RESET ONE ACCOUNT *
 ***********************************************/

/**
 * Creates the account, or resets an existing one to the seed: role, active
 * state, password, verified and approved.
 *
 * @param array{username: string, role: string, email: ?string, password: string} $account (PHPStan strict code check)
 */
function createOrResetAccount(UserRepository $users, array $account): void
{
    $passwordHash = PasswordRules::hash($account['password']);
    $existing = $users->findByUsername($account['username']);

    if ($existing === null) {
        if ($account['role'] === User::ROLE_ADMIN) {
            $users->createAdmin($account['username'], (string) $account['email'], $passwordHash);
            echo "created {$account['username']} (admin)\n";
            return;
        }
        $userId = $users->create($account['username'], $account['email'], $passwordHash, $account['role'], User::STATE_ACTIVE);
        echo "created {$account['username']} ({$account['role']})\n";
    } else {
        $userId = $existing->id;
        $users->setRole($userId, $account['role']);
        $users->setState($userId, User::STATE_ACTIVE);
        $users->setPasswordHash($userId, $passwordHash);
        echo "reset {$account['username']} ({$account['role']})\n";
    }

    if ($account['email'] !== null) {
        $users->markEmailVerified($userId);
    }
    $users->markApproved($userId);
}

/********************************************
 * PLAY-TEST SEED: REMOVE THE TEST ACCOUNTS *
 ********************************************/

/** Deletes and anonymises every account whose name starts with the prefix. */
function removeTestAccounts(UserRepository $users, OwnDataRepository $ownData, string $namePrefix): void
{
    $removed = 0;
    foreach ($users->listForAdmin($namePrefix, '', 1000) as $user) {
        if (!str_starts_with($user->username, $namePrefix)) {
            continue;
        }
        $ownData->deleteAndAnonymise($user->id);
        echo "removed {$user->username}\n";
        $removed++;
    }
    echo "{$removed} accounts removed\n";
}
