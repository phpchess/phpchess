<?php
/**
 * Shown when someone other than the person who started the install opens the installer.
 *
 * Variables: $basePath.
 * Texts come from lang/en.php (install.*, A231) through $t, the Translator.
 */
?>
<p><?= e($t->text('install.not_owner.text')) ?></p>
<p><?= $template->render('partials/rich_text', ['text' => $t->text('install.not_owner.start_over')]) ?></p>
