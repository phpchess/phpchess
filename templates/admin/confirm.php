<?php

/*******************************************************
 * THE ADMIN CONFIRMS THEIR PASSWORD BEFORE ADMIN WORK *
 *******************************************************/

/**
 * The admin confirms their password before admin work.
 *
 * Variables: $error (string), $next (string, the admin page to go to), $basePath, $csrfToken, $t.
 *
 * Shown by DashboardController.
 */
?>
<p><?= e($t->text('admin.confirm.explain')) ?></p>

<?php if ($error !== '') : ?>
    <p class="notice-error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<form method="post" action="<?= e($basePath) ?>/admin/confirm" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <input type="hidden" name="next" value="<?= e($next) ?>">
    <label><?= e($t->text('account.password')) ?>
        <input type="password" name="password" autocomplete="current-password" required>
    </label>
    <button class="icon-button button-yes" type="submit" title="<?= e($t->text('admin.confirm.button')) ?>" aria-label="<?= e($t->text('admin.confirm.button')) ?>"><?= $template->render('partials/icon', ['icon' => 'check']) ?></button>
</form>
