<?php

declare(strict_types=1);

namespace PhpChess\Domain\Ladder;

/**
 * The ladder's fixed shape (Tutor-9, TU-05, A123, A185-A190).
 *
 * 20 chapters of 100 rating points, from 0 to 2000. Chapter 1 is 0-100,
 * chapter 7 is 600-700, chapter 20 is 1900-2000. Each chapter has:
 *   - 20 lessons (study boards of kind "ladder"; the content is Tutor-12),
 *   - 100 puzzles (ladder_puzzles, A186),
 *   - 10 tutor games (the teaching game, built in Tutor-10, A188),
 *   - 1 final game against a computer player slightly above the chapter (A189).
 *
 * The chapters stay in code (A187); everything an admin may change
 * (puzzles, lessons) is in the database. Nothing here reads the database.
 */
final class Ladder
{
    // ===== The shape =====

    public const int CHAPTERS = 20;
    public const int POINTS_PER_CHAPTER = 100;
    public const int LESSONS_PER_CHAPTER = 20;
    public const int PUZZLES_PER_CHAPTER = 100;
    public const int TUTOR_GAMES_PER_CHAPTER = 10;

    // ===== Opening the final game (A189) =====

    public const int LESSONS_FOR_FINAL = 15;
    public const int PUZZLES_FOR_FINAL = 70;
    public const int TUTOR_GAMES_FOR_FINAL = 5;

    /**
     * Tutor games are built in Tutor-10 (A185). Until then they are not asked
     * for before the final game, and their dots say "coming soon".
     * Change to true when Tutor-10 is built.
     */
    public static function tutorGamesAreBuilt(): bool
    {
        return false;
    }

    /** The final game's opponent plays this much above the chapter's top (A189). */
    public const int FINAL_OPPONENT_ABOVE = 100;

    // ===== The map (A190) =====

    /**
     * The levels in the list beside the map: chapters 1-6 share the bottom
     * entry "0-600", as they share the easiest puzzles (A186); every other
     * chapter has its own entry. Level number => its chapters.
     *
     * @return array<int, list<int>>
     */
    public static function levels(): array
    {
        $levels = [1 => range(1, 6)];
        for ($chapter = 7; $chapter <= self::CHAPTERS; $chapter++) {
            $levels[$chapter - 5] = range($chapter, $chapter);
        }

        return $levels;
    }

    /** The level that holds a chapter. */
    public static function levelOf(int $chapter): int
    {
        return $chapter <= 6 ? 1 : $chapter - 5;
    }

    /** A level's label: "0–600", "700", "800" ... "2000" (its top rating). */
    public static function levelLabel(int $level): string
    {
        $chapters = self::levels()[$level] ?? [1];

        return $level === 1 ? '0–600' : (string) self::topOf($chapters[0]);
    }

    // ===== Chapters and ratings =====

    public static function isChapter(int $chapter): bool
    {
        return $chapter >= 1 && $chapter <= self::CHAPTERS;
    }

    /** The lowest rating of a chapter: chapter 1 => 0, chapter 7 => 600. */
    public static function bottomOf(int $chapter): int
    {
        return ($chapter - 1) * self::POINTS_PER_CHAPTER;
    }

    /** The highest rating of a chapter: chapter 1 => 100, chapter 20 => 2000. */
    public static function topOf(int $chapter): int
    {
        return $chapter * self::POINTS_PER_CHAPTER;
    }

    /** The chapter for a rating: 0-99 => 1, 650 => 7, 2000 and above => 20. */
    public static function chapterForRating(int $rating): int
    {
        $chapter = intdiv(max(0, $rating), self::POINTS_PER_CHAPTER) + 1;

        return min(self::CHAPTERS, $chapter);
    }

    /** The rating the final game's computer player should have (A189). */
    public static function finalOpponentRating(int $chapter): int
    {
        return self::topOf($chapter) + self::FINAL_OPPONENT_ABOVE;
    }

    // ===== Puzzles: which ones belong to a chapter (A186) =====

    /**
     * The rating band the chapter's puzzles come from. The bundled set starts
     * at 600 (A186), so chapters 1-6 all use the easiest puzzles, 600-800.
     *
     * @return array{0: int, 1: int} lowest and highest puzzle rating
     */
    public static function puzzleBand(int $chapter): array
    {
        if ($chapter <= 6) {
            return [600, 799];
        }

        return [self::bottomOf($chapter), self::topOf($chapter) - 1];
    }

    /**
     * The themes a chapter's puzzles prefer, in the STOP spirit (A128): the
     * first chapters stay with simple, visible ideas. An empty list means
     * any theme.
     *
     * @return list<string>
     */
    public static function puzzleThemes(int $chapter): array
    {
        return match (true) {
            $chapter <= 3 => ['mateIn1', 'hangingPiece'],
            $chapter <= 6 => ['mateIn1', 'hangingPiece', 'fork', 'pin'],
            $chapter <= 10 => ['fork', 'pin', 'skewer', 'mateIn2', 'hangingPiece', 'discoveredAttack', 'backRankMate'],
            default => [],
        };
    }

    /**
     * Picks a chapter's puzzles from the bundled set (A186):
     *   1. the puzzles in the chapter's band with one of its themes;
     *   2. if fewer than 100: any theme in the band;
     *   3. if still fewer: the chapters just below (down to chapter 6).
     * Chapters 1-6 share one band, so each takes its own slice of it; the
     * slices only overlap when the band is too small.
     * The order is fixed (by rating, then id), so every player sees the same.
     *
     * @param list<array{id: string, fen: string, moves: list<string>, rating: int, themes: list<string>, game: string}> $allPuzzles
     * @return list<array{id: string, fen: string, moves: list<string>, rating: int, themes: list<string>, game: string}>
     */
    public static function pickPuzzles(int $chapter, array $allPuzzles): array
    {
        [$lowest, $highest] = self::puzzleBand($chapter);
        $themes = self::puzzleThemes($chapter);

        $inBand = array_values(array_filter($allPuzzles, static fn (array $puzzle): bool => $puzzle['rating'] >= $lowest && $puzzle['rating'] <= $highest));
        usort($inBand, static fn (array $a, array $b): int => [$a['rating'], $a['id']] <=> [$b['rating'], $b['id']]);

        // 1. and 2.: the chapter's themes first, then the rest of the band.
        $withTheme = [];
        $without = [];
        foreach ($inBand as $puzzle) {
            if ($themes === [] || array_intersect($themes, $puzzle['themes']) !== []) {
                $withTheme[] = $puzzle;
            } else {
                $without[] = $puzzle;
            }
        }
        $candidates = array_merge($withTheme, $without);

        // Chapters 1-6 share the band: chapter n starts at its own place in it.
        if ($chapter <= 6 && $candidates !== []) {
            $start = (($chapter - 1) * self::PUZZLES_PER_CHAPTER) % count($candidates);
            $candidates = array_merge(array_slice($candidates, $start), array_slice($candidates, 0, $start));
        }

        $picked = array_slice($candidates, 0, self::PUZZLES_PER_CHAPTER);

        // 3. Top up from the bands below.
        for ($below = $chapter - 1; count($picked) < self::PUZZLES_PER_CHAPTER && $below >= 6; $below--) {
            $pickedIds = array_column($picked, 'id');
            foreach (self::pickPuzzles($below, $allPuzzles) as $puzzle) {
                if (count($picked) >= self::PUZZLES_PER_CHAPTER) {
                    break;
                }
                if (!in_array($puzzle['id'], $pickedIds, true)) {
                    $picked[] = $puzzle;
                }
            }
        }

        return $picked;
    }

    // ===== Which chapters are open (A189) =====

    /**
     * The highest chapter a player may open: their starting chapter, or the
     * one after the highest chapter they passed, whichever is higher. Every
     * chapter below it stays open.
     *
     * @param array<int, ChapterProgress> $progress chapter => progress
     */
    public static function highestOpen(int $startChapter, array $progress): int
    {
        $highest = $startChapter;
        foreach ($progress as $chapter => $chapterProgress) {
            if ($chapterProgress->isPassed()) {
                $highest = max($highest, $chapter + 1);
            }
        }

        return min(self::CHAPTERS, $highest);
    }

    // ===== Where a player starts (A189, Q6) =====

    /**
     * The chapter a player starts at: from their rating once it says
     * something (a rated game played, or a start value set by the strength
     * test), otherwise chapter 1.
     *
     * @param array{rating: int, games_played: int}|null $ratingRow
     */
    public static function startChapter(?array $ratingRow, int $defaultStartRating): int
    {
        if ($ratingRow === null) {
            return 1;
        }
        $saysSomething = $ratingRow['games_played'] > 0 || $ratingRow['rating'] !== $defaultStartRating;

        return $saysSomething ? self::chapterForRating($ratingRow['rating']) : 1;
    }
}
