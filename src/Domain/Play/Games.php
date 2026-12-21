<?php

/************************
 * START AND PLAY GAMES *
 ************************/

declare(strict_types=1);

namespace PhpChess\Domain\Play;

use PhpChess\Domain\Chess\Move;
use PhpChess\Domain\Chess\MoveGenerator;
use PhpChess\Domain\Chess\Position;
use PhpChess\Domain\Chess\Rules;
use PhpChess\Domain\Chess\San;
use PhpChess\Domain\Notify\Notices;
use PhpChess\Domain\School\ClassRules;
use PhpChess\Infra\Database;
use PhpChess\Infra\Play\GameRepository;
use PhpChess\Infra\Play\VacationRepository;

/**
 * Called by the GameController, the API, Challenges, the computer and tutor
 * games and the tournament rounds. This is the one place where a game
 * starts and where a move is played, so every game keeps the same rules:
 * - every move is checked by the Rules module;
 * - a move runs in one transaction with the game row locked (SELECT ...
 *   FOR UPDATE); the caller sends the ply it saw, so a repeated request for
 *   a move already played is answered as done and changes nothing, and any
 *   other stale request is refused;
 * - a move that ends the game, or comes after the flag fell, hands the
 *   locked game to GameEndings, the only code that writes a result;
 * - the time is passed in ($now in Unix seconds, $nowMs in milliseconds
 *   for the chess clock), never read here.
 *
 * A timed game has two clocks (TimedClock does the sums). A player may
 * leave one premove while the opponent thinks; it is played at no time
 * inside the opponent's move transaction. Ending a game is in GameEndings,
 * changing its pace in GamePace, the admin's limits in PlayLimits.
 */
final class Games
{
    public function __construct(
        private readonly Database $database,              // the database connection, for the transactions
        private readonly GameRepository $games,           // the games and game_moves tables
        private readonly LockedGames $lockedGames,        // locks a game for one of its players (games table)
        private readonly VacationRepository $vacations,   // the vacation_days table
        private readonly GameEndings $endings,            // ends a game and writes its result (games, ratings, notices and tournament_pairings tables)
        private readonly PlayLimits $limits,              // the admin's limits (games and settings tables)
        private readonly Notices $notices,                // tells players about their games (notices table)
        private readonly ?ClassRules $classRules = null,  // a school's class limits (school_classes, school_class_members and users tables)
    ) {
    }

    /***********************
     * GAMES: START A GAME *
     ***********************/

    /**
     * Starts a game and returns its id: correspondence with days per move,
     * or timed when a time control ("5+3") is given. Refuses a guest login,
     * a start position that is broken or already over, two players a
     * school's class rule keeps apart, and a time control or live-game
     * limit the admin does not allow.
     */
    public function start(int $whiteId, int $blackId, int $daysPerMove, bool $isRated, string $startFen, int $now, ?string $timeControl = null, ?int $nowMs = null): int
    {
        // Guest logins play only in their tournament.
        if ($this->classRules !== null && ($this->classRules->isTournamentGuest($whiteId) || $this->classRules->isTournamentGuest($blackId))) {
            throw new PlayRefused('tournament.guest_only_tournament');
        }

        return $this->startGame($whiteId, $blackId, $daysPerMove, $isRated, $startFen, $now, $timeControl, $nowMs);
    }

    /**********************************
     * GAMES: START A TOURNAMENT GAME *
     **********************************/

    /**
     * Starts a tournament game and returns its id. The same as start(), but
     * a guest login of the tournament may play, and the live-game limits do
     * not hold back a round that the organiser has started.
     */
    public function startForTournament(int $whiteId, int $blackId, int $daysPerMove, bool $isRated, int $now, ?string $timeControl = null, ?int $nowMs = null): int
    {
        return $this->startGame($whiteId, $blackId, $daysPerMove, $isRated, '', $now, $timeControl, $nowMs, false);
    }

    /*******************************
     * GAMES: HELPERS FOR STARTING *
     *******************************/

    /** The common part of start() and startForTournament(). */
    private function startGame(int $whiteId, int $blackId, int $daysPerMove, bool $isRated, string $startFen, int $now, ?string $timeControl, ?int $nowMs, bool $checkLiveLimits = true): int
    {
        if ($whiteId === $blackId) {
            throw new PlayRefused('play.not_against_yourself');
        }
        $this->checkClassRule($whiteId, $blackId);
        $position = self::checkedStartPosition($startFen);

        // A timed game.
        if ($timeControl !== null && $timeControl !== '') {
            $control = $this->limits->checkedTimeControl($timeControl);
            if ($checkLiveLimits) {
                $this->limits->checkLiveLimits([$whiteId, $blackId]);
            }
            $nowMs ??= $now * 1000;

            return $this->games->createTimed(
                $whiteId,
                $blackId,
                $control->speed(),
                $control->text(),
                $control->baseMs(),
                $control->incrementMs(),
                $isRated,
                $position->toFen(),
                $nowMs,
                TimedClock::latestFlagMs($control->baseMs(), $nowMs),
            );
        }

        // A correspondence game.
        $moverId = $position->sideToMove === Position::WHITE ? $whiteId : $blackId;
        $deadline = Clocks::deadline($now, $daysPerMove, $this->vacations->daysFromMoment($moverId, $now));

        return $this->games->create($whiteId, $blackId, Game::SPEED_CORRESPONDENCE, $daysPerMove, $isRated, $position->toFen(), $now, $deadline);
    }

    /**************************************
     * GAMES: CHECK A SCHOOL'S CLASS RULE *
     **************************************/

    /** Refuses a game between two users the school's class rule keeps apart. */
    public function checkClassRule(int $userId, int $otherUserId): void
    {
        if ($this->classRules !== null && !$this->classRules->mayContact($userId, $otherUserId)) {
            throw new PlayRefused('school.outside_class');
        }
    }

    /*********************************
     * GAMES: CHECK A START POSITION *
     *********************************/

    /** Reads a start position (FEN; empty for the normal start) and refuses one that is broken or where the game would already be over. */
    public static function checkedStartPosition(string $fen): Position
    {
        try {
            $position = Position::fromFen($fen === '' ? Position::START_FEN : $fen);
        } catch (\PhpChess\Domain\Chess\InvalidPosition $problem) {
            throw new PlayRefused('play.fen_invalid', ['problem' => $problem->getMessage()]);
        }
        if (Rules::ending($position, [$position->repetitionKey()]) !== null) {
            throw new PlayRefused('play.fen_game_over');
        }

        return $position;
    }

    /**********************
     * GAMES: PLAY A MOVE *
     **********************/

    /**
     * Plays a move for a player ($moveText in UCI "e2e4" or SAN "Nf3";
     * $expectedPly the number of moves the board showed) and returns the
     * game after it. Refuses when it is not the player's game or turn, the
     * game is over, the board was out of date or the move is illegal.
     */
    public function move(int $gameId, int $userId, int $expectedPly, string $moveText, int $now, ?int $nowMs = null): Game
    {
        $nowMs ??= $now * 1000;
        $result = $this->database->transaction(function () use ($gameId, $userId, $expectedPly, $moveText, $now, $nowMs): Game {
            $game = $this->lockedGames->forPlayer($gameId, $userId);

            // A repeated request (double tap, a retry after a lost answer):
            // the move is already there, so answer as done and change nothing.
            if ($game->ply === $expectedPly + 1 && $this->lastMoveMatches($game, $moveText)) {
                return $game;
            }
            if (!$game->isRunning()) {
                throw new PlayRefused('play.game_over');
            }
            if ($game->ply !== $expectedPly) {
                throw new PlayRefused('play.board_out_of_date');
            }
            if ($game->playerToMoveId() !== $userId) {
                throw new PlayRefused('play.not_your_turn');
            }

            // A timed game: a move after the time ran out ends the game on time.
            $timeUsedMs = 0;
            if ($game->isTimed()) {
                $timeUsedMs = TimedClock::timeUsed((int) $game->turnSavedMs, $game->turnDeliveredMs, $nowMs);
                if ($game->msLeftAtTurnStart($game->sideToMove()) - $timeUsedMs <= 0) {
                    $this->endings->finishLockedOnTime($game, $now);

                    return $this->games->find($game->id) ?? $game;
                }
            }

            // The move must be legal.
            $move = self::readMove($game->position(), $moveText);
            if ($move === null) {
                throw new PlayRefused('play.illegal_move');
            }

            // Play it, then any premove the opponent left.
            $movedGame = $this->playLocked($game, $userId, $move, $timeUsedMs, $now, $nowMs);
            $this->playWaitingPremove($movedGame, $now, $nowMs);

            return $this->games->find($game->id) ?? $movedGame;
        });

        return $result;
    }

    /*************************************
     * GAMES: HELPERS FOR PLAYING A MOVE *
     *************************************/

    /**
     * Plays one checked move in the locked game: stores it, runs the clocks,
     * then ends the game when the rules say it is over, or tells the next
     * player it is their move. Returns the game after the move, still locked.
     */
    private function playLocked(Game $game, int $userId, Move $move, int $timeUsedMs, int $now, int $nowMs): Game
    {
        $position = $game->position();
        $san = San::of($position, $move);
        $after = $position->play($move);
        $newPly = $game->ply + 1;
        $nextMoverId = $game->opponentOf($userId);
        $deadline = $game->daysPerMove === null
            ? null
            : Clocks::deadline($now, $game->daysPerMove, $this->vacations->daysFromMoment($nextMoverId, $now));
        $this->games->addMove($game->id, $newPly, $move->toUci(), $san, $after->toFen(), $now, $deadline);

        // The clocks of a timed game.
        if ($game->isTimed()) {
            $moverColour = $game->sideToMove();
            $moverLeft = TimedClock::timeLeftAfterMove($game->msLeftAtTurnStart($moverColour), $timeUsedMs, (int) $game->incrementMs);
            $whiteLeft = $moverColour === Position::WHITE ? $moverLeft : $game->msLeftAtTurnStart(Position::WHITE);
            $blackLeft = $moverColour === Position::BLACK ? $moverLeft : $game->msLeftAtTurnStart(Position::BLACK);
            $nextLeft = $moverColour === Position::WHITE ? $blackLeft : $whiteLeft;
            $this->games->setClocks($game->id, $whiteLeft, $blackLeft, $nowMs, TimedClock::latestFlagMs($nextLeft, $nowMs));
        }

        // Is the game over by the rules?
        $ending = Rules::ending($after, $this->repetitionKeys($game->id, $game->startFen));
        $movedGame = $this->games->findForUpdate($game->id) ?? $game;
        if ($ending !== null) {
            $winnerResult = $ending === Rules::ENDING_CHECKMATE
                ? Game::resultForWinner(Rules::winnerAfterCheckmate($after))
                : Game::RESULT_DRAW;
            $this->endings->finishLocked($movedGame, $winnerResult, $ending, $now);

            return $this->games->findForUpdate($game->id) ?? $movedGame;
        }
        $this->notices->tellAboutGame($movedGame, $nextMoverId, Notices::YOUR_MOVE, $userId, $now);

        return $movedGame;
    }

    /**
     * Plays the premove the player to move left, if there is one for this
     * turn, at no time used. An illegal premove is simply dropped; the
     * player sees it gone and moves normally. A premove can answer a
     * premove, so this repeats while there is one.
     */
    private function playWaitingPremove(Game $game, int $now, int $nowMs): void
    {
        while ($game->isRunning() && $game->premoveUci !== null) {
            $premoverId = (int) $game->premoveBy;
            $isForThisTurn = $game->premovePly === $game->ply && $premoverId === $game->playerToMoveId();
            $premove = $isForThisTurn ? Rules::legalMoveFromUci($game->position(), $game->premoveUci) : null;
            $this->games->setPremove($game->id, null, null, null);
            if ($premove === null) {
                return;
            }
            $cleared = $this->games->findForUpdate($game->id) ?? $game;
            $game = $this->playLocked($cleared, $premoverId, $premove, 0, $now, $nowMs);
        }
    }

    /**************************
     * GAMES: LEAVE A PREMOVE *
     **************************/

    /**
     * Leaves a premove while the opponent is to move (timed games only).
     * $expectedPly is the ply the player's board showed: the premove is
     * played right after the opponent's next move. A new premove replaces
     * the old one. Refuses a correspondence game or an out-of-date board.
     */
    public function premove(int $gameId, int $userId, int $expectedPly, string $uci): void
    {
        $uci = strtolower(trim($uci));
        if (preg_match('/^[a-h][1-8][a-h][1-8][qrbn]?$/', $uci) !== 1) {
            throw new PlayRefused('play.illegal_move');
        }
        $this->database->transaction(function () use ($gameId, $userId, $expectedPly, $uci): void {
            $game = $this->lockedGames->runningForPlayer($gameId, $userId);
            if (!$game->isTimed()) {
                throw new PlayRefused('play.premove_timed_only');
            }
            if ($game->ply !== $expectedPly || $game->playerToMoveId() === $userId) {
                throw new PlayRefused('play.board_out_of_date');
            }
            $this->games->setPremove($game->id, $userId, $uci, $game->ply + 1);
        });
    }

    /******************************
     * GAMES: TAKE A PREMOVE BACK *
     ******************************/

    /** Takes the player's waiting premove back; nothing happens when there is none. */
    public function clearPremove(int $gameId, int $userId): void
    {
        $this->database->transaction(function () use ($gameId, $userId): void {
            $game = $this->lockedGames->forPlayer($gameId, $userId);
            if ($game->premoveBy === $userId) {
                $this->games->setPremove($game->id, null, null, null);
            }
        });
    }

    /**********************************
     * GAMES: TAKE BACK THE LAST MOVE *
     **********************************/

    /**
     * Takes back the player's own last move. Only the ladder's tutor games
     * allow this, and the caller checks that it is one. Refuses when the
     * page is out of date ($expectedPly) or the last move was not the
     * player's.
     */
    public function takeBack(int $gameId, int $userId, int $expectedPly): void
    {
        $this->database->transaction(function () use ($gameId, $userId, $expectedPly): void {
            $game = $this->lockedGames->runningForPlayer($gameId, $userId);
            if ($game->ply !== $expectedPly || $game->ply < 1) {
                throw new PlayRefused('play.board_out_of_date');
            }
            // The last move must be the player's own: it is now the other side's turn.
            if ($game->playerToMoveId() === $userId) {
                throw new PlayRefused('play.not_your_turn');
            }
            $earlier = $this->games->moves($game->id, $game->ply - 2);
            $fenBefore = $game->ply >= 2 && $earlier !== [] ? $earlier[0]['fen_after'] : $game->startFen;
            $this->games->removeLastMove($game->id, $game->ply, $fenBefore);
        });
    }

    /********************************
     * GAMES: READ A MOVE FROM TEXT *
     ********************************/

    /** The legal move for UCI or SAN text, or null. SAN is compared without its "+" or "#". */
    public static function readMove(Position $position, string $moveText): ?Move
    {
        $moveText = trim($moveText);
        $move = Rules::legalMoveFromUci($position, strtolower($moveText));
        if ($move !== null) {
            return $move;
        }
        $wanted = rtrim(str_replace('0', 'O', $moveText), '+#!?');
        foreach (MoveGenerator::legalMoves($position) as $candidate) {
            if (rtrim(San::of($position, $candidate), '+#') === $wanted) {
                return $candidate;
            }
        }

        return null;
    }

    /************************************
     * GAMES: OFFER OR ACCEPT A REMATCH *
     ************************************/

    /**
     * Offers a rematch of a finished game, or accepts the opponent's offer:
     * then a new game starts with the colours swapped, the same days per
     * move and rated setting, and its id is returned. Returns null while the
     * offer waits for the opponent. Refuses a game still running.
     */
    public function rematch(int $gameId, int $userId, int $now): ?int
    {
        return $this->database->transaction(function () use ($gameId, $userId, $now): ?int {
            $game = $this->lockedGames->forPlayer($gameId, $userId);
            if ($game->isRunning()) {
                throw new PlayRefused('play.game_not_over');
            }
            if ($game->rematchGameId !== null) {
                return $game->rematchGameId;
            }
            if ($game->rematchOfferedBy === $game->opponentOf($userId)) {
                $newGameId = $this->start($game->blackId, $game->whiteId, $game->daysPerMove ?? 3, $game->isRated, $game->startFen, $now, $game->timeControl);
                $this->games->setRematchGame($game->id, $newGameId);
                $newGame = $this->games->find($newGameId);
                if ($newGame !== null) {
                    $this->notices->tellAboutGame($newGame, $game->opponentOf($userId), Notices::YOUR_MOVE, $userId, $now);
                }

                return $newGameId;
            }
            $this->games->setRematchOffer($game->id, $userId);
            $this->notices->tellAboutGame($game, $game->opponentOf($userId), Notices::REMATCH_OFFERED, $userId, $now);

            return null;
        });
    }

    /****************************************
     * GAMES: NOTE THAT A PLAYER IS LOOKING *
     ****************************************/

    /** Notes that a player has the board open now, so their opponent's moves arrive live. */
    public function markSeen(Game $game, int $userId, int $now): void
    {
        $colour = $game->colourOf($userId);
        if ($colour !== null) {
            $this->games->markSeen($game->id, $colour, $now);
        }
    }

    /************************************
     * GAMES: HELPERS FOR READING MOVES *
     ************************************/

    /** True when the game's last move is this move text (UCI or SAN). */
    private function lastMoveMatches(Game $game, string $moveText): bool
    {
        $moves = $this->games->moves($game->id, $game->ply - 1);
        if ($moves === []) {
            return false;
        }
        $last = $moves[0];
        $text = trim($moveText);

        return strtolower($text) === $last['uci'] || rtrim($text, '+#') === rtrim($last['san'], '+#');
    }

    /**
     * The repetition keys of every position of the game, the start included.
     *
     * @return list<string> (PHPStan strict code check)
     */
    private function repetitionKeys(int $gameId, string $startFen): array
    {
        $keys = [Position::fromFen($startFen)->repetitionKey()];
        foreach ($this->games->moves($gameId) as $move) {
            $keys[] = Position::fromFen($move['fen_after'])->repetitionKey();
        }

        return $keys;
    }
}
