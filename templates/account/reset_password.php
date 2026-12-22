<?php

/**********************************************
 * SETTING A NEW PASSWORD FROM THE RESET LINK *
 **********************************************/

/**
 * Setting a new password from the reset link.
 *
 * Variables: $token (string), $error (string), $basePath, $csrfToken, $t.
 *
 * Shown by AccountController.
 */
?>

<?php if ($error !== '') : ?>
    <p class="notice-error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<form method="post" action="<?= e($basePath) ?>/reset-password" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <label><?= e($t->text('password.new')) ?>
        <input type="password" name="password" autocomplete="new-password" required minlength="10">
    </label>
    <label><?= e($t->text('account.password_again')) ?>
        <input type="password" name="password_again" autocomplete="new-password" required minlength="10">
    </label>
    <button class="icon-button" type="submit" title="<?= e($t->text('reset.button')) ?>" aria-label="<?= e($t->text('reset.button')) ?>"><?= $template->render('partials/icon', ['icon' => 'key']) ?></button>
</form>
