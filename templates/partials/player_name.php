<?php
/**
 * A player's name as shown above a board (A227): a computer player's name
 * ends in " (computer)" (A8, A53); that ending is shown as the computer
 * icon instead, with the word kept for screen readers.
 *
 * Variables: $name (string), $t, $template.
 */
$computerEnding = ' (computer)';
$isComputer = str_ends_with($name, $computerEnding);
$shownName = $isComputer ? substr($name, 0, -strlen($computerEnding)) : $name;
?>
<?= e($shownName) ?><?php if ($isComputer) : ?> <span class="computer-mark" title="<?= e($t->text('game.computer_player')) ?>"><?= $template->render('partials/icon', ['icon' => 'computer']) ?><span class="visually-hidden"><?= e($t->text('game.computer_player')) ?></span></span><?php endif; ?>
