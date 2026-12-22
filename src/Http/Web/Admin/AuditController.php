<?php

/********************
 * GET /ADMIN/AUDIT *
 ********************/

declare(strict_types=1);

namespace PhpChess\Http\Web\Admin;

use PhpChess\Http\Request;
use PhpChess\Http\Response;
use PhpChess\Kernel\Services;

/**
 * GET /admin/audit: the newest admin actions, who did them and from where.
 *
 * Called by the router.
 */
final class AuditController
{
    public function __construct(
        private readonly Services $services, // every service of the site, built on first use
        private readonly AdminPages $adminPages, // the logged-in admin, texts and the frame of admin pages
    ) {
    }

    /**************************
     * AUDIT CONTROLLER: LIST *
     **************************/

    /** Answers GET /admin/audit. */
    public function list(Request $request): Response
    {
        return $this->adminPages->render($request, 'admin/audit', 'admin.audit.title', [
            'entries' => $this->services->auditLog()->newest(),
        ]);
    }
}
