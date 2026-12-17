<?php
/**
 * Installer step 1: pre-flight checks (INS-03).
 *
 * Variables: $checks (list of CheckResult), $canContinue (bool),
 * $basePath, $csrfToken (string), $template (PhpChess\Http\Template).
 * Texts come from lang/en.php (install.*, A231) through $t, the Translator.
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
