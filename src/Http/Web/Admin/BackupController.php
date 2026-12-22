<?php

/*******************
 * THE BACKUP PAGE *
 *******************/

declare(strict_types=1);

namespace PhpChess\Http\Web\Admin;

use PhpChess\Domain\ActionRefused;
use PhpChess\Domain\System\Backup;
use PhpChess\Http\Request;
use PhpChess\Http\Response;
use PhpChess\Kernel\Services;

/**
 * The backup page: download a database backup, read one
 * back, and run the restore self-test.
 *
 * Addresses (Routes.php), admins only:
 *   GET  /admin/backup            when the last backup was made, the forms
 *   POST /admin/backup/download   the backup as .sql.gz, with its size; asks the password again
 *   POST /admin/backup/restore    reads an uploaded backup back in; asks the password again
 *   POST /admin/backup/selftest   backs up and restores a small test table
 *
 * The download and the restore ask for the password on their own form,
 * even though the admin confirmed it when opening the admin area: a backup
 * holds every member's data, a restore replaces everything.
 *
 * Called by the router.
 */
final class BackupController
{
    public function __construct(
        private readonly Services $services, // every service of the site, built on first use
        private readonly AdminPages $pages, // the logged-in admin, texts and the frame of admin pages
    ) {
    }

    /***************************
     * BACKUP CONTROLLER: SHOW *
     ***************************/

    /** Answers GET /admin/backup. */
    public function show(Request $request): Response
    {
        $backup = $this->services->backup();

        return $this->pages->render($request, 'admin/backup', 'admin.backup.title', [
            'lastBackupAt' => $backup->lastBackupAt(),
            'remindDays' => $backup->remindDays(),
            'isDue' => $backup->isDue($this->services->now),
            'selfTestResult' => $backup->selfTestResult(),
            'selfTestAt' => $this->services->settings()->getInt('backup.selftest_at'),
        ]);
    }

    /*******************************
     * BACKUP CONTROLLER: DOWNLOAD *
     *******************************/

    /** Answers POST /admin/backup/download. */
    public function download(Request $request): Response
    {
        $refusal = $this->checkPassword($request);
        if ($refusal !== null) {
            return $refusal;
        }
        $this->pages->audit($request, 'backup.download', 'Database backup downloaded.');
        $backup = $this->services->backup();
        $now = $this->services->now;
        // A big database takes a while; the download must not stop half-way.
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        // The backup goes into a temporary stream first (memory, then PHP's
        // temp folder; never the web folder), so the browser is told its
        // exact size and knows when the download is complete.
        $temporary = fopen('php://temp', 'w+b');
        if ($temporary === false) {
            return $this->pages->redirect($request, '/admin/backup', 'error', 'backup.cannot_write');
        }
        $backup->writeGzip($temporary, $now);
        $size = (int) ftell($temporary);
        rewind($temporary);

        return Response::stream(Backup::fileName($now), 'application/gzip', function () use ($temporary): void {
            fpassthru($temporary);
            fclose($temporary);
        })->withHeader('Content-Length', (string) $size);
    }

    /******************************
     * BACKUP CONTROLLER: RESTORE *
     ******************************/

    /** Answers POST /admin/backup/restore. */
    public function restore(Request $request): Response
    {
        $refusal = $this->checkPassword($request);
        if ($refusal !== null) {
            return $refusal;
        }
        if ($request->formValue('replace_everything') !== 'yes') {
            return $this->pages->redirect($request, '/admin/backup', 'error', 'backup.confirm_replace');
        }
        $file = $request->file('backup');
        if ($file === null || !$file->isUsable()) {
            return $this->pages->redirect($request, '/admin/backup', 'error', 'backup.not_a_backup');
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
        try {
            $result = $this->services->backup()->restoreFile($file->path);
        } catch (ActionRefused $refusal) {
            return $this->services->pages()->redirectWithMessage($request, '/admin/backup', 'error', $this->services->translator()->text($refusal->languageKey, $refusal->values));
        }
        $this->pages->audit($request, 'backup.restore', "{$result['tables']} tables, {$result['rows']} rows restored");

        return $this->services->pages()->redirectWithMessage(
            $request,
            '/admin/backup',
            'success',
            $this->services->translator()->text('backup.restored', ['tables' => $result['tables'], 'rows' => $result['rows']]),
        );
    }

    /********************************
     * BACKUP CONTROLLER: SELF TEST *
     ********************************/

    /** Answers POST /admin/backup/selftest. */
    public function selfTest(Request $request): Response
    {
        $problem = $this->services->backup()->selfTest($this->services->now);
        if ($problem === '') {
            return $this->pages->redirect($request, '/admin/backup', 'success', 'backup.selftest_passed');
        }

        return $this->services->pages()->redirectWithMessage(
            $request,
            '/admin/backup',
            'error',
            $this->services->translator()->text('backup.selftest_failed', ['problem' => $problem]),
        );
    }

    /******************************
     * BACKUP CONTROLLER: HELPERS *
     ******************************/

    /** The password asked again on the form; a refusal, or null when it is right. */
    private function checkPassword(Request $request): ?Response
    {
        $admin = $this->pages->admin();
        $allowed = $this->services->rateLimiter()->hit('admin-backup:user:' . $admin->id, 5, 900, $this->services->now);
        if (!$allowed) {
            return $this->pages->redirect($request, '/admin/backup', 'error', 'account.too_many_tries');
        }
        if (!$this->services->loginService()->isPasswordRight($admin->id, $request->formValue('password'))) {
            return $this->pages->redirect($request, '/admin/backup', 'error', 'admin.confirm.wrong');
        }

        return null;
    }
}
