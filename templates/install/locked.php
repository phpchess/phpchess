<?php
/**
 * Shown when the installer is opened after the install (INS-06, A54).
 *
 * Variables: $basePath.
 * Texts come from lang/en.php (install.*, A231) through $t, the Translator.
 */
?>
<p><?= e($t->text('install.locked.text')) ?></p>
<p><?= $template->render('partials/rich_text', ['text' => $t->text('install.locked.update')]) ?></p>
<p><a class="button" href="<?= e($basePath) ?>/admin"><?= e($t->text('install.locked.admin_link')) ?></a></p>
