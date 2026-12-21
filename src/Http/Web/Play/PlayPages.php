<?php

/************************************
 * SHARED HELPERS OF THE PLAY PAGES *
 ************************************/

declare(strict_types=1);

namespace PhpChess\Http\Web\Play;

use LogicException;
use PhpChess\Domain\Identity\User;
use PhpChess\Domain\Play\Game;
use PhpChess\Domain\Play\PlayRefused;
use PhpChess\Domain\System\FeatureSwitches;
use PhpChess\Http\Request;
use PhpChess\Http\Response;
use PhpChess\Kernel\Services;

/**
 * Used by the play controllers and the tournament pages: the logged-in
 * player, texts, redirects with a notice, the number in an address, and
 * the one rule for who may look at a game.
 */
final class PlayPages
{
    public function __construct(
        private readonly Services $services // every service of the site, built on first use
    ) {
    }

    /************************************
     * PLAY PAGES: THE LOGGED-IN PLAYER *
     ************************************/

    /** The logged-in user; play routes are for members only, so there always is one. */
    public function user(): User
    {
        $user = $this->services->authentication()->currentUser();
        if ($user === null) {
            throw new LogicException('A members-only route ran without a logged-in user.');
        }

        return $user;
    }

    /*********************************************
     * PLAY PAGES: A TEXT IN THE USER'S LANGUAGE *
     *********************************************/

    /**
     * The text for a language key, with its placeholders filled in.
     *
     * @param array<string, string|int> $values (PHPStan strict code check)
     */
    public function text(string $key, array $values = []): string
    {
        return $this->services->translator()->text($key, $values);
    }

    /******************************************
     * PLAY PAGES: BACK WITH A SUCCESS NOTICE *
     ******************************************/

    /** Back to a page with a success notice. */
    public function done(Request $request, string $path, string $messageKey): Response
    {
        return $this->services->pages()->redirectWithMessage($request, $path, 'success', $this->text($messageKey));
    }

    /***********************************
     * PLAY PAGES: BACK WITH A REFUSAL *
     ***********************************/

    /** Back to a page with the refusal's text as an error notice. */
    public function refused(Request $request, string $path, PlayRefused $refusal): Response
    {
        return $this->services->pages()->redirectWithMessage($request, $path, 'error', $this->text($refusal->languageKey, $refusal->values));
    }

    /************************************
     * PLAY PAGES: WHO MAY WATCH A GAME *
     ************************************/

    /**
     * True when the user may look at the game: its players, admins and the
     * players' teachers always; a game of a closed tournament only its
     * players and organisers; other members only while the "player list
     * visibility" switch is on.
     */
    public function mayWatch(Game $game, User $user): bool
    {
        if ($game->isPlayer($user->id) || $user->isAdmin()) {
            return true;
        }
        // A teacher may always see their students' games.
        $rules = $this->services->play()->classRules();
        if ($user->role === User::ROLE_TEACHER && ($rules->mayLookAfter($user, $game->whiteId) || $rules->mayLookAfter($user, $game->blackId))) {
            return true;
        }
        if (!$this->services->tournaments()->access()->mayWatchGame($game->id, $user)) {
            return false;
        }

        return $this->services->switches()->isOn(FeatureSwitches::PLAYER_LIST_VISIBILITY);
    }

    /******************************
     * PLAY PAGES: GAME NOT FOUND *
     ******************************/

    /** The page for a missing or hidden game: the same 404 for both, so a hidden game is not revealed. */
    public function notFound(Request $request): Response
    {
        return $this->services->pages()->render($request, 'play/message', $this->text('play.game_not_found'), [
            'message' => $this->text('play.game_not_found'),
        ], 404);
    }

    /*****************************************
     * PLAY PAGES: A NUMBER FROM THE ADDRESS *
     *****************************************/

    /**
     * A number from the address, such as the 12 of /games/12; 0 when it is
     * not a plain positive number.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public static function idFrom(array $parts, string $name = 'id'): int
    {
        $value = $parts[$name] ?? '';

        return preg_match('/^[1-9][0-9]{0,9}$/', $value) === 1 ? (int) $value : 0;
    }
}
