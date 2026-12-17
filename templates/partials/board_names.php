<?php
/**
 * The line above a replay or study board (Play-10, A144): White's name and
 * material on the left, whose turn it is in the middle, Black's on the right.
 * The same look as the game page's header, without clocks.
 *
 * position-facts.js fills in the material ("+2") and shows the arrow of the
 * side to move; the board's own script calls it on every move.
 *
 * Variables: $white, $black (string, the names; '' shows "White"/"Black"), $t, $template.
 */
$whiteName = $white !== '' ? $white : $t->text('game.white');
$blackName = $black !== '' ? $black : $t->text('game.black');
?>
<div class="game-header board-names">
    <span class="header-player">
        <strong><?= $template->render('partials/player_name', ['name' => $whiteName, 't' => $t, 'template' => $template]) ?></strong>
        <span class="material-count" data-material="w"></span>
    </span>
    <span class="header-middle">
        <span class="turn-arrow" data-turn="w" hidden title="<?= e($t->text('game.white_to_move')) ?>"><?= $template->render('partials/icon', ['icon' => 'turn-left']) ?></span>
        <span class="turn-arrow" data-turn="b" hidden title="<?= e($t->text('game.black_to_move')) ?>"><?= $template->render('partials/icon', ['icon' => 'turn-right']) ?></span>
    </span>
    <span class="header-player header-player-black">
        <span class="material-count" data-material="b"></span>
        <strong><?= $template->render('partials/player_name', ['name' => $blackName, 't' => $t, 'template' => $template]) ?></strong>
    </span>
</div>
