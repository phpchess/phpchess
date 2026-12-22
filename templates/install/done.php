<?php

/**************************************
 * SHOWN ONCE THE INSTALL IS FINISHED *
 **************************************/

/**
 * Shown once the install is finished.
 *
 * Variables: $installerRemoved (bool: the installer deleted its own files),
 * $lichessFound (bool: lichess.org answered the connection check),
 * $backupProblem (string: '' when the restore self-test passed), $basePath.
 * Texts come from lang/en.php (install.*) through $t, the Translator.
 *
 * Shown by InstallerController.
 */
?>
<p class="notice-success"><?= e($t->text('install.done.installed')) ?></p>
<p><?= e($t->text('install.done.backup_test')) ?>
    <?php if ($backupProblem === '') : ?>
        <strong><?= e($t->text('install.done.success')) ?></strong> <?= e($t->text('install.done.backup_ok')) ?>
    <?php else : ?>
        <strong><?= e($t->text('install.done.failed')) ?></strong> <?= e($t->text('install.done.backup_failed', ['problem' => $backupProblem])) ?>
    <?php endif; ?>
</p>
<p><?= e($t->text('install.done.lichess_test')) ?>
    <?php if ($lichessFound) : ?>
        <strong><?= e($t->text('install.done.success')) ?></strong> <?= e($t->text('install.done.lichess_ok')) ?>
    <?php else : ?>
        <strong><?= e($t->text('install.done.failed')) ?></strong> <?= e($t->text('install.done.lichess_failed')) ?>
    <?php endif; ?>
</p>
<?php if ($installerRemoved) : ?>
    <p><?= e($t->text('install.done.removed')) ?></p>
<?php else : ?>
    <p class="notice-warning"><?= $template->render('partials/rich_text', ['text' => $t->text('install.done.not_removed')]) ?></p>
<?php endif; ?>
<p><?= e($t->text('install.done.next_steps')) ?></p>
<ul>
    <li><?= $template->render('partials/rich_text', ['text' => $t->text('install.done.read_only')]) ?></li>
    <li><?= $template->render('partials/rich_text', ['text' => $t->text('install.done.cron')]) ?></li>
</ul>
<p><a class="button" href="<?= e($basePath) ?>/"><?= e($t->text('install.done.go_to_site')) ?></a></p>
