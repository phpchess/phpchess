<?php

/****************
 * MIGRATION 19 *
 ****************/

/**
 * Migration 19: no puzzles in ladder chapters 1-5, mate in 1 only in
 * chapter 6.
 *
 * The puzzles picked before for chapters 1-6 are taken out; chapter 6 is
 * picked again on the next visit (LadderBook::fillIfEmpty), with mate in 1
 * only. Players' solved puzzles in those chapters are cleared with them.
 */

declare(strict_types=1);

use PhpChess\Infra\Migration\Migration;
use PhpChess\Infra\Migration\MigrationStep;

return new Migration(19, 'Ladder: no puzzles in chapters 1-5, mate in 1 in chapter 6', [
    new MigrationStep('Remove the first chapters\' puzzles', 'DELETE FROM {ladder_puzzles} WHERE chapter <= 6'),
    new MigrationStep('Clear the solved puzzles of those chapters', "UPDATE {ladder_progress} SET puzzles = '' WHERE chapter <= 6"),
]);
