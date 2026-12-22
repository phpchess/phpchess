<?php

/***************************
 * "FORGOT YOUR PASSWORD?" *
 ***************************/

/**
 * "Forgot your password?": asks for the email address.
 *
 * Variables: $error (string), $basePath, $csrfToken, $t.
 *
 * Shown by AccountController.
 */
?>
<p><?= e($t->text('forgot.explain')) ?></p>

<?php if ($error !== '') : ?>
    <p class="notice-error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<form method="post" action="<?= e($basePath) ?>/forgot-password" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <label><?= e($t->text('account.email')) ?>
        <input type="email" name="email" autocomplete="email" required>
    </label>
    <button class="icon-button" type="submit" title="<?= e($t->text('forgot.button')) ?>" aria-label="<?= e($t->text('forgot.button')) ?>"><?= $template->render('partials/icon', ['icon' => 'mail']) ?></button>
</form>
