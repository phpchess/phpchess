<?php

/******************************************
 * LICHESS TV ON OUR OWN BOARD (TEMPLATE) *
 ******************************************/

/**
 * Lichess TV on our own board: no iframe.
 *
 * tv.js asks our server for the game now on the chosen channel
 * (GET /learn/tv/now) every few seconds and plays the new moves on the
 * shared replay (partials/replay.php, replay.js), so it looks live. Our
 * server asks lichess.org, at most once every 10 seconds for all viewers,
 * and the game's PGN passes the content scanner like every other game.
 * Only shown while "external content" is on.
 *
 * When a game ends, tv.js shows the box "Game ended: White won. Next game?"
 * over the board (Yes: the next game; No: stay on it in replay mode).
 *
 * Variables: $channels (list of string: Lichess's channel keys), $chosenChannel (string), $boardTheme (string), $basePath, $t, $template.
 *
 * Shown by LearnController.
 */
?>

<div class="lichess-tv" id="lichess-tv" data-base-path="<?= e($basePath) ?>" data-text-error="<?= e($t->text('lichess.unavailable')) ?>"
     data-text-white-won="<?= e($t->text('tv.ended_white')) ?>" data-text-black-won="<?= e($t->text('tv.ended_black')) ?>"
     data-text-draw="<?= e($t->text('tv.ended_draw')) ?>" data-text-ended="<?= e($t->text('tv.ended')) ?>">
    <fieldset class="choice-group">
        <legend><?= e($t->text('tv.channel')) ?></legend>
        <?php foreach ($channels as $index => $channel) : ?>
            <label class="choice">
                <input type="radio" name="channel" value="<?= e($channel) ?>"<?= $channel === $chosenChannel ? ' checked' : '' ?>>
                <span><?= e($t->text('tv.channel.' . $channel)) ?></span>
            </label>
        <?php endforeach; ?>
    </fieldset>

    <p id="lichess-tv-players" class="lichess-tv-players" aria-live="polite"></p>
    <p id="lichess-tv-status" class="muted" role="status"></p>
    <?= $template->render('partials/replay', ['replayId' => 'lichess-tv-replay', 'boardTheme' => $boardTheme, 'isLive' => true, 'showComments' => false, 'basePath' => $basePath, 't' => $t]) ?>

    <?php // After "No" in the box: the next game is one button away. ?>
    <p class="button-row centred"><button type="button" class="icon-button" id="lichess-tv-next" hidden title="<?= e($t->text('tv.next_game')) ?>" aria-label="<?= e($t->text('tv.next_game')) ?>"><?= $template->render('partials/icon', ['icon' => 'next']) ?></button></p>

    <?php // The box over the board when a game ends (tv.js fills in the result). ?>
    <div class="tv-ended" id="lichess-tv-ended" role="dialog" aria-modal="false" aria-labelledby="lichess-tv-ended-text" hidden>
        <p id="lichess-tv-ended-text"></p>
        <p><?= e($t->text('tv.next_question')) ?></p>
        <p class="button-row centred">
            <button type="button" class="icon-button button-yes" data-answer="yes" title="<?= e($t->text('common.yes')) ?>" aria-label="<?= e($t->text('common.yes')) ?>"><?= $template->render('partials/icon', ['icon' => 'check']) ?></button>
            <button type="button" class="icon-button button-no" data-answer="no" title="<?= e($t->text('common.no')) ?>" aria-label="<?= e($t->text('common.no')) ?>"><?= $template->render('partials/icon', ['icon' => 'close']) ?></button>
        </p>
    </div>
</div>

<p class="hint"><?= e($t->text('tv.credit')) ?></p>

<link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/cm-chessboard/assets/chessboard.css">
<link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/cm-chessboard/assets/extensions/markers/markers.css">
<script type="module" src="<?= e($basePath) ?>/assets/js/learn/tv.js?v=6"></script><?php // ?v=6: a new address, so browsers drop the old copy they kept ?>
