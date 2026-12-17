<?php
/**
 * The review's tutor (A218), in three boxes, shown in the replay's side
 * column under the move list (under the board on a phone):
 * 1. the tutor's face (it matches the moment, A182);
 * 2. six icon buttons in 3 columns and 2 rows: first moment, previous
 *    moment, next moment, last moment, Look deeper (A148) and play the
 *    line the comment talks about (A181);
 * 3. the comment, at normal text size.
 *
 * review-screen.js runs it.
 *
 * Variables: $faces (array mood => address), $t, $template.
 */

$buttons = [
    // data-tutor-button => [icon, label key]
    'first' => ['replay-first', 'review.moment_first'],
    'previous' => ['replay-back', 'review.moment_previous'],
    'next' => ['replay-forward', 'review.moment_next'],
    'last' => ['replay-last', 'review.moment_last'],
    'deeper' => ['analysis', 'review.look_deeper'],
    'line' => ['replay-play', 'review.line_play'],
];
?>
<section class="review-tutor" aria-label="<?= e($t->text('review.tutor')) ?>">
    <?php // ===== 1. The face ===== ?>
    <div class="review-tutor-face">
        <img class="tutor-face" data-tutor-face src="<?= e($faces['neutral']) ?>" alt="" width="96" height="96">
    </div>

    <?php // ===== 2. The buttons: 3 columns, 2 rows ===== ?>
    <div class="review-tutor-buttons needs-script" role="group" aria-label="<?= e($t->text('review.tutor_buttons')) ?>">
        <?php foreach ($buttons as $name => [$icon, $labelKey]) : ?>
            <button type="button" class="icon-button" data-tutor-button="<?= e($name) ?>" aria-label="<?= e($t->text($labelKey)) ?>" title="<?= e($t->text($labelKey)) ?>"><?= $template->render('partials/icon', ['icon' => $icon]) ?></button>
        <?php endforeach; ?>
    </div>

    <?php // ===== 3. The comment ===== ?>
    <div class="review-tutor-text">
        <p class="tutor-comment" data-tutor-comment aria-live="polite"></p>
        <p class="muted" data-deeper-status role="status"></p>
    </div>
</section>
