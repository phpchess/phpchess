<?php

/*******************************
 * STRESS TEST: MEMBERS, GAMES *
 ******************************/

declare(strict_types=1);

use PhpChess\Domain\Chess\Position;
use PhpChess\Domain\Identity\LoginService;
use PhpChess\Domain\Identity\PasswordRules;
use PhpChess\Domain\Identity\User;
use PhpChess\Domain\Lichess\PgnReader;
use PhpChess\Domain\Play\Game;
use PhpChess\Infra\Database;
use PhpChess\Infra\Identity\OwnDataRepository;
use PhpChess\Infra\Identity\TokenRepository;
use PhpChess\Infra\Identity\UserRepository;
use PhpChess\Infra\System\SettingsRepository;
use PhpChess\Kernel\Config;
use PhpChess\Kernel\PlayParts;

/**
 * The stress test (tests/stress/stress.py) calls this script before and
 * after each phase. It works on an installed phpChess site on this machine,
 * with that site's own code and config, like tests/browser/seed.php:
 *
 *   php tests/stress/stress_seed.php --site=C:/path/to/phpchess --start --members=25
 *       creates or resets the members st_001 ... st_025, ends their games
 *       left over from an earlier run, starts one timed game for each pair,
 *       and prints the games and the members' login tokens as JSON.
 *   php tests/stress/stress_seed.php --site=C:/path/to/phpchess --finish --max-live-games=30
 *       ends every running game of the st_ members and puts the site's
 *       live-game limit back to the number given.
 *   php tests/stress/stress_seed.php --site=C:/path/to/phpchess --remove
 *       deletes every st_ account (their games stay, anonymised).
 *
 * Why login tokens: the site allows 20 login tries per address in 15
 * minutes, and every simulated member comes from this one machine. So each
 * member gets a remember-me token instead, the same token the "keep me
 * logged in" box gives; the member's first request logs it in through that
 * token. The tokens are only printed, never written to a file, and the
 * members have random passwords nobody knows.
 *
 * --start also checks the reference game (reference_game.json) with the
 * site's own chess code, so a typing error in it shows up here and not as
 * refused moves in the middle of a run.
 */

/***********************************************
 * STRESS SEED: SETTINGS FROM THE COMMAND LINE *
 **********************************************/

const STRESS_NAME_PREFIX = 'st_';
const STRESS_TIME_CONTROL = '15+10';

$sitePath = '';
$command = '';
$memberCount = 0;
$liveGameLimit = 0;
foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--site=')) {
        $sitePath = rtrim(substr($argument, strlen('--site=')), '/\\');
    } elseif (in_array($argument, ['--start', '--finish', '--remove'], true)) {
        $command = substr($argument, 2);
    } elseif (str_starts_with($argument, '--members=')) {
        $memberCount = (int) substr($argument, strlen('--members='));
    } elseif (str_starts_with($argument, '--max-live-games=')) {
        $liveGameLimit = (int) substr($argument, strlen('--max-live-games='));
    }
}
if ($sitePath === '' || !is_file($sitePath . '/config/config.php') || $command === '') {
    fwrite(STDERR, "Use: --site=C:/path/to/phpchess and one of --start --members=N, --finish --max-live-games=N, --remove\n");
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
$settings = new SettingsRepository($database);
$play = new PlayParts($database, $settings);

if ($command === 'start') {
    if ($memberCount < 2 || $memberCount > 999) {
        fwrite(STDERR, "--members must be between 2 and 999.\n");
        exit(1);
    }
    checkReferenceGame(__DIR__ . '/reference_game.json');
    endRunningGames($users, $play);
    echo json_encode(startPhase($users, new TokenRepository($database), $settings, $play, $memberCount), JSON_PRETTY_PRINT), "\n";
} elseif ($command === 'finish') {
    endRunningGames($users, $play);
    forgetLoginTokens($users, new TokenRepository($database));
    if ($liveGameLimit > 0) {
        $settings->set('play.max_live_games', $liveGameLimit);
    }
} else {
    removeStressAccounts($users, new OwnDataRepository($database));
}
exit(0);

/*****************************************
 * STRESS SEED: CHECK THE REFERENCE GAME *
 ****************************************/

/** Plays the reference game through the site's chess code; stops the script at the first move that does not fit. */
function checkReferenceGame(string $path): void
{
    $data = json_decode((string) file_get_contents($path), true);
    $moves = is_array($data) && is_array($data['moves'] ?? null) ? $data['moves'] : [];
    $position = Position::start();
    foreach ($moves as $index => $san) {
        $move = is_string($san) ? PgnReader::findMove($position, $san) : null;
        if ($move === null) {
            fwrite(STDERR, 'reference_game.json: move ' . ($index + 1) . ' (' . print_r($san, true) . ") is not legal there.\n");
            exit(1);
        }
        $position = $position->play($move);
    }
    if ($moves === []) {
        fwrite(STDERR, "reference_game.json has no moves.\n");
        exit(1);
    }
}

/****************************************
 * STRESS SEED: START THE PHASE'S GAMES *
 ***************************************/

/**
 * Creates or resets the members, raises the live-game limit enough for the
 * phase, starts one timed game per pair and gives each member a login token.
 * With an odd number the last member has no game and watches the first one.
 *
 * @return array<string, mixed> (PHPStan strict code check)
 */
function startPhase(UserRepository $users, TokenRepository $tokens, SettingsRepository $settings, PlayParts $play, int $memberCount): array
{
    $members = [];
    for ($number = 1; $number <= $memberCount; $number++) {
        $username = STRESS_NAME_PREFIX . str_pad((string) $number, 3, '0', STR_PAD_LEFT);
        $userId = createOrResetMember($users, $username);
        $token = $tokens->createToken($userId, TokenRepository::TYPE_REMEMBER_ME, LoginService::REMEMBER_ME_SECONDS, false);
        $members[] = ['name' => $username, 'id' => $userId, 'token' => $token];
    }

    // The site's limit on live games counts every running timed game.
    $oldLimit = $settings->getInt('play.max_live_games', 30);
    $gameCount = intdiv($memberCount, 2);
    $settings->set('play.max_live_games', $oldLimit + $gameCount);

    $games = [];
    for ($pair = 0; $pair < $gameCount; $pair++) {
        $white = $members[2 * $pair];
        $black = $members[2 * $pair + 1];
        $gameId = $play->games()->start($white['id'], $black['id'], 3, false, '', time(), STRESS_TIME_CONTROL, (int) floor(microtime(true) * 1000));
        $games[] = ['id' => $gameId, 'white' => $white, 'black' => $black];
    }
    $watcher = $memberCount % 2 === 1 ? $members[$memberCount - 1] : null;

    return ['old_max_live_games' => $oldLimit, 'time_control' => STRESS_TIME_CONTROL, 'games' => $games, 'watcher' => $watcher];
}

/** Creates the member, or puts an existing one back to an active player with a new random password; returns the id. */
function createOrResetMember(UserRepository $users, string $username): int
{
    // Nobody logs in with the password: the members log in with their token.
    $passwordHash = PasswordRules::hash(bin2hex(random_bytes(16)));
    $existing = $users->findByUsername($username);
    if ($existing === null) {
        $userId = $users->create($username, null, $passwordHash, User::ROLE_PLAYER, User::STATE_ACTIVE);
    } else {
        $userId = $existing->id;
        $users->setRole($userId, User::ROLE_PLAYER);
        $users->setState($userId, User::STATE_ACTIVE);
        $users->setPasswordHash($userId, $passwordHash);
    }
    $users->markApproved($userId);

    return $userId;
}

/*************************************
 * STRESS SEED: END GAMES AND LOGINS *
 ************************************/

/** Ends every running game of an st_ member: the member resigns (a site allows one live game per player). */
function endRunningGames(UserRepository $users, PlayParts $play): void
{
    $ended = 0;
    foreach (stressMembers($users) as $member) {
        foreach ($play->gameRepository()->listForPlayer($member->id, Game::STATE_RUNNING) as $game) {
            $play->gameEndings()->resign($game->id, $member->id, time());
            $ended++;
        }
    }
    if ($ended > 0) {
        fwrite(STDERR, "{$ended} games left over from an earlier run were resigned.\n");
    }
}

/** Ends every remember-me login of the st_ members, so no token of a run stays valid. */
function forgetLoginTokens(UserRepository $users, TokenRepository $tokens): void
{
    foreach (stressMembers($users) as $member) {
        $tokens->deleteAllOfType($member->id, TokenRepository::TYPE_REMEMBER_ME);
    }
}

/******************************************
 * STRESS SEED: REMOVE THE STRESS MEMBERS *
 *****************************************/

/** Deletes and anonymises every st_ account. */
function removeStressAccounts(UserRepository $users, OwnDataRepository $ownData): void
{
    $removed = 0;
    foreach (stressMembers($users) as $member) {
        $ownData->deleteAndAnonymise($member->id);
        $removed++;
    }
    echo "{$removed} stress members removed\n";
}

/**
 * Every account whose name starts with st_.
 *
 * @return list<User> (PHPStan strict code check)
 */
function stressMembers(UserRepository $users): array
{
    $members = [];
    foreach ($users->listForAdmin(STRESS_NAME_PREFIX, '', 1000) as $user) {
        if (str_starts_with($user->username, STRESS_NAME_PREFIX)) {
            $members[] = $user;
        }
    }

    return $members;
}
