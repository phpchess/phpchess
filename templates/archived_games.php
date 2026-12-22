<?php

/********************************
 * MY ARCHIVED GAMES, VIEW ONLY *
 ********************************/

/**
 * My archived games, view only. The admin moved them out of
 * the database into an archive file to keep the site fast; they can still
 * be looked at here, but not played on or changed.
 *
 * Variables: $games (list of arrays from ArchivedGames::listFor()),
 * $names (array of user id => name), $basePath, $t.
 *
 * Shown by ContactAdminController.
 */
?>
<p><?= e($t->text('archived_games.explain')) ?></p>

<?php if ($games === []) : ?>
    <p><?= e($t->text('archived_games.none')) ?></p>
<?php else : ?>
    <ul class="text-list">
        <?php foreach ($games as $game) : ?>
            <li>
                <a href="<?= e($basePath) ?>/archived-games/<?= e($game['id']) ?>">
                    <?= e(($names[$game['white_id']] ?? '?') . ' – ' . ($names[$game['black_id']] ?? '?')) ?>
                </a>
                <?= e($game['result']) ?>, <?= e(substr($game['ended_at'], 0, 10)) ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
