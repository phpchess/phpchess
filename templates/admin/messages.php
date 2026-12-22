<?php

/*****************************************************
 * MESSAGES FROM MEMBERS TO THE ADMINS, NEWEST FIRST *
 *****************************************************/

/**
 * Messages from members to the admins, newest first.
 * An unread message has a "Mark as read" button; to answer, the admin
 * writes to the member through the normal messages.
 *
 * Variables: $messages (list of arrays from AdminMessageRepository::list()),
 * $warnings, $currentAdminPath, $basePath, $csrfToken, $t, $template.
 *
 * Shown by AdminInboxController.
 */
?>
<?= $template->render('admin/header', ['warnings' => $warnings, 'currentAdminPath' => $currentAdminPath, 'basePath' => $basePath, 't' => $t, 'csrfToken' => $csrfToken]) ?>

<p><?= e($t->text('admin_messages.explain')) ?></p>

<?php if ($messages === []) : ?>
    <p><?= e($t->text('admin_messages.none')) ?></p>
<?php endif; ?>

<?php foreach ($messages as $message) : ?>
    <article class="card<?= $message['read_at'] === null ? '' : ' muted' ?>">
        <h2><?= e($message['subject']) ?></h2>
        <p class="hint"><?= e($t->text('admin_messages.from', ['name' => $message['sender'], 'date' => gmdate('Y-m-d H:i', $message['created_at'])])) ?></p>
        <p class="preserve-lines"><?= e($message['body']) ?></p>
        <div class="button-row">
            <?php if ($message['sender'] !== '') : ?>
                <a class="button button-secondary" href="<?= e($basePath) ?>/messages/<?= e(rawurlencode($message['sender'])) ?>"><?= $template->render('partials/icon', ['icon' => 'messages']) ?> <?= e($t->text('admin_messages.answer')) ?></a>
            <?php endif; ?>
            <?php if ($message['read_at'] === null) : ?>
                <form method="post" action="<?= e($basePath) ?>/admin/messages/<?= e($message['id']) ?>/read" class="inline-form">
                    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                    <button type="submit" class="icon-button" title="<?= e($t->text('admin_messages.mark_read')) ?>" aria-label="<?= e($t->text('admin_messages.mark_read')) ?>"><?= $template->render('partials/icon', ['icon' => 'check']) ?></button>
                </form>
            <?php endif; ?>
        </div>
    </article>
<?php endforeach; ?>
