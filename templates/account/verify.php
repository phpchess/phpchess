<?php

/**********************
 * EMAIL VERIFICATION *
 **********************/

/**
 * Email verification: the link from the email opens this page; the
 * button confirms. (Opening a link never changes anything.)
 *
 * Variables: $token (string, from the link), $basePath, $csrfToken, $t.
 *
 * Shown by AccountController.
 */
?>
<p><?= e($t->text('verify.explain')) ?></p>
<form method="post" action="<?= e($basePath) ?>/verify-email">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <button class="icon-button" type="submit" title="<?= e($t->text('verify.button')) ?>" aria-label="<?= e($t->text('verify.button')) ?>"><?= $template->render('partials/icon', ['icon' => 'check']) ?></button>
</form>
