<?php

/********************
 * INSTALLER STEP 1 *
 ********************/

/**
 * Installer step 1: pre-flight checks.
 *
 * Variables: $checks (list of CheckResult), $canContinue (bool),
 * $basePath, $csrfToken (string), $template (PhpChess\Http\Template).
 * Texts come from lang/en.php (install.*) through $t, the Translator.
 *
 * Shown by InstallerController.
 */
?>
<p><?= e($t->text('install.preflight.intro')) ?></p>
<?= $template->render('install/checks', ['checks' => $checks, 't' => $t]) ?>
<?php if ($canContinue) : ?>
    <form method="post" action="<?= e($basePath) ?>/install/preflight">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
        <button type="submit"><?= e($t->text('install.continue')) ?></button>
    </form>
<?php else : ?>
    <p class="notice-error"><?= e($t->text('install.preflight.fix_red')) ?></p>
<?php endif; ?>
