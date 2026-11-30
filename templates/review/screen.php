<?php
/**
 * The review screen (A145, A179): the game on the shared replay, with the
 * same seven controls as after a game, and the tutor beside it.
 *
 * From top to bottom (on a phone; on a wide screen the replay's table and
 * the tutor sit beside the board):
 * 1. back to the game, title;
 * 2. the replay: names, the board with the evaluation bar (Tutor-7), the seven
 *    controls (start, back, play backwards, stop, play forward, forward, end);
 * 3. the tutor panel: the tutor's face (it matches the moment, A182), the
 *    comment, "previous moment" and "next moment", a play button for each
 *    line the comment talks about (A181), and "Look deeper" (A148).
 *
 * review-screen.js runs it. Without JavaScript the comments are listed.
 *
 * Variables: $game (Game), $positions (list of positions, see ReviewController::screen()),
 * $tutor (int, 1-4), $orientation ('w' or 'b'), $white, $black (string), $depth (int),
 * $boardTheme (string), $basePath, $csrfToken, $t, $template.
 */

use PhpChess\Domain\Review\Tutor;

$gamePath = $basePath . '/games/' . $game->id;
// The tutor's faces, by mood, for the script.
$faces = [];
foreach (array_keys(Tutor::FACES) as $mood) {
    $faces[$mood] = $basePath . Tutor::facePath($tutor, $mood);
}
?>
<p><a class="icon-button" href="<?= e($gamePath) ?>" aria-label="<?= e($t->text('review.back_to_game')) ?>" title="<?= e($t->text('review.back_to_game')) ?>"><?= $template->render('partials/icon', ['icon' => 'back']) ?></a></p>

<h1><?= $template->render('partials/icon', ['icon' => 'review']) ?> <?= e($t->text('review.title')) ?></h1>

<div class="review-screen" id="review-screen"
     data-positions="<?= e((string) json_encode($positions)) ?>"
     data-faces="<?= e((string) json_encode($faces)) ?>"
     data-depth="<?= e($depth) ?>"
     data-worker-url="<?= e($basePath) ?>/assets/js/review/analysis.worker.js?v=3"
     data-text-line-played="<?= e($t->text('review.line_played')) ?>"
     data-text-line-best="<?= e($t->text('review.line_best')) ?>"
     data-text-line-deeper="<?= e($t->text('review.line_deeper')) ?>"
     data-text-back-to-game="<?= e($t->text('review.line_back')) ?>"
     data-text-thinking="<?= e($t->text('review.deeper_thinking')) ?>"
     data-text-deeper-done="<?= e($t->text('review.deeper_done')) ?>">

    <?= $template->render('partials/replay', [
        'replayId' => 'review-replay', 'white' => $white, 'black' => $black, 'orientation' => $orientation,
        'boardTheme' => $boardTheme, 'isLive' => false, 'showComments' => false, 'withEvalBar' => true,
        'basePath' => $basePath, 't' => $t, 'template' => $template,
    ]) ?>

    <?php // ===== The tutor ===== ?>
    <section class="tutor-panel" aria-label="<?= e($t->text('review.tutor')) ?>">
        <img class="tutor-face" data-tutor-face src="<?= e($faces['neutral']) ?>" alt="" width="96" height="96">
        <div class="tutor-talk">
            <p class="tutor-comment" data-tutor-comment aria-live="polite"></p>
            <div class="button-row needs-script">
                <button type="button" class="button button-secondary" data-moment="previous"><?= e($t->text('review.moment_previous')) ?></button>
                <button type="button" class="button" data-moment="next"><?= e($t->text('review.moment_next')) ?></button>
            </div>
            <div class="button-row needs-script" data-lines></div>
            <div class="button-row needs-script">
                <button type="button" class="button button-secondary" data-look-deeper><?= $template->render('partials/icon', ['icon' => 'analysis']) ?> <?= e($t->text('review.look_deeper')) ?></button>
                <span class="muted" data-deeper-status role="status"></span>
            </div>
        </div>
    </section>

    <?php // Without JavaScript: the comments as a list. ?>
    <noscript>
        <ul class="text-list">
            <?php foreach ($positions as $position) : ?>
                <?php if ($position['comment'] !== '') : ?>
                    <li><strong><?= e($position['san']) ?></strong> <?= e($position['comment']) ?></li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
    </noscript>
</div>

<?php // The board's own styles: squares, move markers and arrows (without them the markers show black). ?>
<link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/cm-chessboard/assets/chessboard.css">
<link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/cm-chessboard/assets/extensions/markers/markers.css">
<link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/cm-chessboard/assets/extensions/arrows/arrows.css">
<script type="module" src="<?= e($basePath) ?>/assets/js/review/review-screen.js?v=1"></script>
