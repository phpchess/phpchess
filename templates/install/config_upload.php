<?php
/**
 * Shown when phpChess cannot write config/config.php itself (INS-02).
 *
 * Variables: $fileContents (string, the whole file), $basePath.
 * Texts come from lang/en.php (install.*, A231) through $t, the Translator.
 */
?>
<p><?= $template->render('partials/rich_text', ['text' => $t->text('install.config_upload.intro')]) ?></p>
<ol>
    <li><?= e($t->text('install.config_upload.copy')) ?></li>
    <li><?= $template->render('partials/rich_text', ['text' => $t->text('install.config_upload.save_as')]) ?></li>
    <li><?= $template->render('partials/rich_text', ['text' => $t->text('install.config_upload.upload')]) ?></li>
</ol>
<pre class="config-file"><?= e($fileContents) ?></pre>
<p><a class="button" href="<?= e($basePath) ?>/install"><?= e($t->text('install.config_upload.done')) ?></a></p>
