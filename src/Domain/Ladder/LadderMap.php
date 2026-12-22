<?php

/*********************************************
 * THE DOTS OF ONE CHAPTER ON THE LADDER MAP *
 *********************************************/

declare(strict_types=1);

namespace PhpChess\Domain\Ladder;

/**
 * The dots of one chapter on the ladder map.
 *
 * A chapter is up to 41 dots on a winding path, like a board game:
 *   - 20 lesson dots (one per lesson),
 *   - up to 10 puzzle dots (one per ten puzzles; none in chapters 1-5),
 *   - 10 tutor-game dots (one per game, done when played and reviewed),
 *   - 1 final dot (the final game).
 * They come in a repeating pattern so the kinds mix along the way:
 * lesson, lesson, puzzles, tutor game; ten times; then the final.
 *
 * The map shows one chapter only, never more. The path snakes:
 * DOTS_PER_ROW dots left to right, the next row right to left, and so on.
 * The template draws the dots and the line through them; this class only
 * works out where each dot goes and what it shows. Nothing here reads the
 * database.
 *
 * Used by LadderController.
 */
final class LadderMap
{
    public const int DOTS_PER_ROW = 10;

    /** The drawing's width in SVG units; the template scales it to the screen. */
    public const int WIDTH = 412;

    /** Space between dots, across and down, in SVG units. */
    public const int STEP_ACROSS = 40;
    public const int STEP_DOWN = 44;

    /** A dot's radius; the final game's dot is larger. */
    public const int RADIUS = 15;
    public const int FINAL_RADIUS = 20;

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

    /*********************
     * LADDER MAP: BUILD *
     *********************/

    /**
     * Every dot of one chapter, in path order, and the drawing's height.
     *
     * @param list<int> $filledSlots the lesson slots that hold a lesson (PHPStan strict code check)
     * @param int $puzzleCount how many puzzles the chapter has
     * @return array{dots: list<array{kind: string, number: int, state: string, x: int, y: int}>, height: int} (PHPStan strict code check)
     */
    public static function build(bool $isOpen, ChapterProgress $progress, array $filledSlots, int $puzzleCount): array
    {
        $dots = [];
        $nextMarked = false;
        $kinds = self::kindsInOrder((int) ceil($puzzleCount / 10));
        foreach ($kinds as $index => [$kind, $number]) {
            $state = $isOpen ? self::stateOf($kind, $number, $progress, $filledSlots, $puzzleCount) : self::LOCKED;
            // The first dot not done yet is "next" (only one).
            if (!$nextMarked && in_array($state, [self::OPEN, self::PART], true)) {
                $state = self::NEXT;
                $nextMarked = true;
            }
            [$x, $y] = self::placeOf($index);
            $dots[] = ['kind' => $kind, 'number' => $number, 'state' => $state, 'x' => $x, 'y' => $y];
        }
        $rows = intdiv(count($kinds) - 1, self::DOTS_PER_ROW) + 1;

        return ['dots' => $dots, 'height' => ($rows - 1) * self::STEP_DOWN + 2 * (self::FINAL_RADIUS + 6)];
    }

    /******************************
     * LADDER MAP: KINDS IN ORDER *
     ******************************/

    /**
     * The chapter's dots in path order: [kind, number]; puzzle dots only
     * as many as the chapter has tens of puzzles.
     *
     * @return list<array{0: string, 1: int}> (PHPStan strict code check)
     */
    public static function kindsInOrder(int $puzzleDots): array
    {
        $kinds = [];
        for ($round = 1; $round <= Ladder::TUTOR_GAMES_PER_CHAPTER; $round++) {
            $kinds[] = [self::LESSON, $round * 2 - 1];
            $kinds[] = [self::LESSON, $round * 2];
            if ($round <= $puzzleDots) {
                $kinds[] = [self::PUZZLES, $round];
            }
            $kinds[] = [self::TUTOR_GAME, $round];
        }
        $kinds[] = [self::FINAL, 1];

        return $kinds;
    }

    /************************
     * LADDER MAP: PLACE OF *
     ************************/

    /**
     * Where the dot with this index goes: x and y.
     * Even rows run left to right, odd rows right to left.
     *
     * @return array{0: int, 1: int} (PHPStan strict code check)
     */
    public static function placeOf(int $index): array
    {
        $row = intdiv($index, self::DOTS_PER_ROW);
        $column = $index % self::DOTS_PER_ROW;
        if ($row % 2 === 1) {
            $column = self::DOTS_PER_ROW - 1 - $column;
        }
        $margin = self::FINAL_RADIUS + 6;

        return [$margin + $column * self::STEP_ACROSS, $margin + $row * self::STEP_DOWN];
    }

    /*******************************
     * LADDER MAP: FIRST PUZZLE OF *
     *******************************/

    /**
     * The first puzzle position of a puzzle dot: dot 1 => 1, dot 2 => 11 ...
     * (with the puzzles numbered 1 to 100).
     */
    public static function firstPuzzleOf(int $dotNumber): int
    {
        return ($dotNumber - 1) * 10 + 1;
    }

    /*****************************
     * LADDER MAP: PUZZLE DOT OF *
     *****************************/

    /** The puzzle dot a puzzle position belongs to: 1-10 => 1, 11-20 => 2 ... */
    public static function puzzleDotOf(int $position): int
    {
        return intdiv(max(1, $position) - 1, 10) + 1;
    }

    /***********************
     * LADDER MAP: HELPERS *
     ***********************/

    /** @param list<int> $filledSlots (PHPStan strict code check) */
    private static function stateOf(string $kind, int $number, ChapterProgress $progress, array $filledSlots, int $puzzleCount): string
    {
        switch ($kind) {
            case self::LESSON:
                if (in_array($number, $progress->lessons, true)) {
                    return self::DONE;
                }

                return in_array($number, $filledSlots, true) ? self::OPEN : self::SOON;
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

                return in_array($number, $progress->tutorGames, true) ? self::DONE : self::OPEN;
            default:
                if ($progress->isPassed()) {
                    return self::DONE;
                }

                return $progress->isFinalOpen(count($filledSlots), $puzzleCount) ? self::OPEN : self::SOON;
        }
    }
}
