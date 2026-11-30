<?php
/**
 * The analysis and review progress page (Tutor-3, A137, A141).
 *
 * review-page.js runs the engine worker in the player's browser, one ply at
 * a time, and sends the facts in batches. The first batch covers the first
 * ten moves, so the first notes show after a few seconds; the rest follow
 * while the player reads (A141). When the game is done, the page goes to
 * the finished study board. Closing the page keeps what is done; it
 * continues from there next time.
 *
 * From top to bottom:
 * 1. back to the game, title;
 * 2. the progress bar, "move x of y";
 * 3. the notes so far (analysis), or a short "please wait" (review: the
 *    moments are chosen from the whole game, so they come at the end).
 *
 * Variables: $game (Game), $mode ('analysis' or 'review'), $startFen (string), $moves (list of UCI),
 * $sans (list of SAN), $fens (the position before each move), $pliesDone (int), $depth (int), $batchPlies (int), $basePath, $csrfToken, $t, $template.
 */
$gamePath = $basePath . '/games/' . $game->id;
?>
<p><a class="icon-button" href="<?= e($gamePath) ?>" aria-label="<?= e($t->text('review.back_to_game')) ?>" title="<?= e($t->text('review.back_to_game')) ?>"><?= $template->render('partials/icon', ['icon' => 'back']) ?></a></p>

<h1><?= $template->render('partials/icon', ['icon' => $mode]) ?> <?= e($t->text($mode === 'review' ? 'review.title' : 'review.analysis_heading')) ?></h1>
<p class="muted"><?= e($t->text($mode === 'review' ? 'review.intro_page' : 'review.analysis_intro_page')) ?></p>

<div id="review-page"
     data-start-fen="<?= e($startFen) ?>"
     data-moves="<?= e((string) json_encode($moves)) ?>"
     data-fens="<?= e((string) json_encode($fens)) ?>"
     data-sans="<?= e((string) json_encode($sans)) ?>"
     data-plies-done="<?= e($pliesDone) ?>"
     data-depth="<?= e($depth) ?>"
     data-batch="<?= e($batchPlies) ?>"
     data-mode="<?= e($mode) ?>"
     data-facts-url="<?= e($gamePath) ?>/review/facts"
     data-start-url="<?= e($gamePath) ?>/review/start"
     data-worker-url="<?= e($basePath) ?>/assets/js/review/analysis.worker.js?v=3"
     data-csrf="<?= e($csrfToken) ?>"
     data-text-progress="<?= e($t->text('review.progress')) ?>"
     data-text-failed="<?= e($t->text('review.failed')) ?>"
     data-text-done="<?= e($t->text('review.done')) ?>">

    <?php // ===== 2. Progress ===== ?>
    <progress id="review-progress" max="<?= e(count($moves)) ?>" value="<?= e($pliesDone) ?>"></progress>
    <p id="review-status" aria-live="polite"><?= e($t->text('review.progress', ['done' => $pliesDone, 'total' => count($moves)])) ?></p>
    <noscript><p class="muted"><?= e($t->text('review.needs_script')) ?></p></noscript>

    <?php // ===== 3. The notes so far ===== ?>
    <ol id="review-notes" class="text-list review-notes"<?= $mode === 'review' ? ' hidden' : '' ?>></ol>
</div>

<script src="<?= e($basePath) ?>/assets/js/review/review-page.js?v=3"></script>
