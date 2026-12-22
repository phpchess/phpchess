<?php

/****************
 * MIGRATION 20 *
 ****************/

/**
 * Migration 20: the ladder's tutor games.
 *
 * - ladder_tutor_games: one row per tutor game ever started. It marks a game
 *   as a tutor game: the game page then shows the teacher panel, the
 *   computer answers at once (no clock, no held reply) and the student may
 *   take a move back. chapter and slot say which dot it belongs to;
 *   the dot counts as done once the game is finished and reviewed.
 *   Earlier slots' progress is kept in ladder_progress.tutor_games (migration 17).
 */

declare(strict_types=1);

use PhpChess\Infra\Migration\Migration;
use PhpChess\Infra\Migration\MigrationStep;

$tableOptions = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

return new Migration(20, 'Ladder: tutor games', [
    new MigrationStep(
        'Create ladder_tutor_games',
        'CREATE TABLE IF NOT EXISTS {ladder_tutor_games} ('
        . ' game_id INT UNSIGNED NOT NULL,'
        . ' user_id INT UNSIGNED NOT NULL,'
        . ' chapter TINYINT UNSIGNED NOT NULL,'
        . ' slot TINYINT UNSIGNED NOT NULL,'
        . ' created_at DATETIME(3) NOT NULL,'
        . ' PRIMARY KEY (game_id),'
        . ' KEY user_chapter (user_id, chapter, slot)'
        . ') ' . $tableOptions,
    ),
]);
