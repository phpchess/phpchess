<?php

/********************************
 * THE REVIEW SCREEN (TEMPLATE) *
 ********************************/

/**
 * The review screen: the game on the shared replay, with the
 * same seven controls as after a game, and the tutor beside it.
 *
 * From top to bottom (on a phone; on a wide screen the replay's table and
 * the tutor sit beside the board):
 * 1. the name, shown in the top bar (ReviewController passes it);
 * 2. the replay: names, the board with the evaluation bar, the seven
 *    controls (start, back, play backwards, stop, play forward, forward, end);
 * 3. the tutor in three boxes in a row above the board (or below it, a
 *    preference under Me; review/tutor_box.php): the face left of the
 *    board, the comment as wide as the board, the six icon buttons as wide
 *    as the move list.
 *
 * review-screen.js runs it. Without JavaScript the comments are listed.
 *
 * Variables: $game (Game), $positions (list of positions, see ReviewController::screen()),
 * $tutor (int, 1-4), $orientation ('w' or 'b'), $white, $black (string), $depth (int),
 * $boardTheme (string), $basePath, $csrfToken, $t, $template.
 *
 * Shown by ReviewController.
 */

use PhpChess\Domain\Review\Tutor;

$gamePath = $basePath . '/games/' . $game->id;
// The tutor's faces, by mood, for the script.
$faces = [];
foreach (array_keys(Tutor::FACES) as $mood) {
    $faces[$mood] = $basePath . Tutor::facePath($tutor, $mood);
}
?>

<div class="review-screen" id="review-screen"
     data-positions="<?= e((string) json_encode($positions)) ?>"
     data-faces="<?= e((string) json_encode($faces)) ?>"
     data-depth="<?= e($depth) ?>"
     data-worker-url="<?= e($basePath) ?>/assets/js/review/analysis.worker.js?v=4"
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
        // The tutor's three boxes around the board.
        'tutorTemplate' => 'review/tutor_box', 'tutorVariables' => ['faces' => $faces, 't' => $t, 'template' => $template],
    ]) ?>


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
<script type="module" src="<?= e($basePath) ?>/assets/js/review/review-screen.js?v=5"></script>
