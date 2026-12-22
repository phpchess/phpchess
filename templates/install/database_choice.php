<?php

/****************************************************************
 * INSTALLER STEP 3, WHEN THE ACCOUNT CAN USE SEVERAL DATABASES *
 ****************************************************************/

/**
 * Installer step 3, when the account can use several databases.
 *
 * The login details are kept in the session meanwhile, so only the choice is sent.
 *
 * Variables: $choices (list of string, database names), $message (string),
 * $basePath, $csrfToken.
 * Texts come from lang/en.php (install.*) through $t, the Translator.
 *
 * Shown by InstallerController.
 */
?>
<p><?= e($message) ?> <?= e($t->text('install.database.choice_note')) ?></p>
<form method="post" action="<?= e($basePath) ?>/install/database" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <input type="hidden" name="picked_from_list" value="yes">
    <?php foreach ($choices as $index => $name) : ?>
        <label class="choice"><input type="radio" name="database_name" value="<?= e($name) ?>" <?= $index === 0 ? 'checked' : '' ?>> <?= e($name) ?></label>
    <?php endforeach; ?>
    <button type="submit"><?= e($t->text('install.database.use_this')) ?></button>
</form>
