<?php

/**
 * Migration 17: the ladder (Tutor-9, A123, A185-A190).
 *
 * ladder_puzzles: the puzzles of each chapter, in order (A186). Filled once
 * from the bundled set (Lichess-1) the first time the ladder is used
 * (LadderPuzzles::fillIfEmpty); admins can change them afterwards.
 * - chapter:   1 to 20 (Ladder::CHAPTERS);
 * - position:  1, 2, 3 ... the order within the chapter;
 * - fen, moves: the puzzle: start position and the moves in UCI, space-separated
 *               (the first move is the opponent's, as in the Lichess database);
 * - rating, themes: from the source, for the admin's list;
 * - source:    "lichess:<id>" for a bundled puzzle, "admin" for an own one.
 *
 * ladder_lessons: which study board (kind "ladder", Tutor-2) fills which lesson
 * slot of a chapter (A187).
 *
 * ladder_progress: one flat row per player and chapter (A187).
 * - lessons, puzzles, tutor_games: what is done, as comma-separated numbers
 *   (lesson slots, puzzle positions, game ids);
 * - final_game_id, final_result: the last final game and how it went for the
 *   player ('won', 'drawn', 'lost', or '' while it runs);
 * - passed_at: when the chapter was passed (a won or drawn final game, A189).
 *
 * New tables only, so everything keeps working before it runs (A54).
 */

declare(strict_types=1);

use PhpChess\Infra\Migration\Migration;
use PhpChess\Infra\Migration\MigrationStep;

$tableOptions = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

return new Migration(17, 'The ladder: chapter puzzles, lessons and progress', [
    new MigrationStep(
        'Create ladder_puzzles',
        'CREATE TABLE IF NOT EXISTS {ladder_puzzles} ('
        . ' id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,'
        . ' chapter TINYINT UNSIGNED NOT NULL,'
        . ' position SMALLINT UNSIGNED NOT NULL,'
        . ' fen VARCHAR(100) NOT NULL,'
        . ' moves VARCHAR(200) NOT NULL,'
        . ' rating SMALLINT UNSIGNED NOT NULL,'
        . ' themes VARCHAR(200) NOT NULL,'
        . ' source VARCHAR(40) NOT NULL,'
        . ' UNIQUE KEY ladder_puzzles_place (chapter, position)'
        . ') ' . $tableOptions,
    ),
    new MigrationStep(
        'Create ladder_lessons',
        'CREATE TABLE IF NOT EXISTS {ladder_lessons} ('
        . ' chapter TINYINT UNSIGNED NOT NULL,'
        . ' slot TINYINT UNSIGNED NOT NULL,'
        . ' board_id INT UNSIGNED NOT NULL,'
        . ' PRIMARY KEY (chapter, slot)'
        . ') ' . $tableOptions,
    ),
    new MigrationStep(
        'Create ladder_progress',
        'CREATE TABLE IF NOT EXISTS {ladder_progress} ('
        . ' user_id INT UNSIGNED NOT NULL,'
        . ' chapter TINYINT UNSIGNED NOT NULL,'
        . ' lessons VARCHAR(200) NOT NULL,'
        . ' puzzles VARCHAR(1000) NOT NULL,'
        . ' tutor_games VARCHAR(200) NOT NULL,'
        . ' final_game_id INT UNSIGNED NOT NULL DEFAULT 0,'
        . " final_result VARCHAR(5) NOT NULL DEFAULT '',"
        . ' passed_at DATETIME(3) NULL,'
        . ' updated_at DATETIME(3) NOT NULL,'
        . ' PRIMARY KEY (user_id, chapter)'
        . ') ' . $tableOptions,
    ),
]);
