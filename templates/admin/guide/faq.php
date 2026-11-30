<?php
/**
 * The admin FAQ (A173): short answers to what admins ask most.
 * A first version; English only until the German language file exists.
 * Each answer ends with what to do, in plain words (Admin-3).
 *
 * Variables: $warnings, $currentAdminPath, $basePath, $csrfToken, $t, $template.
 */
?>
<?= $template->render('admin/header', ['warnings' => $warnings, 'currentAdminPath' => $currentAdminPath, 'basePath' => $basePath, 't' => $t, 'csrfToken' => $csrfToken]) ?>

<h1><?= e($t->text('admin.guide.faq')) ?></h1>

<h2>The work list says a backup is due. What do I do?</h2>
<p>Open <a href="<?= e($basePath) ?>/admin/backup">Backups</a>, type your password and press "Download a backup". Keep the file on your own computer, not on the server. Once a week is a good habit.</p>

<h2>How do I put a backup back?</h2>
<p>On the same page, choose the file, type your password, tick the box and press "Read the backup back in". This replaces everything in the database with the backup. It only accepts a backup of the same phpChess version; for an older backup, see the manual (Restoring with phpMyAdmin).</p>

<h2>The restore self-test failed. Is my data in danger?</h2>
<p>No. The self-test only uses its own small test table. It means a restore from phpChess may not work on this server. Download a backup anyway, then follow the advice shown with the result, or ask your hosting company whether the database user may create and remove tables.</p>

<h2>An error keeps coming back, but the site works. Can I stop the reminders?</h2>
<p>Yes. On the <a href="<?= e($basePath) ?>/admin/errors">Errors</a> page, press "Ignore this kind". It no longer counts as waiting. You can undo that at any time with "Show again".</p>

<h2>Why can I not play as the admin?</h2>
<p>The technical admin runs the site; clubs and schools are run by their own admins and teachers. If you also want to play, switch it on in the work list under "Playing". Many admins keep a second, normal account for playing instead.</p>

<h2>A member wants to contact me. Where do their messages arrive?</h2>
<p>Members write through "Contact the admin". The messages wait under <a href="<?= e($basePath) ?>/admin/messages">Messages to the admins</a>, and you get at most one summary email a day.</p>

<h2 id="bugs">I found a bug in phpChess itself. Where do I report it?</h2>
<p>A bug recorder for all phpChess sites comes in a later version. Until then, copy the error text from the Errors page and report it where you downloaded phpChess.</p>

<h2>The site is getting slow.</h2>
<p>The daily speed check suggests an archive when typical pages slow down. Open <a href="<?= e($basePath) ?>/admin/archive">Archive</a> and follow its steps: old finished games move into a file and the site is fast again. Players can still look at their archived games. If it stays slow after archiving, ask your hosting company for more resources (memory, a faster database).</p>
