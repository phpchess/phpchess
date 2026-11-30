<?php
/**
 * One archived game, view only (Admin-1 area 8): the players, the result and
 * the moves as text. There are no buttons: an archived game cannot change.
 *
 * Variables: $game (array from ArchivedGames::gameFor()), $names (array of
 * user id => name), $basePath, $t.
 */

// The moves numbered in pairs: "1. e4 e5 2. Nf3 ..."
$moveText = '';
foreach ($game['moves'] as $index => $san) {
    $moveText .= ($index % 2 === 0 ? (intdiv($index, 2) + 1) . '. ' : '') . $san . ' ';
}
?>
<h1><?= e(($names[$game['white_id']] ?? '?') . ' – ' . ($names[$game['black_id']] ?? '?')) ?></h1>
<p><?= e($t->text('archived_games.result', ['result' => $game['result'], 'date' => substr($game['ended_at'], 0, 10)])) ?></p>
<p class="hint"><?= e($t->text('archived_games.view_only')) ?></p>
<?php if ($game['start_fen'] !== '' && $game['start_fen'] !== 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1') : ?>
    <p><?= e($t->text('archived_games.start_position')) ?> <code><?= e($game['start_fen']) ?></code></p>
<?php endif; ?>
<p class="move-text"><?= e(trim($moveText)) ?></p>
<p><a href="<?= e($basePath) ?>/archived-games"><?= e($t->text('archived_games.back')) ?></a></p>
