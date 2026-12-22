<?php

/***************************************************
 * THE ADMIN'S FAQ, GOOD-PRACTICE GUIDE AND MANUAL *
 ***************************************************/

declare(strict_types=1);

namespace PhpChess\Http\Web\Admin;

use PhpChess\Http\Request;
use PhpChess\Http\Response;

/**
 * The admin's FAQ, good-practice guide and manual: plain pages,
 * written in templates/admin/guide/.
 *
 *   GET /admin/guide/faq            questions admins ask
 *   GET /admin/guide/good-practice  habits that keep a site healthy
 *   GET /admin/guide/manual         how to run phpChess
 *
 * Called by the router.
 */
final class GuideController
{
    /** Address part => [template, title key]. */
    private const array PAGES = [
        'faq' => ['admin/guide/faq', 'admin.guide.faq'],
        'good-practice' => ['admin/guide/good_practice', 'admin.guide.good_practice'],
        'manual' => ['admin/guide/manual', 'admin.guide.manual'],
    ];

    public function __construct(
        private readonly AdminPages $pages // the logged-in admin, texts and the frame of admin pages
    ) {
    }

    /**************************
     * GUIDE CONTROLLER: SHOW *
     **************************/

    /**
     * Answers GET /admin/guide/{page}.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function show(Request $request, array $parts): Response
    {
        $page = self::PAGES[$parts['page']] ?? null;
        if ($page === null) {
            return Response::redirect($request->basePath . '/admin/guide/manual');
        }

        return $this->pages->render($request, $page[0], $page[1]);
    }
}
