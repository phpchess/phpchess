<?php

/**********************************************
 * THE MIDDLE OF THE GAME PAGE'S BOARD HEADER *
 **********************************************/

/**
 * The middle of the game page's board header (partials/board_names): the
 * time control of a timed game, or the deadline of a correspondence game
 * (with the exact time as a hover text). game-page.js updates it.
 *
 * Variables: $game (Game), $t.
 *
 * Shown by templates/play/game.php.
 */
?>
<span class="header-clock" id="game-clock"
      data-deadline="<?= e($game->isRunning() && $game->moveDeadlineAt !== null ? gmdate('Y-m-d\TH:i:s\Z', $game->moveDeadlineAt) : '') ?>"
      title="<?= e($game->moveDeadlineAt !== null ? $t->text('game.deadline', ['time' => gmdate('Y-m-d H:i', $game->moveDeadlineAt) . ' UTC']) : '') ?>">
    <?php if ($game->isTimed()) : ?>
        <?= e($game->timeControl) ?>
    <?php elseif ($game->isRunning() && $game->moveDeadlineAt !== null) : ?>
        <?= e(gmdate('Y-m-d H:i', $game->moveDeadlineAt)) ?>
    <?php endif; ?>
</span>
