<?php
/**
 * The good-practice guide (A173): habits that keep a phpChess site safe
 * and pleasant. A first version; English only for now.
 *
 * Variables: $warnings, $currentAdminPath, $basePath, $csrfToken, $t, $template.
 */
?>
<?= $template->render('admin/header', ['warnings' => $warnings, 'currentAdminPath' => $currentAdminPath, 'basePath' => $basePath, 't' => $t, 'csrfToken' => $csrfToken]) ?>

<h1><?= e($t->text('admin.guide.good_practice')) ?></h1>

<h2>Every week</h2>
<ul class="text-list">
    <li>Download a backup and keep it on your own computer (Backups).</li>
    <li>Look at the work list. Anything with a number waits for you.</li>
    <li>Read the messages from members and answer them.</li>
    <li>Look through the chat and news (the "weekly chat review" task reminds you).</li>
    <li>Post something new in the news, so members see the site is alive.</li>
</ul>

<h2>Every month</h2>
<ul class="text-list">
    <li>Run the restore self-test on the Backups page.</li>
    <li>Look at the Errors page. Mark what you fixed as handled, and ignore what you cannot change.</li>
    <li>Check that the newest version of phpChess is installed.</li>
</ul>

<h2>Always</h2>
<ul class="text-list">
    <li>Use a long password that you use nowhere else.</li>
    <li>Use the site over https, so passwords travel safely.</li>
    <li>Keep the technical admin account for running the site; play with a normal account.</li>
    <li>Give clubs and schools their own admins or teachers, instead of doing their work yourself.</li>
    <li>Never upload a backup to a public place: it holds every member's data.</li>
</ul>
