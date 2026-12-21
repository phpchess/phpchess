<?php

/***********************************
 * ONE TIME CONTROL FOR TIMED PLAY *
 ***********************************/

declare(strict_types=1);

namespace PhpChess\Domain\Play;

/**
 * Called by Games, Ratings, tournaments, the challenge pages and the
 * admin's play settings. A time control is base minutes plus seconds added
 * per move, written as text "minutes+seconds" ("5+3"); that text is what
 * the games and challenges tables store. Players choose from a fixed list,
 * and the admin's floor hides the faster ones: with the floor at 10+0, 5+3
 * cannot be chosen.
 *
 * The rating category (speed) comes from the estimated length of a 40-move
 * game for one player, base + 40 × increment:
 *   below 8 minutes   blitz
 *   below 25 minutes  rapid
 *   25 and more       classical
 */
final class TimeControl
{
    /** Every time control a player can choose, fastest first. */
    public const array ALL = ['5+3', '10+0', '10+5', '15+10', '30+0', '30+20', '120+40'];

    /** The two floors the admin can choose. */
    public const array FLOORS = ['5+3', '10+0'];

    public const string DEFAULT_FLOOR = '5+3';

    // The rating categories (speeds) of timed games.
    public const string SPEED_BLITZ = 'blitz';
    public const string SPEED_RAPID = 'rapid';
    public const string SPEED_CLASSICAL = 'classical';

    private function __construct(
        public readonly int $baseMinutes,
        public readonly int $incrementSeconds,
    ) {
    }

    /************************************
     * TIME CONTROL: READ ONE FROM TEXT *
     ************************************/

    /** Reads "5+3"; null when the text is not one of the time controls in ALL. */
    public static function fromText(string $text): ?self
    {
        if (!in_array($text, self::ALL, true)) {
            return null;
        }
        [$minutes, $seconds] = explode('+', $text);

        return new self((int) $minutes, (int) $seconds);
    }

    /*************************
     * TIME CONTROL: AS TEXT *
     *************************/

    /** The time control as text, "5+3". */
    public function text(): string
    {
        return $this->baseMinutes . '+' . $this->incrementSeconds;
    }

    /*******************************************
     * TIME CONTROL: BASE TIME IN MILLISECONDS *
     *******************************************/

    /** The base time for each player, in milliseconds. */
    public function baseMs(): int
    {
        return $this->baseMinutes * 60_000;
    }

    /*******************************************
     * TIME CONTROL: INCREMENT IN MILLISECONDS *
     *******************************************/

    /** The time added after each move, in milliseconds. */
    public function incrementMs(): int
    {
        return $this->incrementSeconds * 1000;
    }

    /********************************************
     * TIME CONTROL: ESTIMATED LENGTH OF A GAME *
     ********************************************/

    /** The estimated length of a 40-move game for one player, in seconds. */
    public function estimatedSeconds(): int
    {
        return $this->baseMinutes * 60 + 40 * $this->incrementSeconds;
    }

    /*********************************
     * TIME CONTROL: RATING CATEGORY *
     *********************************/

    /** The rating category of games with this time control: blitz, rapid or classical. */
    public function speed(): string
    {
        $minutes = $this->estimatedSeconds() / 60;
        if ($minutes < 8) {
            return self::SPEED_BLITZ;
        }
        if ($minutes < 25) {
            return self::SPEED_RAPID;
        }

        return self::SPEED_CLASSICAL;
    }

    /*************************************************
     * TIME CONTROL: CHOICES ABOVE THE ADMIN'S FLOOR *
     *************************************************/

    /**
     * The time controls allowed with the admin's floor: those at least as
     * long as the floor. An unknown floor counts as the default.
     *
     * @return list<string> (PHPStan strict code check)
     */
    public static function allowed(string $floor): array
    {
        $floorControl = self::fromText(in_array($floor, self::FLOORS, true) ? $floor : self::DEFAULT_FLOOR) ?? new self(5, 3);
        $allowed = [];
        foreach (self::ALL as $text) {
            $control = self::fromText($text);
            if ($control !== null && $control->estimatedSeconds() >= $floorControl->estimatedSeconds()) {
                $allowed[] = $text;
            }
        }

        return $allowed;
    }
}
