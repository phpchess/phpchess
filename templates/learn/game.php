<?php
/**
 * One study game on a board, move by move (Lichess-1, L-03).
 *
 * The board, the replay controls and the move table are the shared
 * replay (partials/replay.php, replay.js; Play-6, Play-7, Play-8), started by
 * study-game.js. Without JavaScript the PGN is still shown.
 * A game from Lichess gets a plain link to it on lichess.org (A75): a link,
 * not a request, so it works the same with the switch off.
 *
 * Variables: $game (array from StudyRepository::findGame), $theme (array{id, title}|null),
 * $positions (list of array{fen: string, san: string, from: string, to: string, comment: string}),
 * $isComplete (bool: false when the board couldn't follow every move, Lichess-4),
 * $isOwn (bool: the viewer's own game, with Keep and Remove), $ownGameDays (int, 0 = never removed),
 * $lichessLink (string, '' for an upload),
 * $orientation ('w' or 'b', optional: the colour at the bottom, Play-10), $boardTheme (string), $backPath (string, optional), $basePath, $csrfToken, $t, $template.
 */
// Back to the theme, to Learn, or where the page was opened from ($backPath, broadcasts).
$backPath ??= $theme === null ? '/learn' : '/learn/themes/' . $theme['id'];
?>
<p><a class="icon-button" href="<?= e($basePath . $backPath) ?>" aria-label="<?= e($theme['title'] ?? $t->text('learn.title')) ?>" title="<?= e($theme['title'] ?? $t->text('learn.title')) ?>"><?= $template->render('partials/icon', ['icon' => 'back']) ?></a></p>

<h1><?= e(($game['white'] !== '' ? $game['white'] : '?') . ' – ' . ($game['black'] !== '' ? $game['black'] : '?')) ?> <span class="muted"><?= e($game['result']) ?></span></h1>
<p class="muted"><?= e(implode(' · ', array_filter([$game['opening'], $game['event'], $game['played_on']], static fn (string $part): bool => $part !== '' && !str_contains($part, '?')))) ?></p>

<div class="study-game" id="study-game" data-positions="<?= e((string) json_encode($positions)) ?>">
    <?= $template->render('partials/replay', ['replayId' => 'study-game-replay', 'white' => $game['white'], 'black' => $game['black'], 'orientation' => $orientation ?? 'w', 'boardTheme' => $boardTheme, 'isLive' => false, 'showComments' => true, 'basePath' => $basePath, 't' => $t]) ?>
</div>

<?php if ($isOwn) : ?>
    <?php // A player's own game: when it goes, and the Keep and Remove buttons (Lichess-2, A92). ?>
    <p class="muted">
        <?php if ($game['is_kept'] || $ownGameDays === 0) : ?>
            <?= e($t->text('study.stays')) ?>
        <?php else : ?>
            <?= e($t->text('study.removed_on', ['date' => gmdate('Y-m-d', $game['created_at'] + $ownGameDays * 86400)])) ?>
        <?php endif; ?>
    </p>
    <div class="button-row">
        <form method="post" action="<?= e($basePath) ?>/learn/games/<?= e($game['id']) ?>/keep" class="inline-form">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
            <button type="submit" class="button button-secondary"><?= e($t->text($game['is_kept'] ? 'study.stop_keeping' : 'study.keep')) ?></button>
        </form>
        <form method="post" action="<?= e($basePath) ?>/learn/games/<?= e($game['id']) ?>/remove" class="inline-form">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
            <button type="submit" class="icon-button" aria-label="<?= e($t->text('study.remove')) ?>" title="<?= e($t->text('study.remove')) ?>"><?= $template->render('partials/icon', ['icon' => 'remove']) ?></button>
        </form>
    </div>
<?php endif; ?>

<?php // The game on the study board, to add side lines and comments (Tutor-2, A136). ?>
<form method="post" action="<?= e($basePath) ?>/learn/boards/new" class="inline-form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <input type="hidden" name="from" value="study">
    <input type="hidden" name="id" value="<?= e($game['id']) ?>">
    <button type="submit" class="button button-secondary"><?= $template->render('partials/icon', ['icon' => 'study_board']) ?> <?= e($t->text('study_board.open')) ?></button>
</form>

<?php if (!$isComplete) : ?>
    <p class="notice notice-error"><?= e($t->text('study.incomplete')) ?></p>
<?php endif; ?>

<details>
    <summary><?= e($t->text('study.pgn')) ?></summary>
    <pre class="study-game-pgn" id="study-game-pgn"><?= e($game['pgn']) ?></pre>
    <p class="button-row">
        <button type="button" class="button button-secondary" id="study-game-copy" data-copied="<?= e($t->text('study.copied')) ?>"><?= e($t->text('study.copy_pgn')) ?></button>
    </p>
</details>

<?php if ($lichessLink !== '') : ?>
    <p><a href="<?= e($lichessLink) ?>" target="_blank" rel="noopener noreferrer"><?= $template->render('partials/icon', ['icon' => 'link', 'size' => 20]) ?> <?= e($t->text('study.on_lichess')) ?></a></p>
<?php endif; ?>

<link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/cm-chessboard/assets/chessboard.css">
<link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/cm-chessboard/assets/extensions/markers/markers.css">
<?php // ?v=4: a new address, so browsers drop the old copy they kept. ?>
<script type="module" src="<?= e($basePath) ?>/assets/js/learn/study-game.js?v=4"></script>
