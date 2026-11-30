<?php
/**
 * Writing to the admins (A174): a subject and a message. The admins see it
 * in their work list and get at most one summary email a day.
 *
 * Variables: $subject, $body, $error (string), $basePath, $csrfToken, $t.
 */
?>
<h1><?= e($t->text('contact_admin.title')) ?></h1>
<p><?= e($t->text('contact_admin.explain')) ?></p>

<?php if ($error !== '') : ?>
    <p class="notice-error" role="alert"><?= e($error) ?></p>
<?php endif; ?>

<form method="post" action="<?= e($basePath) ?>/contact-admin" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <label><?= e($t->text('contact_admin.subject')) ?>
        <input type="text" name="subject" maxlength="200" value="<?= e($subject) ?>" required>
    </label>
    <label><?= e($t->text('contact_admin.body')) ?>
        <textarea name="body" rows="8" maxlength="5000" required><?= e($body) ?></textarea>
    </label>
    <button type="submit"><?= e($t->text('contact_admin.send')) ?></button>
</form>
