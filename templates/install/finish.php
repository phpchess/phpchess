<?php

/********************
 * INSTALLER STEP 6 *
 ********************/

/**
 * Installer step 6: lock the installer.
 *
 * Variables: $basePath, $csrfToken.
 * Texts come from lang/en.php (install.*) through $t, the Translator.
 *
 * Shown by InstallerController.
 */
?>
<p><?= e($t->text('install.finish.text')) ?></p>
<form method="post" action="<?= e($basePath) ?>/install/finish">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <button type="submit"><?= e($t->text('install.finish.button')) ?></button>
</form>
