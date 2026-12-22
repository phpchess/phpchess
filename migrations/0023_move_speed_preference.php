<?php

/****************
 * MIGRATION 23 *
 ****************/

/**
 * Migration 23: the move speed.
 *
 * user_preferences:
 * - move_speed: tenths of a second between moves that play by themselves
 *               (replays, lines, the opponent's reply in puzzles):
 *               0 to 30, default 10 (one second).
 *
 * Only adds a column, so every page keeps working before it runs.
 */

declare(strict_types=1);

use PhpChess\Infra\Migration\Migration;
use PhpChess\Infra\Migration\MigrationStep;

return new Migration(23, 'The move speed', [
    new MigrationStep('Add move_speed to user_preferences', 'ALTER TABLE {user_preferences} ADD COLUMN move_speed TINYINT UNSIGNED NOT NULL DEFAULT 10'),
]);
