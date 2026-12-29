<?php

/*****************
 * SITE SETTINGS *
 *****************/

/**
 * Site settings: name, address, language, skin, approval of new accounts.
 *
 * Variables: $siteName (string), $siteAddress (string), $siteLanguage (string), $languages (list of string),
 * $skinName (string), $skins (array: folder => name), $approvalRequired (bool),
 * $warnings, $currentAdminPath, $basePath, $csrfToken, $t, $template.
 *
 * Shown by SettingsController.
 */
?>
<?= $template->render('admin/header', ['warnings' => $warnings, 'currentAdminPath' => $currentAdminPath, 'basePath' => $basePath, 't' => $t, 'csrfToken' => $csrfToken]) ?>


<form method="post" action="<?= e($basePath) ?>/admin/settings" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <label><?= e($t->text('admin.settings.site_name')) ?>
        <input name="site_name" value="<?= e($siteName) ?>" maxlength="60" required>
    </label>
    <label><?= e($t->text('admin.settings.site_address')) ?>
        <input type="url" name="site_address" value="<?= e($siteAddress) ?>" maxlength="255" required inputmode="url" autocapitalize="off" spellcheck="false" placeholder="https://example.org/chess" aria-describedby="site-address-help">
    </label>
    <p class="hint" id="site-address-help"><?= e($t->text('admin.settings.site_address_help')) ?></p>
    <label><?= e($t->text('admin.settings.language')) ?>
        <select name="site_language">
            <?php foreach ($languages as $language) : ?>
                <option value="<?= e($language) ?>"<?= $language === $siteLanguage ? ' selected' : '' ?>><?= e($t->text('language.' . $language)) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label><?= e($t->text('admin.settings.skin')) ?>
        <select name="skin">
            <?php foreach ($skins as $folder => $name) : ?>
                <option value="<?= e($folder) ?>"<?= $folder === $skinName ? ' selected' : '' ?>><?= e($name) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="checkbox"><input type="checkbox" name="approval_required" value="yes"<?= $approvalRequired ? ' checked' : '' ?>> <?= e($t->text('admin.settings.approval_required')) ?></label>
    <button class="icon-button" type="submit" title="<?= e($t->text('common.save')) ?>" aria-label="<?= e($t->text('common.save')) ?>"><?= $template->render('partials/icon', ['icon' => 'save']) ?></button>
</form>
