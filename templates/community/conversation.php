<?php

/********************
 * ONE CONVERSATION *
 ********************/

/**
 * One conversation: the messages, oldest at the top, and the form
 * to write. While the page is open, messages.js asks every few seconds for
 * new ones and adds them (live while on the site).
 *
 * Variables: $other (User), $messages (list of array{id, from_user_id, body, created_at}),
 * $mayWrite (bool), $lastId (int), $user (User), $basePath, $csrfToken, $t.
 *
 * Shown by MessagesController.
 */
?>
<p class="button-row"><a class="button button-secondary" href="<?= e($basePath) ?>/messages"><?= $template->render('partials/icon', ['icon' => 'messages']) ?> <?= e($t->text('messages.title')) ?></a></p>

<ol class="message-list" id="message-list"
    data-poll-url="<?= e($basePath) ?>/messages/<?= e(rawurlencode($other->username)) ?>/new"
    data-last-id="<?= e($lastId) ?>">
    <?php foreach ($messages as $message) : ?>
        <li class="message<?= $message['from_user_id'] === $user->id ? ' is-mine' : '' ?>">
            <p><?= e($message['body']) ?></p>
            <span class="muted"><?= e(substr($message['created_at'], 0, 16)) ?></span>
        </li>
    <?php endforeach; ?>
</ol>
<span id="newest"></span>

<?php if ($mayWrite) : ?>
    <form method="post" action="<?= e($basePath) ?>/messages/<?= e(rawurlencode($other->username)) ?>" class="form message-form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
        <label for="body" class="visually-hidden"><?= e($t->text('messages.write')) ?></label>
        <textarea id="body" name="body" rows="3" maxlength="2000" required placeholder="<?= e($t->text('messages.write')) ?>"></textarea>
        <button type="submit" class="icon-button" title="<?= e($t->text('common.send')) ?>" aria-label="<?= e($t->text('common.send')) ?>"><?= $template->render('partials/icon', ['icon' => 'send']) ?></button>
    </form>
<?php else : ?>
    <p class="muted"><?= e($t->text('messages.cannot_write')) ?></p>
<?php endif; ?>
<script type="module" src="<?= e($basePath) ?>/assets/js/app/messages.js"></script>
