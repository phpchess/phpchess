<?php
/**
 * Installer step 5: creating the tables (INS-05).
 *
 * Variables: $pendingSteps (int), $stepsRun (list of string: the steps done by
 * the last click), $basePath, $csrfToken.
 * Texts come from lang/en.php (install.*, A231) through $t, the Translator.
 */
?>
<?php if ($stepsRun !== []) : ?>
    <p><?= e($t->text('install.migrations.done_now')) ?></p>
    <ul class="checks">
        <?php foreach ($stepsRun as $step) : ?>
            <li class="check-passed"><?= e($step) ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
<p><?= e($t->text('install.migrations.pending', ['count' => $pendingSteps])) ?></p>
<form method="post" action="<?= e($basePath) ?>/install/migrations">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <button type="submit"><?= e($t->text($pendingSteps > 0 ? 'install.migrations.run' : 'install.migrations.create_admin')) ?></button>
</form>
