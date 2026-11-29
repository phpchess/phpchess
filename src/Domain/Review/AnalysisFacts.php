<?php

declare(strict_types=1);

namespace PhpChess\Domain\Review;

use PhpChess\Domain\Chess\Move;
use PhpChess\Domain\Chess\MoveGenerator;
use PhpChess\Domain\Chess\Position;

/**
 * The facts the browser's analysis worker sends for one ply (Tutor-3, A138),
 * checked before they are stored (K1: nothing from the browser is trusted).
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
 *              "threat:mate" / "threat:hanging" (the opponent threatens this before the move).
 *
 * clean() keeps only what is legal and known; anything else is dropped,
 * so a broken or forged browser can only lose its own comments.
 */
final class AnalysisFacts
{
    /** "Good moves" are at most this many centipawns below the best (A138). */
    public const int GOOD_MARGIN = 50;

    /** The most good moves kept per ply. */
    public const int MAX_GOOD = 3;

    /** Scores are clamped to this, so a forged score can't overflow anything. */
    public const int MAX_CENTIPAWNS = 10000;

    /** The patterns a tag can name (A139). */
    public const array PATTERNS = ['mate', 'fork', 'pin', 'skewer', 'wins_hanging'];

    /** The threats a tag can name. */
    public const array THREATS = ['mate', 'hanging'];

    /**
     * One ply's facts, checked, or null when they don't belong to this ply.
     *
     * @param array<mixed> $raw  what the browser sent for the ply
     * @return array{ply: int, book: bool, best: string, bestCp: int, bestMate: int|null, playedCp: int, playedMate: int|null, good: list<string>, tags: list<string>}|null
     */
    public static function clean(array $raw, int $ply, Position $before, Move $played): ?array
    {
        if (($raw['ply'] ?? null) !== $ply) {
            return null;
        }
        $facts = [
            'ply' => $ply, 'book' => ($raw['book'] ?? false) === true,
            'best' => '', 'bestCp' => 0, 'bestMate' => null, 'playedCp' => 0, 'playedMate' => null,
            'good' => [], 'tags' => [],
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

        return $facts;
    }

    /**
     * Every tag the worker may send.
     *
     * @return list<string>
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

    /**
     * How much worse the played move was than the best, in centipawns (0 or more).
     * A mate counts as MAX_CENTIPAWNS, a little less for every move it takes.
     *
     * @param array{bestCp: int, bestMate: int|null, playedCp: int, playedMate: int|null} $facts
     */
    public static function loss(array $facts): int
    {
        return max(0, self::value($facts['bestCp'], $facts['bestMate']) - self::value($facts['playedCp'], $facts['playedMate']));
    }

    // ===== Helpers =====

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

    private static function centipawns(mixed $value): int
    {
        return is_int($value) ? max(-self::MAX_CENTIPAWNS, min(self::MAX_CENTIPAWNS, $value)) : 0;
    }

    private static function mate(mixed $value): ?int
    {
        return is_int($value) && $value !== 0 && abs($value) < 100 ? $value : null;
    }
}
