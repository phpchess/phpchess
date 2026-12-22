<?php

/**************
 * LOGIN FORM *
 **************/

/**
 * Login form, with "remember me" and the "send the link again" button.
 *
 * Variables: $nameOrEmail (string), $error (string), $showResend (bool: the
 * account waits for email verification), $next (string, where to go after
 * login), $registrationIsOpen (bool), $basePath, $csrfToken, $t.
 * Actions are buttons; an empty slot waits for other ways to log in.
 *
 * Shown by AccountController.
 */
?>

<?php if ($error !== '') : ?>
    <p class="notice-error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<?php if ($showResend) : ?>
    <form method="post" action="<?= e($basePath) ?>/verify-email/send" class="inline-form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="name_or_email" value="<?= e($nameOrEmail) ?>">
        <button type="submit" class="icon-button" title="<?= e($t->text('verify.send_again')) ?>" aria-label="<?= e($t->text('verify.send_again')) ?>"><?= $template->render('partials/icon', ['icon' => 'mail']) ?></button>
    </form>
<?php endif; ?>

<form method="post" action="<?= e($basePath) ?>/login" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <input type="hidden" name="next" value="<?= e($next) ?>">
    <label><?= e($t->text('login.name_or_email')) ?>
        <input name="name_or_email" value="<?= e($nameOrEmail) ?>" autocomplete="username" required>
    </label>
    <label><?= e($t->text('account.password')) ?>
        <input type="password" name="password" autocomplete="current-password" required>
    </label>
    <label class="checkbox"><input type="checkbox" name="remember_me" value="yes"> <?= e($t->text('login.remember_me')) ?></label>
    <button class="icon-button" type="submit" title="<?= e($t->text('login.button')) ?>" aria-label="<?= e($t->text('login.button')) ?>"><?= $template->render('partials/icon', ['icon' => 'login']) ?></button>
</form>

<?php
/*
 * ===== Slot: other ways to log in =====
 * Empty on purpose, for a later optional way to log in. It was decided on
 * no Lichess login, so nothing fills it for now. Lichess is never
 * needed to play on this site.
 */
?>
<div class="login-other-ways" id="login-other-ways"></div>

<div class="button-row">
    <a class="button button-secondary" href="<?= e($basePath) ?>/forgot-password"><?= $template->render('partials/icon', ['icon' => 'key']) ?> <?= e($t->text('login.forgot_password')) ?></a>
    <?php if ($registrationIsOpen) : ?>
        <a class="button button-secondary" href="<?= e($basePath) ?>/register"><?= $template->render('partials/icon', ['icon' => 'user-add']) ?> <?= e($t->text('login.no_account')) ?></a>
    <?php endif; ?>
</div>
