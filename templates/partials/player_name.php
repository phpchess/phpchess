<?php

/*****************************************
 * A PLAYER'S NAME, WHEREVER IT IS SHOWN *
 *****************************************/

/**
 * A player's name, wherever it is shown: above a board, in game
 * lists, ratings and profiles. A computer player shows as "name" plus the
 * computer icon, with the word kept for screen readers.
 *
 * A computer player's account is marked by its state (User::STATE_COMPUTER);
 * its username keeps the ending " (computer)" only so it can never clash with
 * a member's name (members may not use brackets). That ending is never shown.
 * The icon is "computer" in partials/icon.php: one line to change.
 *
 * Variables: $name (string), $t, $template.
 *
 * Shown by templates/admin/games.php, templates/community/profile.php,
 * templates/partials/board_names.php, templates/play/game_card.php and
 * templates/play/ratings.php.
 */
$computerEnding = ' (computer)';
$isComputer = str_ends_with($name, $computerEnding);
$shownName = $isComputer ? substr($name, 0, -strlen($computerEnding)) : $name;
?>
<?= e($shownName) ?><?php if ($isComputer) : ?> <span class="computer-mark" title="<?= e($t->text('game.computer_player')) ?>"><?= $template->render('partials/icon', ['icon' => 'computer']) ?><span class="visually-hidden"><?= e($t->text('game.computer_player')) ?></span></span><?php endif; ?>
