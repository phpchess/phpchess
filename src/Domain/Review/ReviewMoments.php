<?php

declare(strict_types=1);

namespace PhpChess\Domain\Review;

use PhpChess\Domain\Chess\Move;
use PhpChess\Domain\Chess\Position;

/**
 * Picks the teachable moments of a game for one player (Tutor-3, A139, A140).
 *
 * Step 1, candidates. On each of the player's moves, checked with Detectors:
 *   found    the player played a mate, fork, pin, skewer or took a hanging piece (O);
 *   answered the opponent threatened mate or a piece, and the move dealt with it (T);
 *   threat   the opponent threatened it, and the move did not deal with it (T);
 *   missed   a good move had one of those patterns, the played move did not,
 *            and the played move was clearly weaker (O);
 *   safety   the move left one of the player's own pieces hanging (S);
 *   plan     countable plan facts (P): leaving the opening book, development
 *            and castling by move 10, the king walking forward in the endgame.
 *
 * Step 2, episodes. The same kind of candidate on the player's next move
 * again is the same episode: only the first is kept ("mate in one was
 * possible" is said once, not six times).
 *
 * Step 3, choice. One moment per phase (opening, development, middle game,
 * endgame); a found one beats a missed one. Then the biggest swing, if it is
 * not chosen yet. At most MAX_MOMENTS, never the same kind twice, in game order.
 */
final class ReviewMoments
{
    public const int MAX_MOMENTS = 5;

    /** A played move this much weaker than the best counts as "clearly weaker" (centipawns). */
    public const int MISSED_LOSS = 100;

    /** A threat that cost this much was not dealt with. */
    public const int THREAT_LOSS = 150;

    /** A threat dealt with costs at most this much. */
    public const int ANSWERED_LOSS = 50;

    /** The opening phase lasts this many plies after the book ends (5 moves, A140). */
    public const int PLIES_AFTER_BOOK = 10;

    /** The development phase ends after this move (A140). */
    public const int DEVELOPMENT_UNTIL_MOVE = 12;

    public const array PHASES = ['opening', 'development', 'middle', 'endgame'];

    /** Some kinds teach more than others: a found pattern first. */
    private const array WEIGHTS = ['found' => 5, 'answered' => 4, 'threat' => 4, 'missed' => 3, 'safety' => 3, 'plan' => 1];

    /**
     * The moments, in game order.
     *
     * @param list<array{ply: int, book: bool, best: string, bestCp: int, bestMate: int|null, playedCp: int, playedMate: int|null, good: list<string>, tags: list<string>}> $facts  one per ply
     * @param array<string, mixed> $bookLines  the opening book's "lines" (book.json), or []
     * @return list<array{ply: int, phase: string, verdict: string, pattern: string, move: string, squares: list<int>, loss: int, value: int}>
     */
    public static function pick(GameLine $line, array $facts, string $colour, array $bookLines): array
    {
        $bookExit = self::bookExitPly($line, $bookLines);
        $candidates = self::candidates($line, $facts, $colour, $bookExit);

        $chosen = [];
        $usedKeys = [];
        foreach (self::PHASES as $phase) {
            $inPhase = array_filter($candidates, fn (array $moment): bool => $moment['phase'] === $phase && !in_array(self::keyOf($moment), $usedKeys, true));
            $best = self::strongest($inPhase);
            if ($best !== null) {
                $chosen[] = $best;
                $usedKeys[] = self::keyOf($best);
            }
        }

        // The biggest swing, when it is not one of the moments yet.
        $swings = array_filter($candidates, fn (array $moment): bool => $moment['loss'] >= self::MISSED_LOSS && !in_array(self::keyOf($moment), $usedKeys, true));
        usort($swings, fn (array $first, array $second): int => $second['loss'] <=> $first['loss']);
        if ($swings !== []) {
            $chosen[] = $swings[0];
        }

        usort($chosen, fn (array $first, array $second): int => $first['ply'] <=> $second['ply']);

        return array_slice($chosen, 0, self::MAX_MOMENTS);
    }

    /**
     * The first ply that is not in the opening book (0 from a set position or without a book).
     *
     * @param array<string, mixed> $bookLines
     */
    public static function bookExitPly(GameLine $line, array $bookLines): int
    {
        if ($bookLines === [] || $line->startFen !== Position::START_FEN) {
            return 0;
        }
        $played = [];
        foreach ($line->moves as $ply => $move) {
            $continuations = $bookLines[implode(' ', $played)] ?? [];
            $inBook = false;
            foreach (is_array($continuations) ? $continuations : [] as $entry) {
                if (is_array($entry) && ($entry[0] ?? null) === $move->toUci()) {
                    $inBook = true;
                }
            }
            if (!$inBook) {
                return $ply;
            }
            $played[] = $move->toUci();
        }

        return $line->plyCount();
    }

    /** The phase of a ply (A140). */
    public static function phaseOf(GameLine $line, int $ply, int $bookExit): string
    {
        $position = $line->positions[$ply];
        if ($ply < $bookExit + self::PLIES_AFTER_BOOK) {
            return 'opening';
        }
        if (Detectors::isEndgame($position)) {
            return 'endgame';
        }

        return $position->fullmoveNumber <= self::DEVELOPMENT_UNTIL_MOVE ? 'development' : 'middle';
    }

    // ===== Step 1: candidates =====

    /**
     * The candidates after step 2 (episodes), in game order; public for the tests.
     *
     * @param list<array{ply: int, book: bool, best: string, bestCp: int, bestMate: int|null, playedCp: int, playedMate: int|null, good: list<string>, tags: list<string>}> $facts
     * @return list<array{ply: int, phase: string, verdict: string, pattern: string, move: string, squares: list<int>, loss: int, value: int}>
     */
    public static function candidates(GameLine $line, array $facts, string $colour, int $bookExit): array
    {
        return self::withoutRepeats(self::collect($line, $facts, $colour, $bookExit));
    }

    /**
     * @param list<array{ply: int, book: bool, best: string, bestCp: int, bestMate: int|null, playedCp: int, playedMate: int|null, good: list<string>, tags: list<string>}> $facts
     * @return list<array{ply: int, phase: string, verdict: string, pattern: string, move: string, squares: list<int>, loss: int, value: int}>
     */
    private static function collect(GameLine $line, array $facts, string $colour, int $bookExit): array
    {
        $candidates = [];
        $developmentDone = false;
        $kingWalkDone = false;
        foreach ($facts as $ply => $fact) {
            if ($ply >= $line->plyCount() || $line->moverOf($ply) !== $colour) {
                continue;
            }
            $before = $line->positions[$ply];
            $played = $line->moves[$ply];
            $loss = AnalysisFacts::loss($fact);
            // One candidate; "int ...$squares" takes any number of squares to mark (0, 1 or more).
            $add = function (string $verdict, string $pattern, string $move, int ...$squares) use (&$candidates, $line, $ply, $bookExit, $loss): void {
                $candidates[] = [
                    'ply' => $ply, 'phase' => self::phaseOf($line, $ply, $bookExit), 'verdict' => $verdict, 'pattern' => $pattern,
                    'move' => $move, 'squares' => array_values($squares), 'loss' => $verdict === 'found' || $verdict === 'answered' || $verdict === 'plan' ? 0 : $loss,
                    'value' => self::WEIGHTS[$verdict] * 100 + intdiv(min($loss, 900), 10),
                ];
            };

            // P: leaving the opening book.
            if ($ply === $bookExit && $bookExit > 0) {
                $add('plan', 'book_exit', $played->toUci(), $played->to);
            }

            // O: a pattern the player found, or one a good move had.
            $foundPattern = self::firstPattern($before, $played, $fact['tags'], 'played:');
            if ($foundPattern !== null) {
                $add('found', $foundPattern['kind'], $played->toUci(), ...$foundPattern['squares']);
            } elseif ($fact['best'] !== '' && $loss >= self::MISSED_LOSS) {
                $bestMove = Move::fromUci($fact['best']);
                $missed = $bestMove === null ? null : self::firstPattern($before, $bestMove, $fact['tags'], 'best:');
                if ($missed !== null) {
                    $add('missed', $missed['kind'], $fact['best'], ...$missed['squares']);
                }
            }

            // T: what the opponent's last move threatened.
            $threat = self::threatBefore($before, $colour, $fact['tags']);
            if ($threat !== null) {
                if ($loss <= self::ANSWERED_LOSS) {
                    $add('answered', $threat['kind'], $played->toUci(), ...$threat['squares']);
                } elseif ($loss >= self::THREAT_LOSS) {
                    $add('threat', $threat['kind'], $threat['move'], ...$threat['squares']);
                }
            }

            // S: a piece of the player's own left hanging by this move.
            if ($loss >= self::THREAT_LOSS && $threat === null) {
                $hangingBefore = Detectors::hangingPieces($before, $colour);
                $newlyHanging = array_diff(Detectors::hangingPieces($line->after($ply), $colour), $hangingBefore, [$played->from]);
                if ($newlyHanging !== []) {
                    $add('safety', 'hanging', $played->toUci(), array_values($newlyHanging)[0]);
                }
            }

            // P: development and castling, counted once at move 10.
            if (!$developmentDone && $before->fullmoveNumber >= 10 && $line->startFen === Position::START_FEN) {
                $developmentDone = true;
                $after = $line->after($ply);
                if (self::minorPiecesOut($after, $colour) === 4 && self::hasCastled($after, $colour)) {
                    $add('plan', 'development', $played->toUci());
                }
            }

            // P: the king walking towards the centre in the endgame.
            if (!$kingWalkDone && Detectors::isEndgame($before) && strtolower($before->board[$played->from]) === 'k'
                && self::distanceToCentre($played->to) < self::distanceToCentre($played->from) && $loss <= self::ANSWERED_LOSS) {
                $kingWalkDone = true;
                $add('plan', 'king_walk', $played->toUci(), $played->to);
            }
        }

        return $candidates;
    }

    /**
     * The first pattern a tag claims for the move that Detectors confirms, or null.
     *
     * @param list<string> $tags
     * @return array{kind: string, squares: list<int>}|null
     */
    private static function firstPattern(Position $before, Move $move, array $tags, string $prefix): ?array
    {
        $claimed = [];
        foreach ($tags as $tag) {
            if (str_starts_with($tag, $prefix)) {
                $claimed[] = substr($tag, strlen($prefix));
            }
        }
        if ($claimed === []) {
            return null;
        }
        foreach (Detectors::patternsOf($before, $move) as $pattern) {
            if (in_array($pattern['kind'], $claimed, true)) {
                return $pattern;
            }
        }

        return null;
    }

    /**
     * The threat against the player before their move, confirmed, or null:
     * ['kind' => 'mate_threat'|'hanging', 'move' => the threatening move or '', 'squares' => [...]].
     *
     * @param list<string> $tags
     * @return array{kind: string, move: string, squares: list<int>}|null
     */
    private static function threatBefore(Position $before, string $colour, array $tags): ?array
    {
        $opponent = Position::opposite($colour);
        if (in_array('threat:mate', $tags, true)) {
            $mating = Detectors::mateThreat($before, $opponent);
            if ($mating !== null) {
                return ['kind' => 'mate_threat', 'move' => $mating->toUci(), 'squares' => [$before->kingSquare($colour)]];
            }
        }
        if (in_array('threat:hanging', $tags, true)) {
            $hanging = Detectors::hangingPieces($before, $colour);
            if ($hanging !== []) {
                $attackers = Detectors::attackersOf($before, $hanging[0], $opponent);
                $move = $attackers === [] ? '' : Move::squareName($attackers[0]) . Move::squareName($hanging[0]);

                return ['kind' => 'hanging', 'move' => $move, 'squares' => [$hanging[0]]];
            }
        }

        return null;
    }

    // ===== Step 2: episodes =====

    /**
     * Drops a candidate when the same kind came on the player's previous move.
     *
     * @param list<array{ply: int, phase: string, verdict: string, pattern: string, move: string, squares: list<int>, loss: int, value: int}> $candidates
     * @return list<array{ply: int, phase: string, verdict: string, pattern: string, move: string, squares: list<int>, loss: int, value: int}>
     */
    private static function withoutRepeats(array $candidates): array
    {
        $lastPlyOf = [];
        $kept = [];
        foreach ($candidates as $moment) {
            $key = self::keyOf($moment);
            $isRepeat = isset($lastPlyOf[$key]) && $moment['ply'] - $lastPlyOf[$key] <= 2;
            $lastPlyOf[$key] = $moment['ply'];
            if (!$isRepeat) {
                $kept[] = $moment;
            }
        }

        return $kept;
    }

    // ===== Step 3: choice =====

    /**
     * The strongest candidate: a found one if there is any, else the highest value.
     *
     * @param array<array{ply: int, phase: string, verdict: string, pattern: string, move: string, squares: list<int>, loss: int, value: int}> $candidates
     * @return array{ply: int, phase: string, verdict: string, pattern: string, move: string, squares: list<int>, loss: int, value: int}|null
     */
    private static function strongest(array $candidates): ?array
    {
        $best = null;
        foreach ($candidates as $moment) {
            if ($best === null || $moment['value'] > $best['value']) {
                $best = $moment;
            }
        }

        return $best;
    }

    /** @param array{verdict: string, pattern: string} $moment */
    private static function keyOf(array $moment): string
    {
        return $moment['verdict'] . ':' . $moment['pattern'];
    }

    // ===== Plan facts =====

    /** How many of the side's four knights and bishops have left their starting squares. */
    public static function minorPiecesOut(Position $position, string $colour): int
    {
        $homes = $colour === Position::WHITE ? [1 => 'N', 2 => 'B', 5 => 'B', 6 => 'N'] : [57 => 'n', 58 => 'b', 61 => 'b', 62 => 'n'];
        $out = 0;
        foreach ($homes as $square => $piece) {
            if ($position->board[$square] !== $piece) {
                $out++;
            }
        }

        return $out;
    }

    /** True when the king stands on a castled square (g1/c1, g8/c8) and its rook moved next to it. */
    public static function hasCastled(Position $position, string $colour): bool
    {
        $king = $position->kingSquare($colour);
        $rook = $colour === Position::WHITE ? 'R' : 'r';
        $homeRank = $colour === Position::WHITE ? 0 : 56;

        return ($king === $homeRank + 6 && $position->board[$homeRank + 5] === $rook)
            || ($king === $homeRank + 2 && $position->board[$homeRank + 3] === $rook);
    }

    private static function distanceToCentre(int $square): int
    {
        $file = $square % 8;
        $rank = intdiv($square, 8);

        return max(abs(2 * $file - 7), abs(2 * $rank - 7));
    }
}
