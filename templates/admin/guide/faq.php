<?php

/*****************
 * THE ADMIN FAQ *
 *****************/

/**
 * The admin FAQ: short answers to what admins ask most.
 * The texts are in lang/en.php (admin.guide.faq.*).
 * Each answer ends with what to do, in plain words.
 *
 * Variables: $warnings, $currentAdminPath, $basePath, $csrfToken, $t, $template.
 *
 * Shown by GuideController.
 */

// The questions in order (texts admin.guide.faq.<name> and .<name>.1 in lang/en.php).
// A name is also the question's anchor: the work list links to #bugs.
$questions = ['backup_due', 'restore', 'self_test', 'ignore_error', 'admin_play', 'contact', 'bugs', 'slow'];
?>
<?= $template->render('admin/header', ['warnings' => $warnings, 'currentAdminPath' => $currentAdminPath, 'basePath' => $basePath, 't' => $t, 'csrfToken' => $csrfToken]) ?>

<?php foreach ($questions as $question) : ?>
    <h2 id="<?= e(str_replace('_', '-', $question)) ?>"><?= e($t->text('admin.guide.faq.' . $question)) ?></h2>
    <p><?= $template->render('partials/rich_text', ['text' => $t->text("admin.guide.faq.{$question}.1"), 'basePath' => $basePath]) ?></p>
<?php endforeach; ?>
