<?php

declare(strict_types=1);

namespace PhpChess\Domain\Ladder;

/**
 * The dots of one level on the ladder map (Tutor-9, A190).
 *
 * A chapter becomes 41 dots on a winding path, like a board game:
 *   - 20 lesson dots (one per lesson),
 *   - 10 puzzle dots (one per ten puzzles),
 *   - 10 tutor-game dots (one per game; Tutor-10),
 *   - 1 final dot (the final game).
 * They come in a repeating pattern so the kinds mix along the way:
 * lesson, lesson, puzzles, tutor game; ten times; then the final.
 *
 * The path snakes: DOTS_PER_ROW dots left to right, the next row right
 * to left, and so on, from the top down. The template draws the dots and
 * the line through them; this class only works out where each dot goes
 * and what it shows. Nothing here reads the database.
 */
final class LadderMap
{
    public const int DOTS_PER_ROW = 5;

    /** The drawing's width in SVG units; the template scales it to the screen. */
    public const int WIDTH = 300;

    /** Space between dots, across and down, in SVG units. */
    public const int STEP_ACROSS = 60;
    public const int STEP_DOWN = 56;

    /** Space above each chapter's first row for its name. */
    public const int CHAPTER_GAP = 40;

    public const string LESSON = 'lesson';
    public const string PUZZLES = 'puzzles';
    public const string TUTOR_GAME = 'tutor';
    public const string FINAL = 'final';

    /** What a dot shows. */
    public const string DONE = 'done';
    public const string PART = 'part';
    public const string NEXT = 'next';
    public const string OPEN = 'open';
    public const string SOON = 'soon';
    public const string LOCKED = 'locked';

    /**
     * Every dot of these chapters, in path order, and the chapter headings.
     *
     * @param list<int> $chapters
     * @param array<int, ChapterProgress> $progress
     * @param array<int, int> $lessonCounts chapter => how many lesson slots are filled
     * @return array{dots: list<array{chapter: int, kind: string, number: int, state: string, x: int, y: int}>, headings: list<array{chapter: int, y: int, isOpen: bool}>, height: int}
     */
    public static function build(array $chapters, int $highestOpen, array $progress, array $lessonCounts): array
    {
        $dots = [];
        $headings = [];
        $y = 0;
        foreach ($chapters as $chapter) {
            $isOpen = $chapter <= $highestOpen;
            $y += self::CHAPTER_GAP;
            $headings[] = ['chapter' => $chapter, 'y' => $y - 14, 'isOpen' => $isOpen];

            $chapterProgress = $progress[$chapter] ?? new ChapterProgress($chapter);
            $kinds = self::kindsInOrder();
            $nextMarked = false;
            foreach ($kinds as $index => [$kind, $number]) {
                $state = $isOpen ? self::stateOf($kind, $number, $chapterProgress, $lessonCounts[$chapter] ?? 0) : self::LOCKED;
                // The first dot not done yet is "next" (only one per chapter).
                if (!$nextMarked && in_array($state, [self::OPEN, self::PART], true)) {
                    $state = self::NEXT;
                    $nextMarked = true;
                }
                [$x, $rowY] = self::placeOf($index);
                $dots[] = ['chapter' => $chapter, 'kind' => $kind, 'number' => $number, 'state' => $state, 'x' => $x, 'y' => $y + $rowY];
            }
            $rows = intdiv(count($kinds) - 1, self::DOTS_PER_ROW) + 1;
            $y += ($rows - 1) * self::STEP_DOWN + 30;
        }

        return ['dots' => $dots, 'headings' => $headings, 'height' => $y + 20];
    }

    /**
     * The chapter's dots in path order: [kind, number].
     *
     * @return list<array{0: string, 1: int}>
     */
    public static function kindsInOrder(): array
    {
        $kinds = [];
        for ($round = 1; $round <= Ladder::TUTOR_GAMES_PER_CHAPTER; $round++) {
            $kinds[] = [self::LESSON, $round * 2 - 1];
            $kinds[] = [self::LESSON, $round * 2];
            $kinds[] = [self::PUZZLES, $round];
            $kinds[] = [self::TUTOR_GAME, $round];
        }
        $kinds[] = [self::FINAL, 1];

        return $kinds;
    }

    /**
     * Where the dot with this index goes within its chapter: x and y.
     * Even rows run left to right, odd rows right to left.
     *
     * @return array{0: int, 1: int}
     */
    public static function placeOf(int $index): array
    {
        $row = intdiv($index, self::DOTS_PER_ROW);
        $column = $index % self::DOTS_PER_ROW;
        if ($row % 2 === 1) {
            $column = self::DOTS_PER_ROW - 1 - $column;
        }

        return [30 + $column * self::STEP_ACROSS, $row * self::STEP_DOWN];
    }

    /**
     * The first puzzle position of a puzzle dot: dot 1 => 1, dot 2 => 11 ...
     * (with the puzzles numbered 1 to 100).
     */
    public static function firstPuzzleOf(int $dotNumber): int
    {
        return ($dotNumber - 1) * 10 + 1;
    }

    private static function stateOf(string $kind, int $number, ChapterProgress $progress, int $lessonCount): string
    {
        switch ($kind) {
            case self::LESSON:
                if (in_array($number, $progress->lessons, true)) {
                    return self::DONE;
                }

                return $number <= $lessonCount ? self::OPEN : self::SOON;
            case self::PUZZLES:
                $first = self::firstPuzzleOf($number);
                $solved = count(array_filter($progress->puzzles, static fn (int $position): bool => $position >= $first && $position < $first + 10));

                return match (true) {
                    $solved >= 10 => self::DONE,
                    $solved > 0 => self::PART,
                    default => self::OPEN,
                };
            case self::TUTOR_GAME:
                if (!Ladder::tutorGamesAreBuilt()) {
                    return self::SOON;
                }

                return count($progress->tutorGames) >= $number ? self::DONE : self::OPEN;
            default:
                if ($progress->isPassed()) {
                    return self::DONE;
                }

                return $progress->isFinalOpen() ? self::OPEN : self::SOON;
        }
    }
}
