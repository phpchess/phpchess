<?php

/****************
 * MIGRATION 22 *
 ****************/

/**
 * Migration 22: where the review's tutor sits.
 *
 * user_preferences:
 * - review_tutor: above (the default) or below the board.
 *
 * Only adds a column, so every page keeps working before it runs.
 */

declare(strict_types=1);

use PhpChess\Infra\Migration\Migration;
use PhpChess\Infra\Migration\MigrationStep;

return new Migration(22, 'Where the review tutor sits', [
    new MigrationStep('Add review_tutor to user_preferences', "ALTER TABLE {user_preferences} ADD COLUMN review_tutor VARCHAR(10) NOT NULL DEFAULT 'above'"),
]);
