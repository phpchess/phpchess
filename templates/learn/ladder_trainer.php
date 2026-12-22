<?php

/**************************************
 * THE PIECE TRAINER, A LADDER LESSON *
 **************************************/

/**
 * The piece trainer, a ladder lesson.
 *
 * One piece on an empty board; every square it can reach is marked.
 * The player moves it by tapping or dragging. The tasks come one after
 * the other (PieceTrainer::tasksFor): explore freely, then reach the star
 * in a number of moves. learn/piece-trainer.js runs it all in the browser.
 *
 * Variables: $chapter (int), $slot (int), $piece (string, a key of PieceTrainer::PIECES),
 * $tasks (list of array{kind: string, from: string, star: string, moves: int}),
 * $boardTheme (string), $basePath, $csrfToken, $t, $template.
 *
 * Shown by LadderController.
 */

use PhpChess\Domain\Ladder\PieceTrainer;

$pieceName = $t->text('ladder.piece.' . $piece);
$taskTexts = [];
foreach ($tasks as $index => $task) {
    $taskTexts[] = $t->text('ladder.trainer.' . $task['kind'], ['piece' => $pieceName, 'moves' => $task['moves'], 'star' => $task['star']]);
}
$mapPath = $basePath . '/learn/ladder?chapter=' . $chapter;
?>
<p><a href="<?= e($mapPath) ?>"><?= e($t->text('ladder.back_to_map')) ?></a></p>
<p><?= e($t->text('ladder.trainer.' . $piece . '.intro')) ?></p>

<div id="piece-trainer"
     data-piece="<?= e(PieceTrainer::PIECES[$piece] ?? 'P') ?>"
     data-tasks="<?= e((string) json_encode($tasks)) ?>"
     data-task-texts="<?= e((string) json_encode($taskTexts)) ?>"
     data-map-path="<?= e($mapPath) ?>"
     data-text-done="<?= e($t->text('ladder.trainer.task_done')) ?>"
     data-text-again="<?= e($t->text('ladder.trainer.try_again')) ?>"
     data-text-moves-left="<?= e($t->text('ladder.trainer.moves_left')) ?>"
     data-text-all-done="<?= e($t->text('ladder.trainer.all_done', ['piece' => $pieceName])) ?>"
     data-base-path="<?= e($basePath) ?>">
    <p class="ladder-trainer-task" id="trainer-task" role="status" aria-live="polite"></p>
    <p class="muted" id="trainer-count"></p>
    <div class="board-frame board-standard board-theme-<?= e($boardTheme) ?>" id="trainer-board"></div>
    <p class="button-row">
        <button type="button" class="icon-button" id="trainer-next" hidden title="<?= e($t->text('ladder.trainer.next_task')) ?>" aria-label="<?= e($t->text('ladder.trainer.next_task')) ?>"><?= $template->render('partials/icon', ['icon' => 'next']) ?></button>
        <a class="button button-secondary" href="<?= e($mapPath) ?>"><?= $template->render('partials/icon', ['icon' => 'ladder']) ?> <?= e($t->text('ladder.finished')) ?></a>
    </p>
</div>

<link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/cm-chessboard/assets/chessboard.css">
<link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/cm-chessboard/assets/extensions/markers/markers.css">
<script type="module" src="<?= e($basePath) ?>/assets/js/learn/piece-trainer.js"></script>
