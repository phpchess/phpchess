<?php

/****************************************************************************************
 * SHOWN WHEN SOMEONE OTHER THAN THE PERSON WHO STARTED THE INSTALL OPENS THE INSTALLER *
 ****************************************************************************************/

/**
 * Shown when someone other than the person who started the install opens the installer.
 *
 * Variables: $basePath.
 * Texts come from lang/en.php (install.*) through $t, the Translator.
 *
 * Shown by InstallerController.
 */
?>
<p><?= e($t->text('install.not_owner.text')) ?></p>
<p><?= $template->render('partials/rich_text', ['text' => $t->text('install.not_owner.start_over')]) ?></p>
