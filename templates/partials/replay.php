<?php

/***************************
 * THE GAME REPLAY'S PARTS *
 ***************************/

/**
 * The game replay's parts: the board, the comment
 * line, the seven controls and the move table. assets/js/learn/replay.js
 * runs them; the page's own script starts it (study-game.js, tv.js).
 *
 * The controls, from left to right:
 *   |<< start, << back one move, < play backwards, = stop,
 *   > play forward, >> forward one move, >>| end (on TV: the live game).
 *
 * Layout (play.css): the board always fits the screen with a margin, and
 * the move table sits beside it (below it on a phone held upright); only
 * the table scrolls, never the page.
 *
 * Variables: $replayId (string, the element's id), $boardTheme (string),
 * $white, $black (string, optional: the names above the board), $orientation ('w' or 'b', optional:
 * the colour at the bottom, the viewer's own in an own game), $isLive (bool: Lichess TV), $showComments (bool: the comment panel under the
 * move table; Lichess TV games have no comments), $withEvalBar (bool, optional: the evaluation bar
 * beside the board, the review screen), $tutorTemplate (string, optional: the review's tutor,
 * whose three boxes become cells of the replay's grid around the board, with $tutorVariables), $basePath, $t, $template.
 *
 * Shown by templates/learn/game.php, templates/learn/tv.php and
 * templates/review/screen.php.
 */
$controls = [
    'first' => 'replay.first',
    'back' => 'replay.back',
    'play-back' => 'replay.play_back',
    'stop' => 'replay.stop',
    'play' => 'replay.play',
    'forward' => 'replay.forward',
    'last' => $isLive ? 'replay.live' : 'replay.last',
];
?>
<div class="replay" id="<?= e($replayId) ?>" data-base-path="<?= e($basePath) ?>" data-orientation="<?= e(($orientation ?? 'w') === 'b' ? 'b' : 'w') ?>">
<div class="replay-layout">
    <div class="replay-board">
        <?= $template->render('partials/board_names', ['white' => $white ?? '', 'black' => $black ?? '', 'basePath' => $basePath, 't' => $t]) ?>
        <?php if ($withEvalBar ?? false) : ?>
            <?php // The evaluation bar beside the board, like a thermometer, with the move's swing.?>
            <?php // The bar hangs just outside the board's left edge, so the board keeps the size it has on every replay page. ?>
            <div class="replay-board-wrap">
                <div class="eval-bar" data-eval-bar title="<?= e($t->text('review.eval_bar')) ?>"><span class="eval-bar-black"></span><span class="eval-bar-text" data-eval-text></span></div>
                <div class="board-frame board-theme-<?= e($boardTheme) ?>" data-replay-board></div>
            </div>
        <?php else : ?>
            <div class="board-frame board-theme-<?= e($boardTheme) ?>" data-replay-board></div>
        <?php endif; ?>
        <p class="replay-controls" role="group" aria-label="<?= e($t->text('replay.controls')) ?>">
            <?php foreach ($controls as $control => $labelKey) : ?>
                <button type="button" class="icon-button" data-replay="<?= e($control) ?>" aria-label="<?= e($t->text($labelKey)) ?>" title="<?= e($t->text($labelKey)) ?>">
                    <?= $template->render('partials/icon', ['icon' => 'replay-' . $control]) ?>
                </button>
            <?php endforeach; ?>
        </p>
    </div>

    <?php // ===== Beside the board: the move table and the comments =====?>
    <div class="replay-side">
    <div class="replay-table-box">
        <table class="replay-table">
            <caption class="visually-hidden"><?= e($t->text('study.moves')) ?></caption>
            <thead>
                <tr><th scope="col">#</th><th scope="col"><?= e($t->text('replay.white')) ?></th><th scope="col"><?= e($t->text('replay.black')) ?></th></tr>
            </thead>
            <tbody data-replay-moves></tbody>
        </table>
    </div>
    <?php if ($showComments) : ?>
        <?php // The PGN's comment on the move on the board (plain text, checked by the content scanner). ?>
        <section class="replay-comments" aria-label="<?= e($t->text('replay.comment')) ?>">
            <h2 class="replay-comments-title"><?= e($t->text('replay.comment')) ?></h2>
            <p data-replay-comment aria-live="polite"></p>
        </section>
    <?php endif; ?>
    </div>
    <?php if (($tutorTemplate ?? '') !== '') : ?>
        <?= $template->render($tutorTemplate, $tutorVariables ?? []) ?>
    <?php endif; ?>
</div>
</div>
