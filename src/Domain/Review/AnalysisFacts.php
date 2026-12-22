<?php

/**************************************
 * CHECK THE BROWSER'S ANALYSIS FACTS *
 **************************************/

declare(strict_types=1);

namespace PhpChess\Domain\Review;

use PhpChess\Domain\Chess\Move;
use PhpChess\Domain\Chess\MoveGenerator;
use PhpChess\Domain\Chess\Position;

/**
 * Called by ReviewController for every batch the browser sends. Checks the
 * facts the browser's analysis worker sends for one ply before they are
 * stored: nothing from the browser is trusted.
 *
 * One ply's facts, as the worker sends them (the position is the one
 * before the move; scores are from the moving side's point of view):
 *   ply        the ply number, 0 = the game's first move;
 *   book       true when the move was an opening book move (then nothing else is needed);
 *   best       the engine's best move ("g1f3"), or "";
 *   bestCp     its score in centipawns;
 *   bestMate   mate in N moves for the mover (negative: against), or null;
 *   playedCp, playedMate   the same for the move that was played;
 *   good       up to 3 other good moves, within GOOD_MARGIN of the best;
 *   tags       what the worker's detectors saw, from TAGS:
 *              "played:fork" (the played move forks), "best:pin" (the best move pins),
 *              "threat:mate" / "threat:hanging" (the opponent threatens this before the move);
 *   depth      the search depth used (4 to 6, the second pass up to 8);
 *   bestLine, playedLine   the engine's expected line after the best and the played move,
 *              the move first, at most LINE_PLIES moves. Each move is checked here;
 *              a line stops at its first illegal move.
 *
 * clean() keeps only what is legal and known; anything else is dropped,
 * so a broken or forged browser can only lose its own comments.
 *
 * For the PHPStan strict code check, PlyFacts names the shape of one ply's facts:
 * @phpstan-type PlyFacts array{ply: int, depth: int, book: bool, best: string, bestCp: int, bestMate: int|null, playedCp: int, playedMate: int|null, good: list<string>, tags: list<string>, bestLine: list<string>, playedLine: list<string>}
 */
final class AnalysisFacts
{
    /** "Good moves" are at most this many centipawns below the best. */
    public const int GOOD_MARGIN = 50;

    /** The most good moves kept per ply. */
    public const int MAX_GOOD = 3;

    /** Scores are clamped to this, so a forged score can't overflow anything. */
    public const int MAX_CENTIPAWNS = 10000;

    /** The patterns a tag can name. */
    public const array PATTERNS = ['mate', 'fork', 'pin', 'skewer', 'wins_hanging'];

    /** The longest line kept. */
    public const int LINE_PLIES = 6;

    /** The search depths accepted. */
    public const int MIN_DEPTH = 1;
    public const int MAX_DEPTH = 8;

    /** The threats a tag can name. */
    public const array THREATS = ['mate', 'hanging'];

    /*****************************************
     * ANALYSIS FACTS: CHECK ONE PLY'S FACTS *
     *****************************************/

    /**
     * One ply's facts, checked, or null when they don't belong to this ply.
     *
     * @param array<mixed> $raw  what the browser sent for the ply (PHPStan strict code check)
     * @return PlyFacts|null (PHPStan strict code check)
     */
    public static function clean(array $raw, int $ply, Position $before, Move $played): ?array
    {
        if (($raw['ply'] ?? null) !== $ply) {
            return null;
        }
        $facts = [
            'ply' => $ply, 'depth' => self::depth($raw['depth'] ?? null), 'book' => ($raw['book'] ?? false) === true,
            'best' => '', 'bestCp' => 0, 'bestMate' => null, 'playedCp' => 0, 'playedMate' => null,
            'good' => [], 'tags' => [], 'bestLine' => [], 'playedLine' => [],
        ];
        if ($facts['book']) {
            return $facts;
        }

        $best = self::legalUci($before, $raw['best'] ?? null);
        if ($best === null) {
            // Without a best move there is nothing to compare: keep the ply, without comments.
            return $facts;
        }
        $facts['best'] = $best;
        $facts['bestCp'] = self::centipawns($raw['bestCp'] ?? 0);
        $facts['bestMate'] = self::mate($raw['bestMate'] ?? null);
        $facts['playedCp'] = min(self::centipawns($raw['playedCp'] ?? 0), $facts['bestCp']);
        $facts['playedMate'] = self::mate($raw['playedMate'] ?? null);
        if ($best === $played->toUci()) {
            $facts['playedCp'] = $facts['bestCp'];
            $facts['playedMate'] = $facts['bestMate'];
        }

        $good = is_array($raw['good'] ?? null) ? $raw['good'] : [];
        foreach ($good as $uci) {
            $legal = self::legalUci($before, $uci);
            if ($legal !== null && !in_array($legal, $facts['good'], true) && count($facts['good']) < self::MAX_GOOD) {
                $facts['good'][] = $legal;
            }
        }

        $tags = is_array($raw['tags'] ?? null) ? $raw['tags'] : [];
        foreach ($tags as $tag) {
            if (is_string($tag) && in_array($tag, self::allTags(), true) && !in_array($tag, $facts['tags'], true)) {
                $facts['tags'][] = $tag;
            }
        }

        $facts['bestLine'] = self::legalLine($before, $raw['bestLine'] ?? null, $best);
        $facts['playedLine'] = self::legalLine($before, $raw['playedLine'] ?? null, $played->toUci());

        return $facts;
    }

    /***********************************
     * ANALYSIS FACTS: EVERY KNOWN TAG *
     ***********************************/

    /**
     * Every tag the worker may send.
     *
     * @return list<string> (PHPStan strict code check)
     */
    public static function allTags(): array
    {
        $tags = [];
        foreach (self::PATTERNS as $pattern) {
            $tags[] = 'played:' . $pattern;
            $tags[] = 'best:' . $pattern;
        }
        foreach (self::THREATS as $threat) {
            $tags[] = 'threat:' . $threat;
        }

        return $tags;
    }

    /**************************************
     * ANALYSIS FACTS: WHAT THE MOVE COST *
     **************************************/

    /**
     * How much worse the played move was than the best, in centipawns (0 or more).
     * A mate counts as MAX_CENTIPAWNS, a little less for every move it takes.
     *
     * @param array{bestCp: int, bestMate: int|null, playedCp: int, playedMate: int|null} $facts (PHPStan strict code check)
     */
    public static function loss(array $facts): int
    {
        return max(0, self::value($facts['bestCp'], $facts['bestMate']) - self::value($facts['playedCp'], $facts['playedMate']));
    }

    /***************************
     * ANALYSIS FACTS: HELPERS *
     ***************************/

    private static function value(int $centipawns, ?int $mate): int
    {
        if ($mate === null) {
            return $centipawns;
        }

        return $mate > 0 ? self::MAX_CENTIPAWNS - 10 * $mate : -self::MAX_CENTIPAWNS - 10 * $mate;
    }

    /** The move as UCI text when it is legal in the position, else null. */
    private static function legalUci(Position $position, mixed $uci): ?string
    {
        if (!is_string($uci)) {
            return null;
        }
        $move = Move::fromUci($uci);
        if ($move === null) {
            return null;
        }
        $legal = MoveGenerator::findLegal($position, $move);

        return $legal?->toUci();
    }

    /**
     * A line of moves as sent, checked move by move: it must start with $first,
     * and it stops at the first move that is not legal.
     *
     * @return list<string> (PHPStan strict code check)
     */
    private static function legalLine(Position $position, mixed $line, string $first): array
    {
        if (!is_array($line) || ($line[0] ?? null) !== $first) {
            return [];
        }
        $legalLine = [];
        foreach (array_slice($line, 0, self::LINE_PLIES) as $uci) {
            $move = is_string($uci) ? Move::fromUci($uci) : null;
            $legal = $move === null ? null : MoveGenerator::findLegal($position, $move);
            if ($legal === null) {
                break;
            }
            $legalLine[] = $legal->toUci();
            $position = $position->play($legal);
        }

        return $legalLine;
    }

    private static function depth(mixed $value): int
    {
        return is_int($value) ? max(self::MIN_DEPTH, min(self::MAX_DEPTH, $value)) : self::MIN_DEPTH;
    }

    private static function centipawns(mixed $value): int
    {
        return is_int($value) ? max(-self::MAX_CENTIPAWNS, min(self::MAX_CENTIPAWNS, $value)) : 0;
    }

    private static function mate(mixed $value): ?int
    {
        return is_int($value) && $value !== 0 && abs($value) < 100 ? $value : null;
    }
}
