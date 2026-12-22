<?php

/****************
 * MIGRATION 15 *
 ****************/

/**
 * Migration 15: game analyses and reviews.
 *
 * game_analyses: one row per player and game, made once.
 * - user_id, game_id:     the player who asked, and their finished game;
 * - created_at:           when it was asked for (the daily limit counts these);
 * - facts:                the browser's checked facts, one per ply, as JSON (AnalysisFacts);
 * - plies_done:           how many plies have facts, so an analysis resumes after the page closes;
 * - analysis_board_id:    the study board with the analysis, once finished, or NULL;
 * - review_board_id:      the study board with the review, once made, or NULL.
 *
 * A new table only, so everything keeps working before it runs.
 */

declare(strict_types=1);

use PhpChess\Infra\Migration\Migration;
use PhpChess\Infra\Migration\MigrationStep;

$tableOptions = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

return new Migration(15, 'Game analyses and reviews', [
    new MigrationStep(
        'Create game_analyses',
        'CREATE TABLE {game_analyses} ('
        . ' id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,'
        . ' user_id INT UNSIGNED NOT NULL,'
        . ' game_id INT UNSIGNED NOT NULL,'
        . ' created_at DATETIME(3) NOT NULL,'
        . ' facts MEDIUMTEXT NOT NULL,'
        . ' plies_done SMALLINT UNSIGNED NOT NULL DEFAULT 0,'
        . ' analysis_board_id INT UNSIGNED NULL,'
        . ' review_board_id INT UNSIGNED NULL,'
        . ' UNIQUE KEY game_analyses_player_game (user_id, game_id),'
        . ' KEY game_analyses_user_created (user_id, created_at)'
        . ') ' . $tableOptions,
    ),
]);
