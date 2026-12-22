<?php

/*****************************
 * ONE LINE OF THE STANDINGS *
 *****************************/

declare(strict_types=1);

namespace PhpChess\Domain\Tournament;

/**
 * Made by TieBreaks::standings() and shown in the standings table. One
 * player's line: their points (in half points), each tie-break value (in
 * points), the games they played and their rank.
 */
final class StandingRow
{
    /**
     * @param array<string, float> $tieBreaks (PHPStan strict code check)
     */
    public function __construct(
        public readonly TournamentPlayer $player,
        public readonly int $halves,
        public readonly array $tieBreaks,
        public readonly int $gamesPlayed,
        public readonly int $rank = 0,
    ) {
    }

    /*******************************************
     * STANDING ROW: THE SAME LINE WITH A RANK *
     *******************************************/

    /**
     * The same line with its rank filled in; the line itself stays as it was.
     */
    public function withRank(int $rank): self
    {
        return new self($this->player, $this->halves, $this->tieBreaks, $this->gamesPlayed, $rank);
    }

    /*******************************************
     * STANDING ROW: A TIE-BREAK VALUE AS TEXT *
     *******************************************/

    /** A tie-break value as text: 7.5 -> "7½", 7.25 -> "7.25". */
    public static function valueText(float $value): string
    {
        if (fmod($value * 2, 1.0) === 0.0) {
            return Pairing::halvesText((int) round($value * 2));
        }

        return number_format($value, 2);
    }
}
