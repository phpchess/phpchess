<?php

/************
 * ONE GAME *
 ************/

declare(strict_types=1);

namespace PhpChess\Domain\Play;

use PhpChess\Domain\Chess\Position;

/**
 * Made by the GameRepository from one row of the games table, and read by
 * Games, the game pages and every part that shows a game. One model for
 * every pace: correspondence and timed games differ only in the timed
 * fields. A snapshot: it never changes. Games reads it with the row
 * locked, decides, and writes through the GameRepository. Times are Unix
 * seconds in UTC; clock times are milliseconds.
 */
final class Game
{
    public const string STATE_RUNNING = 'running';
    public const string STATE_FINISHED = 'finished';

    public const string RESULT_WHITE_WON = 'white_won';
    public const string RESULT_BLACK_WON = 'black_won';
    public const string RESULT_DRAW = 'draw';
    public const string RESULT_ABORTED = 'aborted';

    /** The speed of a correspondence game (days per move). Timed speeds are in TimeControl. */
    public const string SPEED_CORRESPONDENCE = 'correspondence';

    /** A pace offer for correspondence ends in "d": "3d" is 3 days per move. */
    public const string PACE_DAYS_SUFFIX = 'd';

    /** A player counts as online (for a pace change, or the computer's clock) when their board polled this recently, in seconds. */
    public const int ONLINE_SECONDS = 30;

    public function __construct(
        public readonly int $id,
        public readonly int $whiteId,
        public readonly int $blackId,
        public readonly string $speed,
        public readonly ?int $daysPerMove,
        public readonly bool $isRated,
        public readonly string $startFen,
        public readonly string $currentFen,
        public readonly int $ply,
        public readonly string $state,
        public readonly ?string $result,
        public readonly ?string $endReason,
        public readonly ?int $drawOfferedBy,
        public readonly ?int $rematchOfferedBy,
        public readonly ?int $rematchGameId,
        public readonly int $startedAt,
        public readonly ?int $lastMoveAt,
        public readonly ?int $moveDeadlineAt,
        public readonly ?int $endedAt,
        public readonly ?int $whiteSeenAt,
        public readonly ?int $blackSeenAt,
        // Timed play; all null in a correspondence game.
        public readonly ?string $timeControl = null,
        public readonly ?int $incrementMs = null,
        public readonly ?int $whiteMsLeft = null,
        public readonly ?int $blackMsLeft = null,
        public readonly ?int $turnSavedMs = null,
        public readonly ?int $turnDeliveredMs = null,
        // A waiting premove, and a proposal to change the pace.
        public readonly ?int $premoveBy = null,
        public readonly ?string $premoveUci = null,
        public readonly ?int $premovePly = null,
        public readonly ?int $paceOfferedBy = null,
        public readonly ?string $paceOffer = null,
    ) {
    }

    /***********************
     * GAME: STILL RUNNING *
     ***********************/

    /** True until the game has ended. */
    public function isRunning(): bool
    {
        return $this->state === self::STATE_RUNNING;
    }

    /*********************************
     * GAME: TIMED OR CORRESPONDENCE *
     *********************************/

    /** True for a game with a chess clock (base + increment), false for correspondence. */
    public function isTimed(): bool
    {
        return $this->timeControl !== null;
    }

    /********************************************
     * GAME: TIME LEFT AT THE START OF THE TURN *
     ********************************************/

    /** The time left at the start of the current turn for a colour ('w' or 'b'), in ms (timed games). */
    public function msLeftAtTurnStart(string $colour): int
    {
        return (int) ($colour === Position::WHITE ? $this->whiteMsLeft : $this->blackMsLeft);
    }

    /**************************
     * GAME: CURRENT POSITION *
     **************************/

    /** The current position, read from the stored FEN. */
    public function position(): Position
    {
        return Position::fromFen($this->currentFen);
    }

    /**********************
     * GAME: SIDE TO MOVE *
     **********************/

    /** 'w' or 'b': whose turn it is. */
    public function sideToMove(): string
    {
        return explode(' ', $this->currentFen)[1] ?? Position::WHITE;
    }

    /*******************************
     * GAME: IS THIS USER A PLAYER *
     *******************************/

    /** True when the user plays white or black in this game. */
    public function isPlayer(int $userId): bool
    {
        return $userId === $this->whiteId || $userId === $this->blackId;
    }

    /****************************
     * GAME: COLOUR OF A PLAYER *
     ****************************/

    /** 'w' or 'b' for a player of this game, null for anyone else. */
    public function colourOf(int $userId): ?string
    {
        if ($userId === $this->whiteId) {
            return Position::WHITE;
        }
        if ($userId === $this->blackId) {
            return Position::BLACK;
        }

        return null;
    }

    /************************
     * GAME: PLAYER TO MOVE *
     ************************/

    /** The id of the player whose turn it is. */
    public function playerToMoveId(): int
    {
        return $this->sideToMove() === Position::WHITE ? $this->whiteId : $this->blackId;
    }

    /******************************
     * GAME: OPPONENT OF A PLAYER *
     ******************************/

    /** The other player of the game. Only for players. */
    public function opponentOf(int $userId): int
    {
        return $userId === $this->whiteId ? $this->blackId : $this->whiteId;
    }

    /****************************
     * GAME: PLAYER OF A COLOUR *
     ****************************/

    /** The id of the player of a colour ('w' or 'b'). */
    public function playerOf(string $colour): int
    {
        return $colour === Position::WHITE ? $this->whiteId : $this->blackId;
    }

    /***********************************
     * GAME: WHEN A PLAYER LAST LOOKED *
     ***********************************/

    /** When a player last had this game open, null for anyone else or never. */
    public function seenAtBy(int $userId): ?int
    {
        return $userId === $this->whiteId ? $this->whiteSeenAt : ($userId === $this->blackId ? $this->blackSeenAt : null);
    }

    /***********************
     * GAME: RESULT IN PGN *
     ***********************/

    /** The result as PGN writes it: "1-0", "0-1", "1/2-1/2" or "*". */
    public function pgnResult(): string
    {
        return match ($this->result) {
            self::RESULT_WHITE_WON => '1-0',
            self::RESULT_BLACK_WON => '0-1',
            self::RESULT_DRAW => '1/2-1/2',
            default => '*',
        };
    }

    /*************************************
     * GAME: RESULT FOR A WINNING COLOUR *
     *************************************/

    /** The result for a win by a colour ('w' or 'b'): white_won or black_won. */
    public static function resultForWinner(string $colour): string
    {
        return $colour === Position::WHITE ? self::RESULT_WHITE_WON : self::RESULT_BLACK_WON;
    }
}
