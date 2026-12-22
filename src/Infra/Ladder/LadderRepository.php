<?php

/***********************
 * THE LADDER'S TABLES *
 ***********************/

declare(strict_types=1);

namespace PhpChess\Infra\Ladder;

use PhpChess\Domain\Ladder\ChapterProgress;
use PhpChess\Infra\Repository;

/**
 * The ladder's tables (migration 17).
 *
 * ladder_puzzles   the puzzles of each chapter, in order
 * ladder_lessons   which study board fills which lesson slot
 * ladder_progress  one row per player and chapter
 *
 * A puzzle row is returned as an array:
 * {id, chapter, position, fen, moves (list of UCI), rating, themes (list), source}.
 *
 * Used by LadderBook and Services.
 */
final class LadderRepository extends Repository
{
    /******************************
     * LADDER REPOSITORY: PUZZLES *
     ******************************/

    /**
     * A chapter's puzzles in order.
     *
     * @return list<array{id: int, chapter: int, position: int, fen: string, moves: list<string>, rating: int, themes: list<string>, source: string}> (PHPStan strict code check)
     */
    public function puzzles(int $chapter): array
    {
        $rows = $this->database->fetchAll(
            'SELECT * FROM ' . $this->table('ladder_puzzles') . ' WHERE chapter = ? ORDER BY position',
            [$chapter],
        );

        return array_map(self::puzzleOf(...), $rows);
    }

    /*****************************
     * LADDER REPOSITORY: PUZZLE *
     *****************************/

    /**
     * One puzzle of a chapter by its position, or null.
     *
     * @return array{id: int, chapter: int, position: int, fen: string, moves: list<string>, rating: int, themes: list<string>, source: string}|null (PHPStan strict code check)
     */
    public function puzzle(int $chapter, int $position): ?array
    {
        $row = $this->database->fetchRow(
            'SELECT * FROM ' . $this->table('ladder_puzzles') . ' WHERE chapter = ? AND position = ?',
            [$chapter, $position],
        );

        return $row === null ? null : self::puzzleOf($row);
    }

    /************************************
     * LADDER REPOSITORY: PUZZLE COUNTS *
     ************************************/

    /**
     * How many puzzles each chapter has: chapter => count (chapters without any are left out).
     *
     * @return array<int, int> (PHPStan strict code check)
     */
    public function puzzleCounts(): array
    {
        $counts = [];
        foreach ($this->database->fetchAll('SELECT chapter, COUNT(*) AS n FROM ' . $this->table('ladder_puzzles') . ' GROUP BY chapter') as $row) {
            $counts[self::intOf($row['chapter'])] = self::intOf($row['n']);
        }

        return $counts;
    }

    /**************************************
     * LADDER REPOSITORY: REPLACE PUZZLES *
     **************************************/

    /**
     * Replaces a chapter's puzzles with these, numbered 1, 2, 3 ...
     * (the admin's "pick again", and the first fill).
     *
     * @param list<array{fen: string, moves: list<string>, rating: int, themes: list<string>, source: string}> $puzzles (PHPStan strict code check)
     */
    public function replacePuzzles(int $chapter, array $puzzles): void
    {
        $this->database->transaction(function () use ($chapter, $puzzles): void {
            $this->database->run('DELETE FROM ' . $this->table('ladder_puzzles') . ' WHERE chapter = ?', [$chapter]);
            $position = 0;
            foreach ($puzzles as $puzzle) {
                $position++;
                $this->insertPuzzle($chapter, $position, $puzzle);
            }
        });
    }

    /*********************************
     * LADDER REPOSITORY: ADD PUZZLE *
     *********************************/

    /**
     * Adds one puzzle at the end of a chapter (an admin's own).
     *
     * @param array{fen: string, moves: list<string>, rating: int, themes: list<string>, source: string} $puzzle (PHPStan strict code check)
     */
    public function addPuzzle(int $chapter, array $puzzle): void
    {
        $this->database->transaction(function () use ($chapter, $puzzle): void {
            $last = self::intOf($this->database->fetchValue(
                'SELECT COALESCE(MAX(position), 0) FROM ' . $this->table('ladder_puzzles') . ' WHERE chapter = ? FOR UPDATE',
                [$chapter],
            ));
            $this->insertPuzzle($chapter, $last + 1, $puzzle);
        });
    }

    /************************************
     * LADDER REPOSITORY: REMOVE PUZZLE *
     ************************************/

    /**
     * Removes one puzzle. The positions after it keep their numbers, so a
     * player's solved puzzles still point at the same puzzles.
     */
    public function removePuzzle(int $chapter, int $position): void
    {
        $this->database->run('DELETE FROM ' . $this->table('ladder_puzzles') . ' WHERE chapter = ? AND position = ?', [$chapter, $position]);
    }

    /******************************
     * LADDER REPOSITORY: LESSONS *
     ******************************/

    /**
     * A chapter's lessons: slot => the lesson. A lesson is either a study
     * board (board_id, trainer '') or the piece trainer (trainer = the piece,
     * board_id 0).
     *
     * @return array<int, array{board_id: int, trainer: string}> (PHPStan strict code check)
     */
    public function lessons(int $chapter): array
    {
        $lessons = [];
        foreach ($this->database->fetchAll('SELECT slot, board_id, trainer FROM ' . $this->table('ladder_lessons') . ' WHERE chapter = ? ORDER BY slot', [$chapter]) as $row) {
            $lessons[self::intOf($row['slot'])] = ['board_id' => self::intOf($row['board_id']), 'trainer' => self::textOf($row['trainer'])];
        }

        return $lessons;
    }

    /*********************************
     * LADDER REPOSITORY: SET LESSON *
     *********************************/

    /** Puts a lesson into a slot: a study board, or the trainer for a piece (an earlier one there is replaced). */
    public function setLesson(int $chapter, int $slot, int $boardId, string $trainer = ''): void
    {
        $this->database->run(
            'INSERT INTO ' . $this->table('ladder_lessons') . ' (chapter, slot, board_id, trainer) VALUES (?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE board_id = VALUES(board_id), trainer = VALUES(trainer)',
            [$chapter, $slot, $boardId, $trainer],
        );
    }

    /************************************
     * LADDER REPOSITORY: REMOVE LESSON *
     ************************************/

    /** Empties one lesson slot of a chapter. */
    public function removeLesson(int $chapter, int $slot): void
    {
        $this->database->run('DELETE FROM ' . $this->table('ladder_lessons') . ' WHERE chapter = ? AND slot = ?', [$chapter, $slot]);
    }

    /*************************************
     * LADDER REPOSITORY: HAS ANY LESSON *
     *************************************/

    /** True when some chapter has a lesson already (the samples are added only once). */
    public function hasAnyLesson(): bool
    {
        return $this->database->fetchValue('SELECT 1 FROM ' . $this->table('ladder_lessons') . ' LIMIT 1') !== null;
    }

    /**********************************
     * LADDER REPOSITORY: PROGRESS OF *
     **********************************/

    /**
     * A player's progress in every chapter they started: chapter => progress.
     *
     * @return array<int, ChapterProgress> (PHPStan strict code check)
     */
    public function progressOf(int $userId): array
    {
        $progress = [];
        foreach ($this->database->fetchAll('SELECT * FROM ' . $this->table('ladder_progress') . ' WHERE user_id = ?', [$userId]) as $row) {
            $chapter = self::intOf($row['chapter']);
            $progress[$chapter] = new ChapterProgress(
                $chapter,
                self::numbers($row['lessons']),
                self::numbers($row['puzzles']),
                self::numbers($row['tutor_games']),
                self::intOf($row['final_game_id']),
                self::textOf($row['final_result']),
                self::timestampOrNull($row['passed_at']),
            );
        }

        return $progress;
    }

    /***************************************
     * LADDER REPOSITORY: CHAPTER PROGRESS *
     ***************************************/

    /** A player's progress in one chapter; an empty one when they haven't started it. */
    public function chapterProgress(int $userId, int $chapter): ChapterProgress
    {
        return $this->progressOf($userId)[$chapter] ?? new ChapterProgress($chapter);
    }

    /************************************
     * LADDER REPOSITORY: SAVE PROGRESS *
     ************************************/

    /** Saves a player's progress in one chapter. */
    public function saveProgress(int $userId, ChapterProgress $progress): void
    {
        $passedAt = $progress->passedAt === null ? null : self::dateTime($progress->passedAt);
        $this->database->run(
            'INSERT INTO ' . $this->table('ladder_progress')
            . ' (user_id, chapter, lessons, puzzles, tutor_games, final_game_id, final_result, passed_at, updated_at)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE lessons = VALUES(lessons), puzzles = VALUES(puzzles), tutor_games = VALUES(tutor_games),'
            . ' final_game_id = VALUES(final_game_id), final_result = VALUES(final_result), passed_at = VALUES(passed_at), updated_at = VALUES(updated_at)',
            [
                $userId, $progress->chapter,
                implode(',', $progress->lessons), implode(',', $progress->puzzles), implode(',', $progress->tutorGames),
                $progress->finalGameId, $progress->finalResult, $passedAt, $this->now(),
            ],
        );
    }

    /*************************************
     * LADDER REPOSITORY: ADD TUTOR GAME *
     *************************************/

    /** Marks a new game as tutor game $slot of a chapter. */
    public function addTutorGame(int $gameId, int $userId, int $chapter, int $slot): void
    {
        $this->database->run(
            'INSERT INTO ' . $this->table('ladder_tutor_games') . ' (game_id, user_id, chapter, slot, created_at) VALUES (?, ?, ?, ?, ?)',
            [$gameId, $userId, $chapter, $slot, $this->now()],
        );
    }

    /*********************************
     * LADDER REPOSITORY: TUTOR GAME *
     *********************************/

    /**
     * The tutor-game row of a game, or null when it is not a tutor game.
     *
     * @return array{game_id: int, user_id: int, chapter: int, slot: int}|null (PHPStan strict code check)
     */
    public function tutorGame(int $gameId): ?array
    {
        $row = $this->database->fetchRow(
            'SELECT game_id, user_id, chapter, slot FROM ' . $this->table('ladder_tutor_games') . ' WHERE game_id = ?',
            [$gameId],
        );

        return $row === null ? null : self::tutorGameOf($row);
    }

    /*************************************
     * LADDER REPOSITORY: TUTOR GAMES OF *
     *************************************/

    /**
     * A player's tutor games in one chapter, newest first.
     *
     * @return list<array{game_id: int, user_id: int, chapter: int, slot: int}> (PHPStan strict code check)
     */
    public function tutorGamesOf(int $userId, int $chapter): array
    {
        $rows = $this->database->fetchAll(
            'SELECT game_id, user_id, chapter, slot FROM ' . $this->table('ladder_tutor_games') . ' WHERE user_id = ? AND chapter = ? ORDER BY game_id DESC',
            [$userId, $chapter],
        );

        return array_map(self::tutorGameOf(...), $rows);
    }

    /******************************
     * LADDER REPOSITORY: HELPERS *
     ******************************/

    /**
     * @param array<string, mixed> $row (PHPStan strict code check)
     * @return array{game_id: int, user_id: int, chapter: int, slot: int} (PHPStan strict code check)
     */
    private static function tutorGameOf(array $row): array
    {
        return [
            'game_id' => self::intOf($row['game_id']),
            'user_id' => self::intOf($row['user_id']),
            'chapter' => self::intOf($row['chapter']),
            'slot' => self::intOf($row['slot']),
        ];
    }

    /**********************************
     * LADDER REPOSITORY: HELPERS (2) *
     **********************************/

    /** @param array{fen: string, moves: list<string>, rating: int, themes: list<string>, source: string} $puzzle (PHPStan strict code check) */
    private function insertPuzzle(int $chapter, int $position, array $puzzle): void
    {
        $this->database->run(
            'INSERT INTO ' . $this->table('ladder_puzzles') . ' (chapter, position, fen, moves, rating, themes, source) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $chapter, $position, $puzzle['fen'], mb_substr(implode(' ', $puzzle['moves']), 0, 200),
                max(0, min(3500, $puzzle['rating'])), mb_substr(implode(' ', $puzzle['themes']), 0, 200), mb_substr($puzzle['source'], 0, 40),
            ],
        );
    }

    /**
     * @param array<string, mixed> $row (PHPStan strict code check)
     * @return array{id: int, chapter: int, position: int, fen: string, moves: list<string>, rating: int, themes: list<string>, source: string} (PHPStan strict code check)
     */
    private static function puzzleOf(array $row): array
    {
        $themes = self::textOf($row['themes']);

        return [
            'id' => self::intOf($row['id']),
            'chapter' => self::intOf($row['chapter']),
            'position' => self::intOf($row['position']),
            'fen' => self::textOf($row['fen']),
            'moves' => explode(' ', self::textOf($row['moves'])),
            'rating' => self::intOf($row['rating']),
            'themes' => $themes === '' ? [] : explode(' ', $themes),
            'source' => self::textOf($row['source']),
        ];
    }

    /**
     * "3,7,12" => [3, 7, 12].
     *
     * @return list<int> (PHPStan strict code check)
     */
    private static function numbers(mixed $text): array
    {
        $numbers = [];
        foreach (explode(',', self::textOf($text)) as $part) {
            if (ctype_digit($part)) {
                $numbers[] = (int) $part;
            }
        }

        return $numbers;
    }
}
