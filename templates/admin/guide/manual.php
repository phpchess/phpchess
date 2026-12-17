<?php
/**
 * The admin manual (A173): how to run phpChess, in short sections.
 * Each part links to the page where the work is done. The texts are in
 * lang/en.php (admin.guide.manual.*).
 *
 * Variables: $warnings, $currentAdminPath, $basePath, $csrfToken, $t, $template.
 */

use PhpChess\Version;

// The sections in order: name => how many paragraphs (texts admin.guide.manual.<name>.<n>, A231).
$sections = ['work_list' => 1, 'backups' => 3, 'phpmyadmin' => 1, 'errors' => 1, 'reminders' => 2, 'updates' => 1, 'performance' => 1];
?>
<?= $template->render('admin/header', ['warnings' => $warnings, 'currentAdminPath' => $currentAdminPath, 'basePath' => $basePath, 't' => $t, 'csrfToken' => $csrfToken]) ?>

<nav aria-label="<?= e($t->text('admin.guide.manual')) ?>">
    <ul class="text-list">
        <?php foreach (array_keys($sections) as $section) : ?>
            <li><a href="#<?= e(str_replace('_', '-', $section)) ?>"><?= e($t->text('admin.guide.manual.' . $section)) ?></a></li>
        <?php endforeach; ?>
    </ul>
</nav>

<?php foreach ($sections as $section => $paragraphCount) : ?>
    <h2 id="<?= e(str_replace('_', '-', $section)) ?>"><?= e($t->text('admin.guide.manual.' . $section)) ?></h2>
    <?php for ($paragraph = 1; $paragraph <= $paragraphCount; $paragraph++) : ?>
        <p><?= $template->render('partials/rich_text', ['text' => $t->text("admin.guide.manual.{$section}.{$paragraph}", ['version' => Version::CURRENT]), 'basePath' => $basePath]) ?></p>
    <?php endfor; ?>
<?php endforeach; ?>
