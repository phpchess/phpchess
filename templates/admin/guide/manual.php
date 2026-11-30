<?php
/**
 * The admin manual (A173): how to run phpChess, in short sections.
 * A first version; English only for now. Each part links to the page
 * where the work is done.
 *
 * Variables: $warnings, $currentAdminPath, $basePath, $csrfToken, $t, $template.
 */

use PhpChess\Version;

?>
<?= $template->render('admin/header', ['warnings' => $warnings, 'currentAdminPath' => $currentAdminPath, 'basePath' => $basePath, 't' => $t, 'csrfToken' => $csrfToken]) ?>

<h1><?= e($t->text('admin.guide.manual')) ?></h1>

<nav aria-label="<?= e($t->text('admin.guide.manual')) ?>">
    <ul class="text-list">
        <li><a href="#work-list">The work list</a></li>
        <li><a href="#backups">Backups and restoring</a></li>
        <li><a href="#phpmyadmin">Restoring with phpMyAdmin</a></li>
        <li><a href="#errors">Errors</a></li>
        <li><a href="#reminders">Tasks and reminders</a></li>
        <li><a href="#updates">Updates</a></li>
        <li><a href="#performance">Speed and the archive</a></li>
    </ul>
</nav>

<h2 id="work-list">The work list</h2>
<p>The admin start page lists everything that waits for you, by area: safety, backups, errors, messages, tasks, reminders, speed, playing and this guide. A number next to an area tells how many things wait. Grey lines only inform. Click a line to go where the work is done.</p>

<h2 id="backups">Backups and restoring</h2>
<p>On <a href="<?= e($basePath) ?>/admin/backup">Backups</a> you download the whole database as one file (.sql.gz), after typing your password again. phpChess writes it itself, piece by piece, so it also works on hosting without special tools, and no copy is left on the server. The work list reminds you when the last backup is older than 7 days; you can change the days, or switch the reminder off, under Tasks and reminders.</p>
<p>To restore, choose the file on the same page. phpChess first reads the whole file to check that it is complete and from the same version, and only then replaces the data, all at once: if anything goes wrong, nothing changes.</p>
<p>The restore self-test backs up a small test table, removes it, reads it back and compares. It runs once when phpChess is installed, and whenever you press its button.</p>

<h2 id="phpmyadmin">Restoring with phpMyAdmin</h2>
<p>A backup is a normal SQL file. To move to a new server, or to restore a backup of an older version: create an empty database, open it in phpMyAdmin, choose Import and select the backup file (phpMyAdmin reads .gz files). Then point the config file (config/config.php) at that database and open the admin area. If database updates are waiting, press "Run updates now".</p>

<h2 id="errors">Errors</h2>
<p>phpChess never shows errors to visitors; it writes them to its log. The <a href="<?= e($basePath) ?>/admin/errors">Errors</a> page groups the log by kind, says how often and where each happened, and what you can do. "Mark handled" hides an error until it happens again. "Ignore this kind" is for errors you cannot change while the site works.</p>

<h2 id="reminders">Tasks and reminders</h2>
<p>Under <a href="<?= e($basePath) ?>/admin/tasks">Tasks and reminders</a> you find recurring tasks, such as the weekly chat review. Press "Done" and the task comes back after its interval. You can add your own. The reminder panel on the same page switches each kind of reminder on or off. When something waits longer than 14 days (you can change the days), the admins get a summary email, at most once a week. Teachers and club admins have their own tasks page and can switch their summary off.</p>
<p>Tournament organisers get an email the day before their tournament starts, and when a round is overdue. Reminders for lessons and arranged sessions come with the lessons.</p>

<h2 id="updates">Updates</h2>
<p>This is phpChess <?= e(Version::CURRENT) ?>. A check for new versions, and safe automatic updates, come in a later version. Until then: download the new release, upload its files over the old ones (keep config/config.php and the storage folder), then open the admin area and press "Run updates now" if the banner asks for it.</p>

<h2 id="performance">Speed and the archive</h2>
<p>Every day phpChess times a few typical reads. When they get slow, the work list suggests an archive. Old finished games, messages and logs then move into a compressed file, which you also download and keep. Players still see their archived games, view only, under "Archived games". If the site is still slow afterwards, ask your hosting company for more resources.</p>
