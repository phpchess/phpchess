<?php

declare(strict_types=1);

namespace PhpChess\Http\Web\Admin;

use PhpChess\Http\Request;
use PhpChess\Http\Response;

/**
 * The admin's FAQ, good-practice guide and manual (A173): plain pages,
 * written in templates/admin/guide/.
 *
 *   GET /admin/guide/faq            questions admins ask
 *   GET /admin/guide/good-practice  habits that keep a site healthy
 *   GET /admin/guide/manual         how to run phpChess
 */
final class GuideController
{
    /** Address part => [template, title key]. */
    private const array PAGES = [
        'faq' => ['admin/guide/faq', 'admin.guide.faq'],
        'good-practice' => ['admin/guide/good_practice', 'admin.guide.good_practice'],
        'manual' => ['admin/guide/manual', 'admin.guide.manual'],
    ];

    public function __construct(private readonly AdminPages $pages)
    {
    }

    /** @param array<string, string> $parts */
    public function show(Request $request, array $parts): Response
    {
        $page = self::PAGES[$parts['page']] ?? null;
        if ($page === null) {
            return Response::redirect($request->basePath . '/admin/guide/manual');
        }

        return $this->pages->render($request, $page[0], $page[1]);
    }
}
