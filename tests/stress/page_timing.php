<?php

/*************************
 * GAME PAGE PART TIMING *
 *************************/

declare(strict_types=1);

use PhpChess\Domain\Identity\LoginService;
use PhpChess\Domain\Play\Game;
use PhpChess\Http\GameStateJson;
use PhpChess\Http\Request;
use PhpChess\Http\Web\MemberPages;
use PhpChess\Http\Web\Play\GameController;
use PhpChess\Http\Web\Play\PlayPages;
use PhpChess\Infra\Database;
use PhpChess\Infra\Identity\TokenRepository;
use PhpChess\Infra\Identity\UserRepository;
use PhpChess\Infra\System\SettingsRepository;
use PhpChess\Kernel\Authentication;
use PhpChess\Kernel\Config;
use PhpChess\Kernel\Csrf;
use PhpChess\Kernel\Kernel;
use PhpChess\Kernel\PlayParts;
use PhpChess\Kernel\Routes;
use PhpChess\Kernel\Services;
use PhpChess\Kernel\Router;
use PhpChess\Kernel\Session;

/**
 * Where the game page's time goes, on an installed phpChess site on this
 * machine (the stress test showed it is the heaviest request).
 *
 *   php tests/stress/page_timing.php --site=C:/path/to/phpchess [--runs=30]
 *
 * It starts one timed game between the stress members st_001 and st_002
 * (made by stress_seed.php), then, inside this one PHP process, without
 * the web server:
 *   1. answers GET /games/{id} through the Kernel, as index.php does: the
 *      first time logged in by a remember-me token, then logged in by the
 *      session, --runs times;
 *   2. does the same work again part by part (the steps of
 *      GameController::show and the Kernel before it) and times each part.
 * At the end it resigns the game and deletes the member's remember-me
 * tokens. Nothing is changed in phpChess's own code.
 *
 * The parts in GameController that are private (chat, computer, tutor and
 * so on) are called through a closure bound to the controller: a test
 * tool's shortcut, so the timing calls exactly the code the page runs.
 */

/*******************************************
 * PAGE TIMING: SETTINGS FROM COMMAND LINE *
 *******************************************/

const TIMING_WHITE = 'st_001';
const TIMING_BLACK = 'st_002';
const TIMING_TIME_CONTROL = '15+10';

$sitePath = '';
$runs = 30;
foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--site=')) {
        $sitePath = rtrim(substr($argument, strlen('--site=')), '/\\');
    } elseif (str_starts_with($argument, '--runs=')) {
        $runs = max(3, (int) substr($argument, strlen('--runs=')));
    }
}
if ($sitePath === '' || !is_file($sitePath . '/config/config.php')) {
    fwrite(STDERR, "Use: --site=C:/path/to/phpchess [--runs=30]\n");
    exit(1);
}

require $sitePath . '/vendor/autoload.php';

/********************************
 * PAGE TIMING: GAME AND MEMBER *
 ********************************/

$config = Config::load($sitePath);
if ($config === null) {
    fwrite(STDERR, "The site's config/config.php could not be read.\n");
    exit(1);
}
$database = Database::connect($config);
$users = new UserRepository($database);
$tokens = new TokenRepository($database);
$play = new PlayParts($database, new SettingsRepository($database));

$white = $users->findByUsername(TIMING_WHITE);
$black = $users->findByUsername(TIMING_BLACK);
if ($white === null || $black === null) {
    fwrite(STDERR, "The members st_001 and st_002 are missing: run the stress test once first.\n");
    exit(1);
}
foreach ([$white, $black] as $member) {
    foreach ($play->gameRepository()->listForPlayer($member->id, Game::STATE_RUNNING) as $leftOver) {
        $play->gameEndings()->resign($leftOver->id, $member->id, time());
    }
}
$gameId = $play->games()->start($white->id, $black->id, 3, false, '', time(), TIMING_TIME_CONTROL, (int) floor(microtime(true) * 1000));
// Two moves, so the page has a move list and a clock running.
$play->games()->move($gameId, $white->id, 0, 'e4', time(), (int) floor(microtime(true) * 1000));
$play->games()->move($gameId, $black->id, 1, 'e5', time(), (int) floor(microtime(true) * 1000));
$rememberToken = $tokens->createToken($white->id, TokenRepository::TYPE_REMEMBER_ME, LoginService::REMEMBER_ME_SECONDS, false);

$basePath = '/pc6sub/phpchess';
$pagePath = '/games/' . $gameId;

/******************************************
 * PAGE TIMING: THE WHOLE PAGE, BY KERNEL *
 ******************************************/

// One session for the whole script, like one browser.
$session = Session::start($basePath, false);
$kernel = new Kernel($sitePath);

$firstVisit = new Request('GET', $pagePath, $basePath, cookies: [Authentication::REMEMBER_ME_COOKIE => $rememberToken], host: '127.0.0.1');
$startedAt = hrtime(true);
$response = $kernel->handle($firstVisit, $session);
$firstVisitMs = (hrtime(true) - $startedAt) / 1e6;
if ($response->status !== 200) {
    fwrite(STDERR, "The game page answered {$response->status}; stopping.\n");
    finishTiming($play, $tokens, $gameId, $white->id);
    exit(1);
}

$loggedIn = new Request('GET', $pagePath, $basePath, host: '127.0.0.1');
$wholePage = [];
for ($run = 0; $run < $runs; $run++) {
    $startedAt = hrtime(true);
    $kernel->handle($loggedIn, $session);
    $wholePage[] = (hrtime(true) - $startedAt) / 1e6;
}

// The first visit above also loaded and compiled every class once. With
// the code now loaded, a remember-me login again shows the login's own
// cost: the session forgets the member, and a new token logs it in.
$warmLogins = [];
for ($run = 0; $run < $runs; $run++) {
    $session->remove('user_id'); // Authentication's session key for the logged-in member
    $token = $tokens->createToken($white->id, TokenRepository::TYPE_REMEMBER_ME, LoginService::REMEMBER_ME_SECONDS, false);
    $visit = new Request('GET', $pagePath, $basePath, cookies: [Authentication::REMEMBER_ME_COOKIE => $token], host: '127.0.0.1');
    $startedAt = hrtime(true);
    $kernel->handle($visit, $session);
    $warmLogins[] = (hrtime(true) - $startedAt) / 1e6;
}

/***************************************
 * PAGE TIMING: THE PAGE, PART BY PART *
 ***************************************/

/** Milliseconds of each part, over all runs. @var array<string, list<float>> $parts */
$parts = [];
for ($run = 0; $run < $runs; $run++) {
    $clock = hrtime(true);
    $lap = static function (string $part) use (&$parts, &$clock): void {
        $now = hrtime(true);
        $parts[$part][] = ($now - $clock) / 1e6;
        $clock = $now;
    };

    // The Kernel's work before the controller (Kernel::route).
    $runConfig = Config::load($sitePath) ?? $config;
    $lap('config file');
    $services = new Services($sitePath, $runConfig, $loggedIn, $session, new Csrf($session), time(), Database::connect(...));
    Routes::addApplication(new Router(), $services);
    $lap('services and the list of routes');
    $user = $services->authentication()->currentUser();
    $lap('who is logged in');
    if ($user === null) {
        fwrite(STDERR, "The session lost the login; stopping.\n");
        break;
    }
    $services->users()->markSeen($user->id, time());
    $lap('presence (markSeen)');

    // GameController::show, step by step.
    $playPages = new PlayPages($services, new MemberPages($services));
    $controller = new GameController($services, $playPages);
    $callPrivate = Closure::bind(
        static fn (GameController $page, string $method, mixed ...$arguments): mixed => $page->$method(...$arguments),
        null,
        GameController::class,
    );

    $game = $services->play()->gameRepository()->find($gameId);
    if ($game === null || !$playPages->mayWatch($game, $user)) {
        fwrite(STDERR, "The game is gone; stopping.\n");
        break;
    }
    $lap('game: find, may watch');
    $services->play()->games()->markSeen($game, $user->id, time());
    $services->play()->noticeRepository()->markGameRead($user->id, $game->id, time());
    $lap('game: mark seen and notices read');
    $moves = $services->play()->gameRepository()->moves($game->id);
    $usernames = $services->users()->usernamesOf([$game->whiteId, $game->blackId]); // as usernamesFor() does
    $state = GameStateJson::of($game, $moves, $usernames, $user->id, $services->nowMs());
    $lap('game: moves, names, state');
    $ratings = $services->play()->ratings();
    $ratings->shownRating($game->whiteId, $game->speed);
    $ratings->shownRating($game->blackId, $game->speed);
    $services->play()->gameEndings()->abortRule();
    $services->currentPreferences();
    $lap('ratings, abort rule, preferences');
    $callPrivate($controller, 'chatFor', $game);
    $lap('chat');
    $callPrivate($controller, 'paceChoices');
    $lap('pace choices');
    $callPrivate($controller, 'computerFor', $game, $user->id);
    $lap('computer side');
    $callPrivate($controller, 'tutorFor', $game, $user->id, $basePath);
    $lap('tutor side');
    $callPrivate($controller, 'tournamentLineFor', $game);
    $lap('tournament line');
    $services->pages();
    $lap('page frame: menu counts, skin, texts');
    $controller->show($loggedIn, ['id' => (string) $gameId]);
    $lap('show() again in full (data and templates)');
}

/***************************
 * PAGE TIMING: THE REPORT *
 ***************************/

echo "Game page /games/{$gameId}, {$runs} runs, inside PHP (no web server, no network)\n\n";
printf("  %-44s %8s\n", 'first visit (loads the code, then logs in)', number_format($firstVisitMs, 1));
printf("  %-44s %8s %8s %8s\n", 'remember-me login, code already loaded', ...array_map(static fn (float $ms): string => number_format($ms, 1), timingSummary($warmLogins)));
printf("  %-44s %8s %8s %8s\n", 'whole page, logged in', ...array_map(static fn (float $ms): string => number_format($ms, 1), timingSummary($wholePage)));
echo "\n  part                                          typical   slowest 5%   slowest   (ms)\n";
foreach ($parts as $part => $times) {
    printf("  %-44s %8s %8s %8s\n", $part, ...array_map(static fn (float $ms): string => number_format($ms, 1), timingSummary($times)));
}
echo "\n  The last line runs show() whole, so it repeats the game parts above it;\n";
echo "  show() minus their sum is about the time of the two templates.\n";

finishTiming($play, $tokens, $gameId, $white->id);
exit(0);

/******************************
 * PAGE TIMING: SMALL HELPERS *
 ******************************/

/**
 * Typical (median), slowest 5 % and slowest of a list of times.
 *
 * @param list<float> $times (PHPStan strict code check)
 * @return array{float, float, float} (PHPStan strict code check)
 */
function timingSummary(array $times): array
{
    sort($times);
    $count = count($times);
    $median = $count % 2 === 1 ? $times[intdiv($count, 2)] : ($times[$count / 2 - 1] + $times[$count / 2]) / 2;
    $slowestFivePercent = $times[max(0, (int) ceil($count * 0.95) - 1)];

    return [$median, $slowestFivePercent, $times[$count - 1]];
}

/** Resigns the timing game and deletes the member's remember-me tokens. */
function finishTiming(PlayParts $play, TokenRepository $tokens, int $gameId, int $whiteId): void
{
    $play->gameEndings()->resign($gameId, $whiteId, time());
    $tokens->deleteAllOfType($whiteId, TokenRepository::TYPE_REMEMBER_ME);
}
