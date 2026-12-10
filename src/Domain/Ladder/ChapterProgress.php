<?php

declare(strict_types=1);

namespace PhpChess\Domain\Ladder;

/**
 * One player's progress in one chapter (Tutor-9, A187, A189): one row of
 * ladder_progress.
 *
 * Progress is the player's own and is only ever compared with their own
 * past, never with other players (A128).
 */
final class ChapterProgress
{
    public const string WON = 'won';
    public const string DRAWN = 'drawn';
    public const string LOST = 'lost';

    /**
     * @param list<int> $lessons     lesson slots done (1-20)
     * @param list<int> $puzzles     puzzle positions solved (1-100)
     * @param list<int> $tutorGames  tutor-game slots done (1-10): finished and reviewed (A204)
     * @param int $finalGameId       the last final game, 0 = none yet
     * @param string $finalResult    WON, DRAWN, LOST, or '' while it runs
     * @param ?int $passedAt         when the chapter was passed, or null
     */
    public function __construct(
        public readonly int $chapter,
        public readonly array $lessons = [],
        public readonly array $puzzles = [],
        public readonly array $tutorGames = [],
        public readonly int $finalGameId = 0,
        public readonly string $finalResult = '',
        public readonly ?int $passedAt = null,
    ) {
    }

    /** True once the final game was won or drawn (A189). */
    public function isPassed(): bool
    {
        return $this->passedAt !== null;
    }

    /**
     * True when enough is done for the final game (A189), counted against
     * what the chapter has: its lessons and its puzzles (A195).
     */
    public function isFinalOpen(int $lessonCount, int $puzzleCount): bool
    {
        $tutorGamesOk = !Ladder::tutorGamesAreBuilt() || count($this->tutorGames) >= Ladder::TUTOR_GAMES_FOR_FINAL;

        return count($this->lessons) >= Ladder::lessonsForFinal($lessonCount)
            && count($this->puzzles) >= Ladder::puzzlesForFinal($puzzleCount)
            && $tutorGamesOk;
    }

    /**
     * The same progress with a lesson slot added (nothing changes if it was done).
     */
    public function withLesson(int $slot): self
    {
        return new self($this->chapter, self::added($this->lessons, $slot), $this->puzzles, $this->tutorGames, $this->finalGameId, $this->finalResult, $this->passedAt);
    }

    /** The same progress with a solved puzzle added. */
    public function withPuzzle(int $position): self
    {
        return new self($this->chapter, $this->lessons, self::added($this->puzzles, $position), $this->tutorGames, $this->finalGameId, $this->finalResult, $this->passedAt);
    }

    /** The same progress with a tutor-game slot done (finished and reviewed, A204). */
    public function withTutorGame(int $slot): self
    {
        return new self($this->chapter, $this->lessons, $this->puzzles, self::added($this->tutorGames, $slot), $this->finalGameId, $this->finalResult, $this->passedAt);
    }

    /** A new final game has started; the earlier result is forgotten, a pass is kept. */
    public function withFinalGame(int $gameId): self
    {
        return new self($this->chapter, $this->lessons, $this->puzzles, $this->tutorGames, $gameId, '', $this->passedAt);
    }

    /** The final game ended: a win or a draw passes the chapter (A189). */
    public function withFinalResult(string $result, int $now): self
    {
        $passedAt = $this->passedAt ?? (in_array($result, [self::WON, self::DRAWN], true) ? $now : null);

        return new self($this->chapter, $this->lessons, $this->puzzles, $this->tutorGames, $this->finalGameId, $result, $passedAt);
    }

    /**
     * The list with one more number, kept sorted and without repeats.
     *
     * @param list<int> $list
     * @return list<int>
     */
    private static function added(array $list, int $number): array
    {
        if (!in_array($number, $list, true)) {
            $list[] = $number;
            sort($list);
        }

        return $list;
    }
}
