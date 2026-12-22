<?php

/*********************
 * REGISTRATION FORM *
 *********************/

/**
 * Registration form.
 *
 * Variables: $username, $email (string, what was typed), $error (string),
 * $basePath, $csrfToken, $t.
 *
 * Shown by AccountController.
 */
?>

<?php if ($error !== '') : ?>
    <p class="notice-error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<form method="post" action="<?= e($basePath) ?>/register" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <label><?= e($t->text('account.username')) ?>
        <input name="username" value="<?= e($username) ?>" autocomplete="username" required minlength="3" maxlength="40">
        <span class="hint"><?= e($t->text('account.username_rules')) ?></span>
    </label>
    <label><?= e($t->text('account.email')) ?>
        <input type="email" name="email" value="<?= e($email) ?>" autocomplete="email" required>
    </label>
    <label><?= e($t->text('account.password')) ?>
        <input type="password" name="password" autocomplete="new-password" required minlength="10">
        <span class="hint"><?= e($t->text('account.password_too_short', ['length' => 10])) ?></span>
    </label>
    <label><?= e($t->text('account.password_again')) ?>
        <input type="password" name="password_again" autocomplete="new-password" required minlength="10">
    </label>
    <label><?= e($t->text('register.strength')) ?>
        <select name="strength">
            <?php foreach (array_keys(\PhpChess\Domain\Rating\Ratings::STRENGTH_BANDS) as $band) : ?>
                <option value="<?= e($band) ?>"><?= e($t->text('register.strength.' . $band)) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <p class="hint"><?= e($t->text('register.strength_hint')) ?></p>

    <button class="icon-button" type="submit" title="<?= e($t->text('register.button')) ?>" aria-label="<?= e($t->text('register.button')) ?>"><?= $template->render('partials/icon', ['icon' => 'user-add']) ?></button>
</form>

<p class="button-row"><a class="button button-secondary" href="<?= e($basePath) ?>/login"><?= $template->render('partials/icon', ['icon' => 'login']) ?> <?= e($t->text('register.have_account')) ?></a></p>
