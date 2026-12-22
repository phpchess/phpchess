<?php

/****************
 * MIGRATION 21 *
 ****************/

/**
 * Migration 21: the move list preference.
 *
 * user_preferences:
 * - move_list: whether replay pages show the move list beside the board:
 *              auto (shown on wide screens, hidden on a phone), show or hide.
 *
 * Only adds a column, so every page keeps working before it runs.
 */

declare(strict_types=1);

use PhpChess\Infra\Migration\Migration;
use PhpChess\Infra\Migration\MigrationStep;

return new Migration(21, 'The move list preference', [
    new MigrationStep('Add move_list to user_preferences', "ALTER TABLE {user_preferences} ADD COLUMN move_list VARCHAR(10) NOT NULL DEFAULT 'auto'"),
]);
