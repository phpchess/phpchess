<?php

/***********************
 * THE DATABASE BACKUP *
 ***********************/

/**
 * The database backup.
 *
 *   1. download a backup (.sql.gz), after typing the password again;
 *   2. the restore self-test: does reading a backup back in work here?
 *   3. read a backup back in: replaces everything, password and a tick needed.
 *
 * Variables: $lastBackupAt (int, 0 = never), $remindDays (int), $isDue (bool),
 * $selfTestResult (string: 'passed', 'failed: ...' or ''), $selfTestAt (int),
 * $warnings, $currentAdminPath, $basePath, $csrfToken, $t, $template.
 *
 * Shown by BackupController.
 */
?>
<?= $template->render('admin/header', ['warnings' => $warnings, 'currentAdminPath' => $currentAdminPath, 'basePath' => $basePath, 't' => $t, 'csrfToken' => $csrfToken]) ?>

<p><?= e($t->text('backup.explain')) ?></p>

<?php if ($isDue) : ?>
    <p class="notice-warning" role="status"><?= e($t->text('backup.due', ['days' => $remindDays])) ?></p>
<?php endif; ?>

<section aria-labelledby="download-title">
    <h2 id="download-title">1. <?= e($t->text('backup.download_title')) ?></h2>
    <p><?= e($lastBackupAt === 0 ? $t->text('worklist.backups.never', ['days' => $remindDays]) : $t->text('worklist.backups.last', ['date' => gmdate('Y-m-d H:i', $lastBackupAt), 'days' => $remindDays])) ?></p>
    <form method="post" action="<?= e($basePath) ?>/admin/backup/download" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
        <label><?= e($t->text('backup.password')) ?>
            <input type="password" name="password" autocomplete="current-password" required>
        </label>
        <button type="submit" class="icon-button" title="<?= e($t->text('backup.download')) ?>" aria-label="<?= e($t->text('backup.download')) ?>"><?= $template->render('partials/icon', ['icon' => 'download']) ?></button>
    </form>
    <p class="hint"><?= e($t->text('backup.keep_it_safe')) ?></p>
</section>

<section aria-labelledby="selftest-title">
    <h2 id="selftest-title">2. <?= e($t->text('backup.selftest_title')) ?></h2>
    <p><?= e($t->text('backup.selftest_explain')) ?></p>
    <?php if ($selfTestResult !== '') : ?>
        <p class="<?= $selfTestResult === 'passed' ? 'notice-success' : 'notice-error' ?>" role="status">
            <?= e($t->text($selfTestResult === 'passed' ? 'backup.selftest_last_passed' : 'backup.selftest_last_failed', ['date' => gmdate('Y-m-d H:i', $selfTestAt), 'result' => $selfTestResult])) ?>
        </p>
        <?php if ($selfTestResult !== 'passed') : ?>
            <p class="hint"><?= e($t->text('worklist.safety.selftest_advice')) ?></p>
        <?php endif; ?>
    <?php endif; ?>
    <form method="post" action="<?= e($basePath) ?>/admin/backup/selftest" class="inline-form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
        <button type="submit" class="icon-button" title="<?= e($t->text('backup.selftest_run')) ?>" aria-label="<?= e($t->text('backup.selftest_run')) ?>"><?= $template->render('partials/icon', ['icon' => 'test']) ?></button>
    </form>
</section>

<section aria-labelledby="restore-title" class="danger-zone">
    <h2 id="restore-title">3. <?= e($t->text('backup.restore_title')) ?></h2>
    <p><?= e($t->text('backup.restore_explain')) ?></p>
    <form method="post" action="<?= e($basePath) ?>/admin/backup/restore" enctype="multipart/form-data" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
        <label for="backup-file"><?= e($t->text('backup.file')) ?></label>
        <input type="file" id="backup-file" name="backup" accept=".gz,.sql,application/gzip" required>
        <label><?= e($t->text('backup.password')) ?>
            <input type="password" name="password" autocomplete="current-password" required>
        </label>
        <label class="checkbox"><input type="checkbox" name="replace_everything" value="yes" required> <?= e($t->text('backup.replace_everything')) ?></label>
        <button type="submit" class="button-danger icon-button" title="<?= e($t->text('backup.restore')) ?>" aria-label="<?= e($t->text('backup.restore')) ?>" data-confirm><?= $template->render('partials/icon', ['icon' => 'upload']) ?></button>
    </form>
</section>
