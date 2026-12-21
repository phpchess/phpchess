<?php

/****************************************************
 * DAYS-PER-MOVE DEADLINES FOR CORRESPONDENCE GAMES *
 ****************************************************/

declare(strict_types=1);

namespace PhpChess\Domain\Play;

/**
 * Called by Games, Challenges, Vacations and the admin's play settings. A
 * correspondence game has one deadline at a time: the moment by which the
 * player to move must have moved, which is the last move (or the start)
 * plus the days per move. Each vacation day of the player to move that
 * falls inside that time pushes the deadline one day later. Plain
 * arithmetic, no database.
 */
final class Clocks
{
    public const int SECONDS_PER_DAY = 86400;

    /** The highest days per move an admin may allow. */
    public const int HIGHEST_ALLOWED_DAYS = 31;

    /** The default for the admin's maximum days per move. */
    public const int DEFAULT_MAX_DAYS = 30;

    /******************************
     * CLOCKS: DEADLINE OF A TURN *
     ******************************/

    /**
     * The deadline for the player to move, in Unix seconds: the start of
     * the turn (the last move, or the start of the game) plus the days per
     * move, one day later for each of the mover's vacation days
     * ("YYYY-MM-DD") on the way.
     *
     * @param list<string> $vacationDays (PHPStan strict code check)
     */
    public static function deadline(int $turnStartedAt, int $daysPerMove, array $vacationDays): int
    {
        $deadline = $turnStartedAt + $daysPerMove * self::SECONDS_PER_DAY;
        $vacation = array_flip($vacationDays);

        // Walk the days from the start of the turn to the deadline; each
        // vacation day on the way moves the deadline (and so the end of the
        // walk) one day further.
        $day = gmdate('Y-m-d', $turnStartedAt);
        while (strtotime($day . ' 00:00:00 UTC') <= $deadline) {
            if (isset($vacation[$day])) {
                $deadline += self::SECONDS_PER_DAY;
            }
            $day = gmdate('Y-m-d', (int) strtotime($day . ' 00:00:00 UTC') + self::SECONDS_PER_DAY);
        }

        return $deadline;
    }

    /***************************************
     * CLOCKS: KEEP DAYS PER MOVE IN RANGE *
     ***************************************/

    /**
     * Days per move limited to 1 up to the admin's maximum, which itself
     * never goes above HIGHEST_ALLOWED_DAYS.
     */
    public static function limitDays(int $daysPerMove, int $maximumDays): int
    {
        return max(1, min($daysPerMove, max(1, min($maximumDays, self::HIGHEST_ALLOWED_DAYS))));
    }
}
