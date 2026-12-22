<?php

/***************************************************************
 * ONE LADDER PUZZLE, ON THE PUZZLE TRAINER'S BOARD AND SCRIPT *
 ***************************************************************/

/**
 * One ladder puzzle, on the puzzle trainer's board and script
 * (learn/puzzles.js in its ladder mode).
 *
 * The page gives the puzzle itself (data-daily-puzzle, as the daily puzzle
 * does) and two addresses: where to report "solved" (data-solved-url) and
 * the next puzzle (data-next-url). Solving it without "Show me" counts it.
 * "Back" and "Finished" lead to the map; after the tenth puzzle of a dot,
 * so does "next".
 *
 * Variables: $chapter (int), $position (int), $puzzle (array{id: string, fen: string, moves: list<string>, rating: int}),
 * $isSolved (bool), $solvedCount (int), $nextPosition (int, 0 = this was the last),
 * $boardTheme (string), $basePath, $csrfToken, $t, $template.
 *
 * Shown by LadderController.
 */

use PhpChess\Domain\Ladder\Ladder;

$chapterPath = $basePath . '/learn/ladder/' . $chapter;
// Back always leads to the map at this chapter; after the tenth
// puzzle of a dot, "next" does too.
$mapPath = $basePath . '/learn/ladder?chapter=' . $chapter;
$nextUrl = $nextPosition > 0 ? $chapterPath . '/puzzles/' . $nextPosition : $mapPath;
?>
<p>
    <a href="<?= e($mapPath) ?>"><?= e($t->text('ladder.back_to_map')) ?></a>
    · <span id="ladder-solved-count"><?= e($t->text('ladder.solved_so_far', ['count' => $solvedCount, 'of' => Ladder::PUZZLES_PER_CHAPTER])) ?></span>
    <?php if ($isSolved) : ?> · ✓ <?= e($t->text('ladder.already_solved')) ?><?php endif; ?>
</p>

<div class="puzzle-trainer" id="puzzle-trainer"
     data-base-path="<?= e($basePath) ?>"
     data-csrf-token="<?= e($csrfToken) ?>"
     data-lichess-training=""
     data-text-your-move="<?= e($t->text('puzzles.your_move')) ?>"
     data-text-solved="<?= e($t->text('puzzles.solved')) ?>"
     data-text-wrong="<?= e($t->text('puzzles.wrong')) ?>"
     data-text-rating="<?= e($t->text('puzzles.rating')) ?>"
     data-text-error="<?= e($t->text('puzzles.none')) ?>"
     data-text-solved-count="<?= e($t->text('ladder.solved_so_far', ['count' => '{count}', 'of' => Ladder::PUZZLES_PER_CHAPTER])) ?>"
     data-daily-puzzle="<?= e((string) json_encode($puzzle)) ?>"
     data-solved-url="<?= e($chapterPath) ?>/puzzles/<?= e((string) $position) ?>/solved"
     data-next-url="<?= e($nextUrl) ?>">

    <section id="puzzle-running" hidden>
        <p id="puzzle-status" role="status" aria-live="polite"></p>
        <div class="board-frame board-theme-<?= e($boardTheme) ?>" id="puzzle-board"></div>
        <p class="button-row">
            <button type="button" class="icon-button" id="puzzle-hint" aria-label="<?= e($t->text('puzzles.show_me')) ?>" title="<?= e($t->text('puzzles.show_me')) ?>">
                <?= $template->render('partials/icon', ['icon' => 'hint']) ?>
            </button>
            <a class="button" id="ladder-next" href="<?= e($nextUrl) ?>">
                <?= $template->render('partials/icon', ['icon' => 'next', 'size' => 20]) ?> <?= e($t->text($nextPosition > 0 ? 'puzzles.next' : 'ladder.back_to_map')) ?>
            </a>
            <a class="button button-secondary" href="<?= e($mapPath) ?>"><?= $template->render('partials/icon', ['icon' => 'ladder']) ?> <?= e($t->text('ladder.finished')) ?></a>
        </p>
    </section>
    <?php // The trainer's own buttons, kept hidden: puzzles.js expects them on the page. ?>
    <button type="button" id="puzzle-start" hidden></button>
    <button type="button" id="puzzle-next" hidden></button>
    <a id="puzzle-on-lichess" href="#" hidden></a>
</div>

<p class="hint"><?= e($t->text('ladder.puzzle_credit')) ?></p>

<link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/cm-chessboard/assets/chessboard.css">
<link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/cm-chessboard/assets/extensions/markers/markers.css">
<link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/cm-chessboard/assets/extensions/promotion-dialog/promotion-dialog.css">
<script type="module" src="<?= e($basePath) ?>/assets/js/learn/puzzles.js?v=3"></script>
