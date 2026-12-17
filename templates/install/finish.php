<?php
/**
 * Installer step 6: lock the installer (INS-06).
 *
 * Variables: $basePath, $csrfToken.
 * Texts come from lang/en.php (install.*, A231) through $t, the Translator.
 */
?>
<p><?= e($t->text('install.finish.text')) ?></p>
<form method="post" action="<?= e($basePath) ?>/install/finish">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <button type="submit"><?= e($t->text('install.finish.button')) ?></button>
</form>
