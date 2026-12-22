<?php

/********************************************************
 * SHOWN WHEN THE INSTALLER IS OPENED AFTER THE INSTALL *
 ********************************************************/

/**
 * Shown when the installer is opened after the install.
 *
 * Variables: $basePath.
 * Texts come from lang/en.php (install.*) through $t, the Translator.
 *
 * Shown by InstallerController.
 */
?>
<p><?= e($t->text('install.locked.text')) ?></p>
<p><?= $template->render('partials/rich_text', ['text' => $t->text('install.locked.update')]) ?></p>
<p><a class="button" href="<?= e($basePath) ?>/admin"><?= e($t->text('install.locked.admin_link')) ?></a></p>
