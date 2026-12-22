<?php

/*********************************
 * ONE GAME AS PGNREADER READ IT *
 *********************************/

declare(strict_types=1);

namespace PhpChess\Domain\Lichess;

use PhpChess\Domain\Chess\Pgn;

/**
 * One game as PgnReader read it: its tags, its start position and its
 * moves, already replayed with our rules, and the comments of the main
 * line. Variations and signs are gone.
 *
 * Used by PgnReader, LearnController, LichessPagesController and
 * StudyRepository.
 */
final class ReadGame
{
    /**
     * @param array<string, string> $tags  tag name => value, as found in the file (PHPStan strict code check)
     * @param string $startFen  the start position (Position::START_FEN for a normal game)
     * @param list<string> $sanMoves  the moves in SAN, all legal (PHPStan strict code check)
     * @param string $result  "1-0", "0-1", "1/2-1/2" or "*"
     * @param array<int, string> $comments  half-moves played => comment (0: before the first move) (PHPStan strict code check)
     */
    public function __construct(
        public readonly array $tags,
        public readonly string $startFen,
        public readonly array $sanMoves,
        public readonly string $result,
        public readonly array $comments = [],
    ) {
    }

    /******************
     * READ GAME: TAG *
     ******************/

    /** The value of a tag, or '' when the game doesn't have it. */
    public function tag(string $name): string
    {
        return $this->tags[$name] ?? '';
    }

    /*****************************
     * READ GAME: WITH ONLY TAGS *
     *****************************/

    /**
     * A copy with only these tags, in the order of the list (the scanner's
     * allowed tags). Tags with an empty value are left out.
     *
     * @param list<string> $allowedNames (PHPStan strict code check)
     */
    public function withOnlyTags(array $allowedNames): self
    {
        $kept = [];
        foreach ($allowedNames as $name) {
            if (($this->tags[$name] ?? '') !== '') {
                $kept[$name] = $this->tags[$name];
            }
        }

        return new self($kept, $this->startFen, $this->sanMoves, $this->result, $this->comments);
    }

    /*********************
     * READ GAME: TO PGN *
     *********************/

    /** The game written out again as clean PGN: allowed tags, moves and comments only. */
    public function toPgn(): string
    {
        // SetUp and FEN are written by Pgn::write from the start position.
        $tags = $this->tags;
        unset($tags['SetUp'], $tags['FEN']);
        $tags['Result'] = $this->result;

        return Pgn::write($tags, $this->startFen, $this->sanMoves, $this->comments);
    }
}
