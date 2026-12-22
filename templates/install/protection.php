<?php

/********************
 * INSTALLER STEP 2 *
 ********************/

/**
 * Installer step 2: protection self-test.
 *
 * Variables: $testResult (null before the test, else an array with "result",
 * "exposedUrls" and "testedUrls"), $nginxSnippet (string), $basePath, $csrfToken.
 * Texts come from lang/en.php (install.*) through $t, the Translator.
 *
 * Shown by InstallerController.
 */
?>
<p><?= $template->render('partials/rich_text', ['text' => $t->text('install.protection.intro')]) ?></p>

<?php if ($testResult !== null && $testResult['result'] === 'exposed') : ?>
    <div class="notice-error">
        <p><?= $template->render('partials/rich_text', ['text' => $t->text('install.protection.exposed')]) ?></p>
        <ul>
            <?php foreach ($testResult['exposedUrls'] as $url) : ?>
                <li><code><?= e($url) ?></code></li>
            <?php endforeach; ?>
        </ul>
        <p><?= $template->render('partials/rich_text', ['text' => $t->text('install.protection.how_to_fix')]) ?></p>
        <ol>
            <li><?= $template->render('partials/rich_text', ['text' => $t->text('install.protection.fix_domain')]) ?></li>
            <li><?= $template->render('partials/rich_text', ['text' => $t->text('install.protection.fix_htaccess')]) ?></li>
            <li><?= e($t->text('install.protection.fix_nginx')) ?></li>
        </ol>
        <pre><?= e($nginxSnippet) ?></pre>
        <p><?= e($t->text('install.protection.then_again')) ?></p>
    </div>
<?php endif; ?>

<?php if ($testResult !== null && $testResult['result'] === 'unknown') : ?>
    <div class="notice-warning">
        <p><?= e($t->text('install.protection.unknown')) ?></p>
        <ul>
            <?php foreach ($testResult['testedUrls'] as $url) : ?>
                <li><code><?= e($url) ?></code></li>
            <?php endforeach; ?>
        </ul>
        <form method="post" action="<?= e($basePath) ?>/install/protection">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
            <label><input type="checkbox" name="manually_checked" value="yes" required> <?= e($t->text('install.protection.checked_by_hand')) ?></label>
            <button type="submit"><?= e($t->text('install.continue')) ?></button>
        </form>
    </div>
<?php endif; ?>

<form method="post" action="<?= e($basePath) ?>/install/protection">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <button type="submit"><?= e($t->text($testResult === null ? 'install.protection.run' : 'install.protection.run_again')) ?></button>
</form>
