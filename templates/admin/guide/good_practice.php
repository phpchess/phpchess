<?php

/***************************
 * THE GOOD-PRACTICE GUIDE *
 ***************************/

/**
 * The good-practice guide: habits that keep a phpChess site safe
 * and pleasant. The texts are in lang/en.php (admin.guide.practice.*).
 *
 * Variables: $warnings, $currentAdminPath, $basePath, $csrfToken, $t, $template.
 *
 * Shown by GuideController.
 */

// The lists in order: name => how many points (texts admin.guide.practice.<name>.<n> in lang/en.php).
$lists = ['weekly' => 5, 'monthly' => 3, 'always' => 5];
?>
<?= $template->render('admin/header', ['warnings' => $warnings, 'currentAdminPath' => $currentAdminPath, 'basePath' => $basePath, 't' => $t, 'csrfToken' => $csrfToken]) ?>

<?php foreach ($lists as $list => $pointCount) : ?>
    <h2><?= e($t->text('admin.guide.practice.' . $list)) ?></h2>
    <ul class="text-list">
        <?php for ($point = 1; $point <= $pointCount; $point++) : ?>
            <li><?= e($t->text("admin.guide.practice.{$list}.{$point}")) ?></li>
        <?php endfor; ?>
    </ul>
<?php endforeach; ?>
