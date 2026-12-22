<?php

/**********************
 * MY DATA (TEMPLATE) *
 **********************/

/**
 * My data: download all of it, or delete my account.
 *
 * Variables: $basePath, $csrfToken, $t.
 *
 * Shown by OwnDataController.
 */
?>

<section aria-labelledby="export-title">
    <h2 id="export-title"><?= e($t->text('own_data.export_title')) ?></h2>
    <p><?= e($t->text('own_data.export_explain')) ?></p>
    <p><a class="button" href="<?= e($basePath) ?>/account/data/export" download><?= $template->render('partials/icon', ['icon' => 'me']) ?> <?= e($t->text('own_data.export_button')) ?></a></p>
</section>

<section aria-labelledby="delete-title" class="danger-zone">
    <h2 id="delete-title"><?= e($t->text('own_data.delete_title')) ?></h2>
    <p><?= e($t->text('own_data.delete_explain')) ?></p>
    <form method="post" action="<?= e($basePath) ?>/account/delete" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
        <label for="password"><?= e($t->text('own_data.password')) ?></label>
        <input type="password" id="password" name="password" required autocomplete="current-password">
        <label class="checkbox"><input type="checkbox" name="confirm" value="yes" required> <?= e($t->text('own_data.confirm')) ?></label>
        <button type="submit" class="button-danger icon-button" title="<?= e($t->text('own_data.delete_button')) ?>" aria-label="<?= e($t->text('own_data.delete_button')) ?>" data-confirm><?= $template->render('partials/icon', ['icon' => 'trash']) ?></button>
    </form>
</section>
