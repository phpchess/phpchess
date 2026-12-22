<?php

/********************************************************************
 * THE ADMIN START PAGE, PASSWORD CONFIRMATION AND DATABASE UPDATES *
 ********************************************************************/

declare(strict_types=1);

namespace PhpChess\Http\Web\Admin;

use PDOException;
use PhpChess\Domain\Admin\WorkList;
use PhpChess\Domain\Identity\User;
use PhpChess\Domain\System\UnsafeStateCheck;
use PhpChess\Http\Request;
use PhpChess\Http\Response;
use PhpChess\Kernel\Services;
use Throwable;

/**
 * The admin start page, password confirmation and database updates.
 *
 *   GET      /admin                the work list, the warnings and the admin menu
 *   POST     /admin/playing        whether the technical admin may play
 *   GET/POST /admin/confirm        confirm the password before admin work
 *   POST     /admin/updates        runs the database updates of a new version
 *
 * Called by the router.
 */
final class DashboardController
{
    public function __construct(
        private readonly Services $services, // every service of the site, built on first use
        private readonly AdminPages $adminPages, // the logged-in admin, texts and the frame of admin pages
    ) {
    }

    /***********************************
     * DASHBOARD CONTROLLER: DASHBOARD *
     ***********************************/

    /**
     * The admin start page: the work list. While database
     * updates wait, the work list's tables may not exist yet: the page then
     * shows only the banner with "Run updates now".
     */
    public function dashboard(Request $request): Response
    {
        $warnings = $this->services->unsafeStateCheck()->warnings($request->isHttps, $this->services->now);
        $workList = null;
        if (!in_array(UnsafeStateCheck::UPDATES_WAITING, $warnings, true)) {
            try {
                $workList = $this->services->workList()->build($this->adminPages->admin(), $this->services->now, $warnings);
            } catch (PDOException) {
                // A table is missing or the database stumbled: show the page without the list.
                $workList = null;
            }
        }

        return $this->adminPages->render($request, 'admin/dashboard', 'admin.dashboard.title', [
            'pendingCount' => count($this->services->users()->listForAdmin('', User::STATE_PENDING, 500)),
            'workList' => $workList,
            'mayPlay' => WorkList::mayPlay($this->services->settings()),
        ]);
    }

    /**************************************
     * DASHBOARD CONTROLLER: SAVE PLAYING *
     **************************************/

    /** POST /admin/playing: whether the technical admin may play. */
    public function savePlaying(Request $request): Response
    {
        $mayPlay = $request->formValue('may_play') === '1';
        $this->services->settings()->set('admin.may_play', $mayPlay);
        $this->adminPages->audit($request, 'admin.may_play', $mayPlay ? 'on' : 'off');

        return $this->adminPages->redirect($request, '/admin', 'success', 'worklist.playing.saved');
    }

    /**************************************
     * DASHBOARD CONTROLLER: SHOW CONFIRM *
     **************************************/

    /** Answers GET /admin/confirm. */
    public function showConfirm(Request $request): Response
    {
        return $this->services->pages()->render($request, 'admin/confirm', $this->adminPages->text('admin.confirm.title'), [
            'error' => '',
            'next' => self::adminPath($request->queryValue('next')),
        ]);
    }

    /*********************************
     * DASHBOARD CONTROLLER: CONFIRM *
     *********************************/

    /** Answers POST /admin/confirm. */
    public function confirm(Request $request): Response
    {
        $admin = $this->adminPages->admin();
        $next = self::adminPath($request->formValue('next'));

        $allowed = $this->services->rateLimiter()->hit('admin-confirm:user:' . $admin->id, 5, 900, $this->services->now);
        if (!$allowed || !$this->services->loginService()->isPasswordRight($admin->id, $request->formValue('password'))) {
            return $this->services->pages()->render($request, 'admin/confirm', $this->adminPages->text('admin.confirm.title'), [
                'error' => $this->adminPages->text($allowed ? 'admin.confirm.wrong' : 'account.too_many_tries'),
                'next' => $next,
            ], 422);
        }

        $this->services->authentication()->confirmAdmin($this->services->now);

        return Response::redirect($request->basePath . $next);
    }

    /********************************************
     * DASHBOARD CONTROLLER: HELPERS OF CONFIRM *
     ********************************************/

    /** Only an admin address may be the target after confirming. */
    private static function adminPath(string $path): string
    {
        return preg_match('#^/admin(/[A-Za-z0-9/_-]*)?$#', $path) === 1 ? $path : '/admin';
    }

    /*************************************
     * DASHBOARD CONTROLLER: RUN UPDATES *
     *************************************/

    /**
     * Runs the database updates of a new version: the admin presses "Run
     * updates now" in the banner. The installer is never reopened for this.
     */
    public function runUpdates(Request $request): Response
    {
        try {
            $stepsRun = $this->services->migrationRunner()->runPending();
        } catch (Throwable $problem) {
            $this->adminPages->audit($request, 'install.updates_failed', 'Database update failed: ' . $problem->getMessage());

            return $this->adminPages->redirect($request, '/admin', 'error', 'admin.updates.failed');
        }
        $this->adminPages->audit($request, 'install.updates', count($stepsRun) . ' database update steps run.');

        return $this->adminPages->redirect($request, '/admin', 'success', 'admin.updates.done');
    }
}
