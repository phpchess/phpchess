<?php

/*************
 * ONE CLASS *
 *************/

/**
 * One class: the members with their games, login cards
 * and passwords; adding students; the class limit.
 *
 * Variables: $class (array{id, name, limit_to_class}),
 * $members (list of array{id, username, role, last_seen_at, running, finished}),
 * $basePath, $csrfToken, $t.
 *
 * Shown by SchoolController.
 */
$classPath = $basePath . '/school/classes/' . $class['id'];
?>
<p class="button-row"><a class="button button-secondary" href="<?= e($basePath) ?>/school"><?= $template->render('partials/icon', ['icon' => 'school']) ?> <?= e($t->text('school.title')) ?></a></p>

<form method="post" action="<?= e($classPath) ?>/limit" class="form form-inline">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <label class="checkbox"><input type="checkbox" name="limit" value="yes"<?= $class['limit_to_class'] ? ' checked' : '' ?>> <?= e($t->text('school.limit_to_class')) ?></label>
    <button type="submit" class="icon-button" title="<?= e($t->text('common.save')) ?>" aria-label="<?= e($t->text('common.save')) ?>"><?= $template->render('partials/icon', ['icon' => 'save']) ?></button>
</form>

<h2><?= e($t->text('school.members')) ?></h2>
<?php if ($members === []) : ?>
    <p class="muted"><?= e($t->text('school.no_members')) ?></p>
<?php else : ?>
    <form method="post" action="<?= e($classPath) ?>/cards" class="form-inline">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
        <button type="submit" class="icon-button" title="<?= e($t->text('school.print_all_cards')) ?>" aria-label="<?= e($t->text('school.print_all_cards')) ?>"><?= $template->render('partials/icon', ['icon' => 'print']) ?></button>
        <span class="muted"><?= e($t->text('school.cards_replace')) ?></span>
    </form>
    <ul class="card-list">
        <?php foreach ($members as $member) : ?>
            <li class="card">
                <p class="card-title">
                    <strong><?= e($member['username']) ?></strong>
                    <span class="muted"><?= e($t->text('role.' . $member['role'])) ?></span>
                </p>
                <p>
                    <a href="<?= e($basePath) ?>/school/students/<?= e($member['id']) ?>/games"><?= e($t->text('school.games_count', ['running' => $member['running'], 'finished' => $member['finished']])) ?></a>
                </p>
                <details>
                    <summary><?= e($t->text('school.manage')) ?></summary>
                    <div class="button-row">
                        <form method="post" action="<?= e($classPath) ?>/cards" class="inline-form">
                            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="user" value="<?= e($member['id']) ?>">
                            <button type="submit" class="icon-button" title="<?= e($t->text('school.new_card')) ?>" aria-label="<?= e($t->text('school.new_card')) ?>"><?= $template->render('partials/icon', ['icon' => 'card']) ?></button>
                        </form>
                        <form method="post" action="<?= e($classPath) ?>/members/<?= e($member['id']) ?>/revoke-card" class="inline-form">
                            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                            <button type="submit" class="icon-button" title="<?= e($t->text('school.revoke_card')) ?>" aria-label="<?= e($t->text('school.revoke_card')) ?>" data-confirm><?= $template->render('partials/icon', ['icon' => 'remove']) ?></button>
                        </form>
                        <form method="post" action="<?= e($classPath) ?>/members/<?= e($member['id']) ?>/remove" class="inline-form">
                            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                            <button type="submit" class="icon-button" title="<?= e($t->text('school.remove_member')) ?>" aria-label="<?= e($t->text('school.remove_member')) ?>" data-confirm><?= $template->render('partials/icon', ['icon' => 'user-remove']) ?></button>
                        </form>
                    </div>
                    <form method="post" action="<?= e($classPath) ?>/members/<?= e($member['id']) ?>/password" class="form form-inline">
                        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                        <label for="password-<?= e($member['id']) ?>"><?= e($t->text('school.new_password')) ?></label>
                        <input type="text" id="password-<?= e($member['id']) ?>" name="password" minlength="10" autocomplete="off" required>
                        <button type="submit" class="icon-button" title="<?= e($t->text('school.set_password')) ?>" aria-label="<?= e($t->text('school.set_password')) ?>"><?= $template->render('partials/icon', ['icon' => 'key']) ?></button>
                    </form>
                </details>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<h2><?= e($t->text('school.add_students')) ?></h2>
<form method="post" action="<?= e($classPath) ?>/students" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <label for="names"><?= e($t->text('school.names_one_per_line')) ?></label>
    <textarea id="names" name="names" rows="8" required></textarea>
    <button type="submit" class="icon-button" title="<?= e($t->text('school.create_students')) ?>" aria-label="<?= e($t->text('school.create_students')) ?>" data-confirm><?= $template->render('partials/icon', ['icon' => 'user-add']) ?></button>
</form>

<h2><?= e($t->text('school.add_existing')) ?></h2>
<form method="post" action="<?= e($classPath) ?>/members" class="form form-inline">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <label for="username"><?= e($t->text('school.username')) ?></label>
    <input type="text" id="username" name="username" required maxlength="40">
    <button type="submit" class="icon-button" title="<?= e($t->text('school.add')) ?>" aria-label="<?= e($t->text('school.add')) ?>"><?= $template->render('partials/icon', ['icon' => 'user-add']) ?></button>
</form>
