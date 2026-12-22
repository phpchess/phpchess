<?php

/***********************************
 * ONE BOARD OF A TOURNAMENT ROUND *
 ***********************************/

declare(strict_types=1);

namespace PhpChess\Domain\Tournament;

/**
 * Built by TournamentRepository from the tournament_pairings table. One board
 * of a round, or one bye. A board is waiting (paired, no game yet), playing
 * (its game runs), postponed (an absent player) or done. A bye has no Black
 * player.
 *
 * The outcome says how the board was decided; the scores are in half points
 * (win 2, draw 1). Played boards copy their score from the game's result
 * (TournamentResults, called when a game ends); forfeits and byes are written
 * by the round services and are never rated.
 */
final class Pairing
{
    // --- States ---
    public const string STATE_WAITING = 'waiting';
    public const string STATE_PLAYING = 'playing';
    public const string STATE_POSTPONED = 'postponed';
    public const string STATE_DONE = 'done';
    /** Removed from the scores, e.g. the games of a player who withdrew early. */
    public const string STATE_VOID = 'void';

    // --- Outcomes ---
    public const string OUTCOME_WHITE_WON = 'white_won';
    public const string OUTCOME_BLACK_WON = 'black_won';
    public const string OUTCOME_DRAW = 'draw';
    /** Black lost by forfeit (round deadline, withdrawal): White gets the point, nothing was played. */
    public const string OUTCOME_WHITE_FORFEIT_WIN = 'white_forfeit_win';
    public const string OUTCOME_BLACK_FORFEIT_WIN = 'black_forfeit_win';
    /** Nobody moved: both get nothing. */
    public const string OUTCOME_DOUBLE_FORFEIT = 'double_forfeit';
    /** A draw decided at the round deadline (forfeit rule "draw"). */
    public const string OUTCOME_ADJUDICATED_DRAW = 'adjudicated_draw';
    /** The pairing-bye of an odd number of players. */
    public const string OUTCOME_BYE = 'bye';
    /** A Swiss player who said they will be away this round. */
    public const string OUTCOME_ABSENCE_BYE = 'absence_bye';
    /** The game was aborted; the organiser decides what happens (replay or a result). */
    public const string OUTCOME_ABORTED = 'aborted';

    public function __construct(
        public readonly int $id,
        public readonly int $tournamentId,
        public readonly int $round,
        public readonly int $division,
        public readonly int $board,
        public readonly int $matchNumber,
        public readonly int $gameNumber,
        public readonly bool $isArmageddon,
        public readonly int $whiteId,
        public readonly ?int $blackId,
        public readonly ?int $gameId,
        public readonly string $state,
        public readonly string $outcome,
        public readonly int $whiteHalves,
        public readonly int $blackHalves,
        public readonly ?int $deadlineAt,
    ) {
    }

    /******************
     * PAIRING: A BYE *
     ******************/

    /**
     * True when the board has no Black player: a bye.
     */
    public function isBye(): bool
    {
        return $this->blackId === null;
    }

    /********************
     * PAIRING: DECIDED *
     ********************/

    /**
     * True once the board has its outcome.
     */
    public function isDone(): bool
    {
        return $this->state === Pairing::STATE_DONE;
    }

    /**********************************
     * PAIRING: COUNTS FOR THE SCORES *
     **********************************/

    /** Counts for scores and tie-breaks: done, not voided, and not an aborted game waiting for the organiser. */
    public function counts(): bool
    {
        return $this->state === self::STATE_DONE && $this->outcome !== self::OUTCOME_ABORTED;
    }

    /************************************
     * PAIRING: WAITS FOR THE ORGANISER *
     ************************************/

    /** Needs the organiser: an aborted game (replay it or give a result). */
    public function needsOrganiser(): bool
    {
        return $this->state === self::STATE_DONE && $this->outcome === self::OUTCOME_ABORTED;
    }

    /**************************
     * PAIRING: REALLY PLAYED *
     **************************/

    /** A game was really played to a result on the board (not a forfeit, bye or adjudication). */
    public function wasPlayed(): bool
    {
        return $this->counts() && in_array($this->outcome, [self::OUTCOME_WHITE_WON, self::OUTCOME_BLACK_WON, self::OUTCOME_DRAW], true);
    }

    /***********************************
     * PAIRING: A PLAYER OF THIS BOARD *
     ***********************************/

    /**
     * True when the player is White or Black on this board.
     */
    public function involves(int $userId): bool
    {
        return $this->whiteId === $userId || $this->blackId === $userId;
    }

    /*************************************
     * PAIRING: THE OPPONENT OF A PLAYER *
     *************************************/

    /**
     * The other player of the board, or null for a bye (or someone not on it).
     */
    public function opponentOf(int $userId): ?int
    {
        return $this->whiteId === $userId ? $this->blackId : $this->whiteId;
    }

    /************************************
     * PAIRING: HALF POINTS OF A PLAYER *
     ************************************/

    /** The half points a player got from this board. */
    public function halvesOf(int $userId): int
    {
        return $this->whiteId === $userId ? $this->whiteHalves : $this->blackHalves;
    }

    /*******************************
     * PAIRING: COLOUR OF A PLAYER *
     *******************************/

    /** The colour a player had: "w", "b", or "" for a bye. */
    public function colourOf(int $userId): string
    {
        if ($this->isBye()) {
            return '';
        }

        return $this->whiteId === $userId ? 'w' : 'b';
    }

    /******************************
     * PAIRING: THE SCORE AS TEXT *
     ******************************/

    /** "1-0", "0-1", "½-½", "+/-" (forfeit), "0-0", or "" while not decided. */
    public function scoreText(): string
    {
        if ($this->state !== self::STATE_DONE) {
            return '';
        }
        return match ($this->outcome) {
            self::OUTCOME_WHITE_WON => '1-0',
            self::OUTCOME_BLACK_WON => '0-1',
            self::OUTCOME_DRAW, self::OUTCOME_ADJUDICATED_DRAW => '½-½',
            self::OUTCOME_WHITE_FORFEIT_WIN => '+/-',
            self::OUTCOME_BLACK_FORFEIT_WIN => '-/+',
            self::OUTCOME_DOUBLE_FORFEIT => '0-0',
            default => self::halvesText($this->whiteHalves),
        };
    }

    /********************************
     * PAIRING: HALF POINTS AS TEXT *
     ********************************/

    /** Half points as text: 3 -> "1½". */
    public static function halvesText(int $halves): string
    {
        $whole = intdiv($halves, 2);
        if ($halves % 2 === 0) {
            return (string) $whole;
        }

        return ($whole === 0 ? '' : (string) $whole) . '½';
    }
}
