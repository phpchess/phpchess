<?php

/******************************
 * THE LINE ABOVE EVERY BOARD *
 ******************************/

/**
 * The line above every board: White's queen, name and
 * material on the left, whose turn it is in the middle, Black's on the right.
 * The game page adds the ratings, the clocks and the time control; a
 * replay, a review or a study board shows the same line without them.
 *
 * position-facts.js fills in the material ("+2") and shows the arrow of the
 * side to move; the board's own script calls it on every move.
 *
 * Variables:
 *   $white, $black (string)           the names; '' shows "White" / "Black"
 *   $basePath (string)                for the queen pictures
 *   $whiteNote, $blackNote (string)   optional: shown muted after the name, e.g. the rating "(1520?)"
 *   $clocks (array{w: string, b: string}|null) optional: the players' clocks (ids clock-w, clock-b; game-page.js runs them)
 *   $middleHtml (string)              optional, already escaped: what sits between the turn arrows (the game's clock line)
 *   $t, $template
 *
 * Shown by templates/partials/replay.php, templates/play/game.php and
 * templates/study/board.php.
 */
$whiteName = $white !== '' ? $white : $t->text('game.white');
$blackName = $black !== '' ? $black : $t->text('game.black');
$whiteNote ??= '';
$blackNote ??= '';
$clocks ??= null;
$middleHtml ??= '';
$queenSprite = $basePath . '/assets/vendor/cm-chessboard/assets/pieces/standard.svg';
?>
<div class="game-header board-names">
    <span class="header-player">
        <svg class="header-queen" viewBox="0 0 40 40" aria-label="<?= e($t->text('game.white')) ?>"><use href="<?= e($queenSprite) ?>#wq"/></svg>
        <span>
            <strong><?= $template->render('partials/player_name', ['name' => $whiteName, 't' => $t]) ?></strong>
            <?php if ($whiteNote !== '') : ?><span class="muted"><?= e($whiteNote) ?></span><?php endif; ?>
        </span>
        <span class="material-count" data-material="w"></span>
        <?php if ($clocks !== null) : ?>
            <span class="player-clock" id="clock-w"><?= e($clocks['w']) ?></span>
        <?php endif; ?>
    </span>
    <span class="header-middle">
        <span class="turn-arrow" data-turn="w" hidden title="<?= e($t->text('game.white_to_move')) ?>"><?= $template->render('partials/icon', ['icon' => 'turn-left']) ?></span>
        <?= $middleHtml ?>
        <span class="turn-arrow" data-turn="b" hidden title="<?= e($t->text('game.black_to_move')) ?>"><?= $template->render('partials/icon', ['icon' => 'turn-right']) ?></span>
    </span>
    <span class="header-player header-player-black">
        <?php if ($clocks !== null) : ?>
            <span class="player-clock" id="clock-b"><?= e($clocks['b']) ?></span>
        <?php endif; ?>
        <span class="material-count" data-material="b"></span>
        <span>
            <strong><?= $template->render('partials/player_name', ['name' => $blackName, 't' => $t]) ?></strong>
            <?php if ($blackNote !== '') : ?><span class="muted"><?= e($blackNote) ?></span><?php endif; ?>
        </span>
        <svg class="header-queen" viewBox="0 0 40 40" aria-label="<?= e($t->text('game.black')) ?>"><use href="<?= e($queenSprite) ?>#bq"/></svg>
    </span>
</div>
