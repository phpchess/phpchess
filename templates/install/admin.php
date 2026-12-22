<?php

/********************
 * INSTALLER STEP 4 *
 ********************/

/**
 * Installer step 4: the first admin account.
 *
 * Variables: $error (string), $username (string), $email (string), $basePath, $csrfToken.
 * Texts come from lang/en.php (install.*) through $t, the Translator.
 *
 * Shown by InstallerController.
 */
?>
<p><?= e($t->text('install.admin.intro')) ?></p>
<?php if ($error !== '') : ?>
    <p class="notice-error"><?= e($error) ?></p>
<?php endif; ?>
<form method="post" action="<?= e($basePath) ?>/install/admin" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <label><?= e($t->text('account.username')) ?> <input name="username" value="<?= e($username) ?>" autocomplete="username" required></label>
    <label><?= e($t->text('account.email')) ?> <input type="email" name="email" value="<?= e($email) ?>" autocomplete="email" required></label>
    <label><?= e($t->text('install.admin.password_hint')) ?> <input type="password" name="password" autocomplete="new-password" minlength="10" required></label>
    <label><?= e($t->text('account.password_again')) ?> <input type="password" name="password_again" autocomplete="new-password" minlength="10" required></label>
    <button type="submit"><?= e($t->text('install.continue')) ?></button>
</form>
