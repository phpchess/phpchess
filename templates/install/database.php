<?php

/********************
 * INSTALLER STEP 3 *
 ********************/

/**
 * Installer step 3: database details.
 *
 * Only the three things every hosting panel shows are needed: the database
 * server, a user name and a password. phpChess finds or creates the database
 * itself (DatabaseFinder).
 *
 * Variables: $fields (array of the form's values, never the password),
 * $error (string), $checks (list of CheckResult, empty unless the database
 * checks failed), $basePath, $csrfToken, $template.
 * Texts come from lang/en.php (install.*) through $t, the Translator.
 *
 * Shown by InstallerController.
 */
?>
<p><?= e($t->text('install.database.intro')) ?></p>

<?php if ($error !== '') : ?>
    <p class="notice-error"><?= e($error) ?></p>
<?php endif; ?>
<?php if ($checks !== []) : ?>
    <?= $template->render('install/checks', ['checks' => $checks, 't' => $t]) ?>
<?php endif; ?>

<form method="post" action="<?= e($basePath) ?>/install/database" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <label><?= e($t->text('install.database.host')) ?> <input name="database_host" value="<?= e($fields['database_host'] ?? '') ?>" required></label>
    <label><?= e($t->text('account.username')) ?> <input name="database_user" value="<?= e($fields['database_user'] ?? '') ?>" autocomplete="off" required></label>
    <label><?= e($t->text('account.password')) ?> <input type="password" name="database_password" autocomplete="off"></label>

    <details>
        <summary><?= e($t->text('install.database.more')) ?></summary>
        <div class="form">
            <label><?= e($t->text('install.database.name')) ?> <input name="database_name" value="<?= e($fields['database_name'] ?? '') ?>"></label>
            <label><?= e($t->text('install.database.port')) ?> <input name="database_port" value="<?= e($fields['database_port'] ?? '') ?>" inputmode="numeric" required></label>
            <label><?= e($t->text('install.database.prefix')) ?> <input name="table_prefix" value="<?= e($fields['table_prefix'] ?? '') ?>" pattern="[a-z][a-z0-9_]{0,19}" required></label>
        </div>
    </details>

    <button type="submit"><?= e($t->text('install.database.connect')) ?></button>
</form>
