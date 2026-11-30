<?php
/**
 * Shown once the install is finished (INS-06, A23).
 *
 * Variables: $installerRemoved (bool: the installer deleted its own files),
 * $lichessFound (bool: lichess.org answered the connection check, A93),
 * $backupProblem (string: '' when the restore self-test passed, A177), $basePath.
 */
?>
<p class="notice-success">phpChess is installed.</p>
<p>Testing that a database backup can be read back in&hellip;
    <?php if ($backupProblem === '') : ?>
        <strong>success.</strong> You can download backups and restore them on the admin page "Backups".
    <?php else : ?>
        <strong>failed</strong> (<?= e($backupProblem) ?>). Your data is safe: the test used its own small table. Downloading backups still works; to read one back in, use phpMyAdmin (see the admin manual), or ask your hosting company whether the database user may create and remove tables.
    <?php endif; ?>
</p>
<p>Checking connection to lichess.org for content&hellip;
    <?php if ($lichessFound) : ?>
        <strong>success.</strong> You can switch on Lichess content on the admin page "Lichess".
    <?php else : ?>
        <strong>failed</strong> (configure from settings &rarr; Lichess &rarr; Internet connection). phpChess works fully without it; Lichess content stays off.
    <?php endif; ?>
</p>
<?php if ($installerRemoved) : ?>
    <p>The installer has removed itself from the server, so nobody can run it again.</p>
<?php else : ?>
    <p class="notice-warning">The installer is locked, but this server did not let it delete its own files. Please delete the folders <code>src/Install</code> and <code>templates/install</code> with your FTP program.</p>
<?php endif; ?>
<p>Recommended next steps:</p>
<ul>
    <li>Make <code>config/config.php</code> read-only (permission 444) with your FTP program.</li>
    <li>If your host offers cron jobs, run <code>php public/cron.php</code> every minute. Without one, phpChess runs its background jobs during page visits.</li>
</ul>
<p><a class="button" href="<?= e($basePath) ?>/">Go to your chess site</a></p>
