<?php

/****************
 * MIGRATION 18 *
 ****************/

/**
 * Migration 18: the piece trainer as a ladder lesson.
 *
 * ladder_lessons.trainer: '' for a study-board lesson, or the piece the
 * trainer teaches ('pawn', 'king', 'bishop', 'knight', 'rook', 'queen',
 * PieceTrainer::PIECES); board_id is 0 then.
 *
 * The sample lessons made before this (all in chapter 1) are taken out, so
 * the new samples (pieces in chapters 1-5, STOP in chapter 6) are put
 * in on the next visit. Only the site's own sample boards go (owner 0).
 */

declare(strict_types=1);

use PhpChess\Infra\Migration\Migration;
use PhpChess\Infra\Migration\MigrationStep;

return new Migration(18, 'Ladder: the piece trainer as a lesson', [
    new MigrationStep('Add trainer to ladder_lessons', "ALTER TABLE {ladder_lessons} ADD COLUMN trainer VARCHAR(10) NOT NULL DEFAULT ''"),
    new MigrationStep('Remove the old sample lessons', 'DELETE FROM {ladder_lessons} WHERE chapter = 1'),
    new MigrationStep('Remove the old sample boards\' moves', "DELETE FROM {study_moves} WHERE board_id IN (SELECT id FROM {study_boards} WHERE kind = 'ladder' AND owner_id = 0)"),
    new MigrationStep('Remove the old sample boards', "DELETE FROM {study_boards} WHERE kind = 'ladder' AND owner_id = 0"),
]);
