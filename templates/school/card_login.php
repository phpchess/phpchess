<?php

/********************************
 * LOGGING IN WITH A LOGIN CARD *
 ********************************/

/**
 * Logging in with a login card. The card's link opens this page;
 * one tap on the button logs in. The button is needed because some apps
 * open links in the background to preview them, which would use up the
 * one-time card.
 *
 * Variables: $token (string, '' when the link is broken), $basePath, $csrfToken, $t.
 *
 * Shown by SchoolController.
 */
?>
<?php if ($token === '') : ?>
    <p><?= e($t->text('school.card_not_valid')) ?></p>
<?php else : ?>
    <form method="post" action="<?= e($basePath) ?>/c/<?= e($token) ?>" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
        <button type="submit" class="icon-button" title="<?= e($t->text('school.card_login_button')) ?>" aria-label="<?= e($t->text('school.card_login_button')) ?>"><?= $template->render('partials/icon', ['icon' => 'login']) ?></button>
    </form>
<?php endif; ?>
