<?php

/******************************************
 * CHESS CLOCK ARITHMETIC FOR TIMED GAMES *
 ******************************************/

declare(strict_types=1);

namespace PhpChess\Domain\Play;

/**
 * Called by Games for every move and clock reading in a timed game, and by
 * the ChallengeController for the clock on the game page. The
 * server owns the clock; the browser only shows what the server says. All
 * times are milliseconds. Plain arithmetic, no database.
 *
 * When a move is saved, the opponent's turn begins, but their page learns
 * of the move only at its next poll. That wait is not thinking time, so
 * their clock starts when their page first receives the move (the
 * "delivery"), and at the latest MAX_DELIVERY_WAIT_MS after the move was
 * saved, so a page that never asks cannot stop the clock. Every move is
 * also given back up to LAG_ALLOWANCE_MS for the time it took to reach the
 * server:
 *
 *   effective start = the earlier of (delivery, saved + 2 s)
 *   time used       = now - effective start - up to 300 ms
 *   time left       = time left before - time used (+ increment after a move)
 */
final class TimedClock
{
    /** The longest wait for the move to reach the opponent's page that does not count. */
    public const int MAX_DELIVERY_WAIT_MS = 2000;

    /** The most time per move given back for the network. */
    public const int LAG_ALLOWANCE_MS = 300;

    /**************************************
     * TIMED CLOCK: WHEN THE TURN STARTED *
     **************************************/

    /**
     * The moment the player's clock started running for this turn: when
     * their page received the opponent's move ($deliveredMs, null when not
     * yet), but never later than the wait allows after the move was saved.
     */
    public static function effectiveStart(int $turnSavedMs, ?int $deliveredMs): int
    {
        $latestStart = $turnSavedMs + self::MAX_DELIVERY_WAIT_MS;
        if ($deliveredMs === null) {
            return $latestStart;
        }

        return min(max($deliveredMs, $turnSavedMs), $latestStart);
    }

    /************************************
     * TIMED CLOCK: TIME USED THIS TURN *
     ************************************/

    /** The thinking time used so far in this turn, after the network allowance. */
    public static function timeUsed(int $turnSavedMs, ?int $deliveredMs, int $nowMs): int
    {
        $elapsed = $nowMs - self::effectiveStart($turnSavedMs, $deliveredMs);

        return max(0, $elapsed - self::LAG_ALLOWANCE_MS);
    }

    /******************************
     * TIMED CLOCK: TIME LEFT NOW *
     ******************************/

    /** The time left on the running clock now; below zero means the flag has fallen. */
    public static function timeLeftNow(int $timeLeftAtTurnStart, int $turnSavedMs, ?int $deliveredMs, int $nowMs): int
    {
        return $timeLeftAtTurnStart - self::timeUsed($turnSavedMs, $deliveredMs, $nowMs);
    }

    /***************************************
     * TIMED CLOCK: TIME LEFT AFTER A MOVE *
     ***************************************/

    /** The time left after a move: what was left, minus the time used, plus the increment. */
    public static function timeLeftAfterMove(int $timeLeftAtTurnStart, int $timeUsed, int $incrementMs): int
    {
        return $timeLeftAtTurnStart - $timeUsed + $incrementMs;
    }

    /************************************************
     * TIMED CLOCK: LATEST MOMENT THE FLAG CAN FALL *
     ************************************************/

    /**
     * The latest moment the flag can fall in this turn, for the clock job:
     * the player received the move as late as possible and used every
     * allowance.
     */
    public static function latestFlagMs(int $timeLeftAtTurnStart, int $turnSavedMs): int
    {
        return $turnSavedMs + self::MAX_DELIVERY_WAIT_MS + self::LAG_ALLOWANCE_MS + max(0, $timeLeftAtTurnStart);
    }
}
