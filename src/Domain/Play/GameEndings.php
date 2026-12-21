<?php

/*************
 * END GAMES *
 *************/

declare(strict_types=1);

namespace PhpChess\Domain\Play;

use PhpChess\Domain\Chess\Position;
use PhpChess\Domain\Chess\Rules;
use PhpChess\Domain\Notify\Notices;
use PhpChess\Domain\Rating\Ratings;
use PhpChess\Domain\Tournament\TournamentResults;
use PhpChess\Infra\Computer\ComputerAccountRepository;
use PhpChess\Infra\Database;
use PhpChess\Infra\Play\GameRepository;
use PhpChess\Infra\Play\VacationRepository;
use PhpChess\Infra\System\SettingsRepository;

/**
 * Called by the GameController, the API, Games (a move that ends the game
 * or comes too late), the clock job, the admin's games page and the
 * tournaments. Every way a game ends is here: resigning, a draw, aborting,
 * running out of time, an admin's or organiser's decision.
 *
 * finishLocked() is the only code that writes a result: with the game row
 * locked it writes result and reason, applies the ratings once, tells a
 * tournament board and tells both players. Every other ending goes
 * through it, so a game can never end twice. The time is passed in ($now
 * in Unix seconds, $nowMs in milliseconds for the chess clock), never
 * read here.
 */
final class GameEndings
{
    // Reasons a game ends, besides the endings the Rules module finds.
    public const string REASON_RESIGNATION = 'resignation';
    public const string REASON_DRAW_AGREED = 'draw_agreed';
    public const string REASON_ABORTED = 'aborted';
    public const string REASON_ABORT_COUNTED_AS_LOSS = 'abort_counted_as_loss';
    public const string REASON_TIMEOUT = 'timeout';
    public const string REASON_TIMEOUT_DRAW = 'timeout_insufficient_material';
    /** A timed game against the computer: the player left the board and the computer ran out of time. */
    public const string REASON_LEFT_BOARD = 'left_board';
    public const string REASON_ADJUDICATION_PREFIX = 'adjudicated_';

    // The admin's abort rule.
    public const string ABORT_ALLOWED = 'allowed';
    public const string ABORT_COUNTS_AS_LOSS = 'loss';
    public const string ABORT_ASK_ADMIN = 'ask_admin';
    public const array ABORT_RULES = [self::ABORT_ALLOWED, self::ABORT_COUNTS_AS_LOSS, self::ABORT_ASK_ADMIN];

    /** A game can be aborted only before the first move. */
    public const int ABORT_BEFORE_PLY = 1;

    public function __construct(
        private readonly Database $database,                            // the database connection, for the transactions
        private readonly GameRepository $games,                         // the games table
        private readonly LockedGames $lockedGames,                      // locks a game for one of its players (games table)
        private readonly VacationRepository $vacations,                 // the vacation_days table
        private readonly ComputerAccountRepository $computerAccounts,   // which users are computer players (users table)
        private readonly Ratings $ratings,                              // applies a result to the ratings (ratings and rating_history tables)
        private readonly Notices $notices,                              // tells players their game ended (notices table)
        private readonly SettingsRepository $settings,                  // the admin's abort rule (settings table)
        private readonly ?TournamentResults $tournamentResults = null,  // copies a result to its tournament board (tournament_pairings table)
    ) {
    }

    /****************************
     * GAME ENDINGS: END A GAME *
     ****************************/

    /**
     * Ends a running game with a result and a reason. Returns true when this
     * call ended it, false when it had already ended (nothing changes then).
     * $countsForRating false keeps the ratings as they are, for a game
     * decided without being played out (a tournament forfeit).
     */
    public function end(int $gameId, string $result, string $reason, int $now, bool $countsForRating = true): bool
    {
        return $this->database->transaction(function () use ($gameId, $result, $reason, $now, $countsForRating): bool {
            $game = $this->games->findForUpdate($gameId);
            if ($game === null || !$game->isRunning()) {
                return false;
            }
            $this->finishLocked($game, $result, $reason, $now, $countsForRating);

            return true;
        });
    }

    /**********************************
     * GAME ENDINGS: CORRECT A RESULT *
     **********************************/

    /**
     * Corrects the result of a finished game: an organiser's or admin's
     * decision, for example after a dispute. The ratings stay as they were
     * (each game is rated once); the tournament board takes the new result.
     * Returns false when the game is not finished; refuses an unknown result.
     */
    public function correctResult(int $gameId, string $result, string $reason, int $now): bool
    {
        if (!in_array($result, [Game::RESULT_WHITE_WON, Game::RESULT_BLACK_WON, Game::RESULT_DRAW], true)) {
            throw new PlayRefused('play.result_invalid');
        }

        return $this->database->transaction(function () use ($gameId, $result, $reason, $now): bool {
            $game = $this->games->findForUpdate($gameId);
            if ($game === null || $game->state !== Game::STATE_FINISHED) {
                return false;
            }
            $this->games->writeCorrectedResult($game->id, $result, $reason, $now);
            $this->tournamentResults?->gameEnded($game, $result, $reason);

            return true;
        });
    }

    /*******************************************
     * GAME ENDINGS: WRITE THE RESULT (LOCKED) *
     *******************************************/

    /**
     * The one place that writes a result. Only for code that already holds
     * the game row locked and has checked it is running (this class, and
     * Games when a move ends the game). Writes the result, applies the
     * ratings once, tells the tournament board and both players.
     */
    public function finishLocked(Game $lockedGame, string $result, string $reason, int $now, bool $countsForRating = true): void
    {
        $this->games->writeResult($lockedGame->id, $result, $reason, $now);
        if ($countsForRating) {
            $this->ratings->applyGameResult($lockedGame, $result, $now);
        }
        // A tournament game: its board takes the result.
        $this->tournamentResults?->gameEnded($lockedGame, $result, $reason);
        foreach ([$lockedGame->whiteId, $lockedGame->blackId] as $playerId) {
            $this->notices->tellAboutGame($lockedGame, $playerId, Notices::GAME_ENDED, null, $now);
        }
    }

    /************************
     * GAME ENDINGS: RESIGN *
     ************************/

    /** The player gives up; the opponent wins. Refuses a game that is over or not the player's. */
    public function resign(int $gameId, int $userId, int $now): void
    {
        $this->database->transaction(function () use ($gameId, $userId, $now): void {
            $game = $this->lockedGames->runningForPlayer($gameId, $userId);
            $winner = Position::opposite((string) $game->colourOf($userId));
            $this->finishLocked($game, Game::resultForWinner($winner), self::REASON_RESIGNATION, $now);
        });
    }

    /******************************
     * GAME ENDINGS: OFFER A DRAW *
     ******************************/

    /** Offers a draw. When the opponent already offered one, the game is drawn at once. */
    public function offerDraw(int $gameId, int $userId, int $now): void
    {
        $this->database->transaction(function () use ($gameId, $userId, $now): void {
            $game = $this->lockedGames->runningForPlayer($gameId, $userId);
            if ($game->drawOfferedBy === $game->opponentOf($userId)) {
                $this->finishLocked($game, Game::RESULT_DRAW, self::REASON_DRAW_AGREED, $now);

                return;
            }
            $this->games->setDrawOffer($game->id, $userId);
            $this->notices->tellAboutGame($game, $game->opponentOf($userId), Notices::DRAW_OFFERED, $userId, $now);
        });
    }

    /*******************************
     * GAME ENDINGS: ACCEPT A DRAW *
     *******************************/

    /** Accepts the opponent's draw offer; refuses when there is none. */
    public function acceptDraw(int $gameId, int $userId, int $now): void
    {
        $this->database->transaction(function () use ($gameId, $userId, $now): void {
            $game = $this->lockedGames->runningForPlayer($gameId, $userId);
            if ($game->drawOfferedBy !== $game->opponentOf($userId)) {
                throw new PlayRefused('play.no_draw_offer');
            }
            $this->finishLocked($game, Game::RESULT_DRAW, self::REASON_DRAW_AGREED, $now);
        });
    }

    /********************************
     * GAME ENDINGS: DECLINE A DRAW *
     ********************************/

    /** Declines the opponent's draw offer; nothing happens when there is none. */
    public function declineDraw(int $gameId, int $userId): void
    {
        $this->database->transaction(function () use ($gameId, $userId): void {
            $game = $this->lockedGames->runningForPlayer($gameId, $userId);
            if ($game->drawOfferedBy === $game->opponentOf($userId)) {
                $this->games->setDrawOffer($game->id, null);
            }
        });
    }

    /*********************************************
     * GAME ENDINGS: STILL EARLY ENOUGH TO ABORT *
     *********************************************/

    /** True when the game is running and still early enough to abort. */
    public static function canStillAbort(Game $game): bool
    {
        return $game->isRunning() && $game->ply < self::ABORT_BEFORE_PLY;
    }

    /****************************************
     * GAME ENDINGS: THE ADMIN'S ABORT RULE *
     ****************************************/

    /** The admin's abort rule: allowed, loss or ask_admin. */
    public function abortRule(): string
    {
        $rule = $this->settings->getString('play.abort_rule', self::ABORT_ALLOWED);

        return in_array($rule, self::ABORT_RULES, true) ? $rule : self::ABORT_ALLOWED;
    }

    /******************************
     * GAME ENDINGS: ABORT A GAME *
     ******************************/

    /**
     * Aborts a game before the first move, as the admin's rule says:
     * - allowed: the game ends "aborted", never rated, but kept on record;
     * - loss:    the player who aborts loses the game;
     * - ask_admin: refused here; the player asks an admin.
     */
    public function abort(int $gameId, int $userId, int $now): void
    {
        $rule = $this->abortRule();
        $this->database->transaction(function () use ($gameId, $userId, $now, $rule): void {
            $game = $this->lockedGames->runningForPlayer($gameId, $userId);
            if (!self::canStillAbort($game)) {
                throw new PlayRefused('play.too_late_to_abort');
            }
            if ($rule === self::ABORT_ASK_ADMIN) {
                throw new PlayRefused('play.abort_ask_admin');
            }
            if ($rule === self::ABORT_COUNTS_AS_LOSS) {
                $winner = Position::opposite((string) $game->colourOf($userId));
                $this->finishLocked($game, Game::resultForWinner($winner), self::REASON_ABORT_COUNTED_AS_LOSS, $now);

                return;
            }
            $this->finishLocked($game, Game::RESULT_ABORTED, self::REASON_ABORTED, $now);
        });
    }

    /***********************************
     * GAME ENDINGS: ADJUDICATE A GAME *
     ***********************************/

    /**
     * An admin sets the result of a running game, with a reason key from the
     * admin's list. Goes through end() like every other ending; returns
     * false when the game had already ended, refuses an unknown result.
     */
    public function adjudicate(int $gameId, string $result, string $reasonKey, int $now): bool
    {
        if (!in_array($result, [Game::RESULT_WHITE_WON, Game::RESULT_BLACK_WON, Game::RESULT_DRAW, Game::RESULT_ABORTED], true)) {
            throw new PlayRefused('play.result_invalid');
        }

        return $this->end($gameId, $result, self::REASON_ADJUDICATION_PREFIX . $reasonKey, $now);
    }

    /**********************************************
     * GAME ENDINGS: END A GAME PAST ITS DEADLINE *
     **********************************************/

    /**
     * For the clock job: ends the game on time when the player to move has
     * passed the deadline; the opponent wins, or it is a draw when the
     * opponent could never mate. Vacation days taken after the deadline was
     * set push it later instead. Returns true when the game ended.
     */
    public function endIfOverdue(int $gameId, int $now, ?int $nowMs = null): bool
    {
        $game = $this->games->find($gameId);
        if ($game !== null && $game->isTimed()) {
            return $this->endIfFlagged($gameId, $now, $nowMs ?? $now * 1000);
        }

        return $this->database->transaction(function () use ($gameId, $now): bool {
            $game = $this->games->findForUpdate($gameId);
            if ($game === null || !$game->isRunning() || $game->moveDeadlineAt === null || $game->daysPerMove === null) {
                return false;
            }
            $moverId = $game->playerToMoveId();
            $turnStartedAt = $game->lastMoveAt ?? $game->startedAt;
            $deadline = Clocks::deadline($turnStartedAt, $game->daysPerMove, $this->vacations->daysFromMoment($moverId, $turnStartedAt));
            // A computer player moves when its opponent's page is open:
            // it never loses on time; its deadline simply moves on.
            if ($deadline <= $now && $this->isComputerAccount($moverId)) {
                $deadline = Clocks::deadline($now, $game->daysPerMove, []);
            }
            if ($deadline > $now) {
                $this->games->setDeadline($game->id, $deadline);

                return false;
            }

            $this->finishLockedOnTime($game, $now);

            return true;
        });
    }

    /************************************************
     * GAME ENDINGS: TIME LEFT ON THE RUNNING CLOCK *
     ************************************************/

    /**
     * The time left on the running clock of a timed game now, in ms (zero or
     * below when the flag has fallen); null for a correspondence game or a
     * finished one.
     */
    public static function runningClockLeft(Game $game, int $nowMs): ?int
    {
        if (!$game->isTimed() || !$game->isRunning()) {
            return null;
        }

        return TimedClock::timeLeftNow($game->msLeftAtTurnStart($game->sideToMove()), (int) $game->turnSavedMs, $game->turnDeliveredMs, $nowMs);
    }

    /**************************************************
     * GAME ENDINGS: END A TIMED GAME WHOSE FLAG FELL *
     **************************************************/

    /**
     * Ends a timed game on time when the running clock has reached zero.
     * Checked inside the lock, so a move arriving at the same moment is
     * either before the flag or after it, never both. Called by every poll
     * of the board and by the clock job. Returns true when the game ended.
     */
    public function endIfFlagged(int $gameId, int $now, int $nowMs): bool
    {
        return $this->database->transaction(function () use ($gameId, $now, $nowMs): bool {
            $game = $this->games->findForUpdate($gameId);
            if ($game === null) {
                return false;
            }
            $left = self::runningClockLeft($game, $nowMs);
            if ($left === null || $left > 0) {
                return false;
            }
            $this->finishLockedOnTime($game, $now);

            return true;
        });
    }

    /**************************************
     * GAME ENDINGS: END ON TIME (LOCKED) *
     **************************************/

    /**
     * Ends the locked game on time for the player to move: the opponent wins,
     * or it is a draw when the opponent could never mate. In a timed game
     * the fallen clock is set to zero first. Only for code that already
     * holds the game row locked (this class, and Games for a move that
     * comes too late).
     */
    public function finishLockedOnTime(Game $lockedGame, int $now): void
    {
        if ($lockedGame->isTimed()) {
            $moverIsWhite = $lockedGame->sideToMove() === Position::WHITE;
            $this->games->setClocks(
                $lockedGame->id,
                $moverIsWhite ? 0 : $lockedGame->msLeftAtTurnStart(Position::WHITE),
                $moverIsWhite ? $lockedGame->msLeftAtTurnStart(Position::BLACK) : 0,
                (int) $lockedGame->turnSavedMs,
                (int) $lockedGame->turnSavedMs,
            );
        }
        $winnerColour = Position::opposite($lockedGame->sideToMove());

        // A timed game against the computer: the computer can only move
        // while its opponent has the board open. When its time runs out because
        // the player left the board, the player loses, as if they had resigned.
        $moverId = $lockedGame->playerToMoveId();
        if ($lockedGame->isTimed() && $this->isComputerAccount($moverId)) {
            $humanId = $moverId === $lockedGame->whiteId ? $lockedGame->blackId : $lockedGame->whiteId;
            $seenAt = $lockedGame->seenAtBy($humanId);
            if ($seenAt === null || $now - $seenAt > Game::ONLINE_SECONDS) {
                $this->finishLocked($lockedGame, Game::resultForWinner($lockedGame->sideToMove()), self::REASON_LEFT_BOARD, $now);

                return;
            }
        }

        if (Rules::canEverMate($lockedGame->position(), $winnerColour)) {
            $this->finishLocked($lockedGame, Game::resultForWinner($winnerColour), self::REASON_TIMEOUT, $now);
        } else {
            $this->finishLocked($lockedGame, Game::RESULT_DRAW, self::REASON_TIMEOUT_DRAW, $now);
        }
    }

    /*************************
     * GAME ENDINGS: HELPERS *
     *************************/

    /** True when the user is a computer player's account. */
    private function isComputerAccount(int $userId): bool
    {
        return $this->computerAccounts->computerPlayerIdOf($userId) !== null;
    }
}
