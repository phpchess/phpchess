<?php

/*************************************
 * THE ADMIN'S CONTENT, FOR EVERYONE *
 *************************************/

declare(strict_types=1);

namespace PhpChess\Http\Web;

use PhpChess\Domain\Language\Translator;
use PhpChess\Version;
use PhpChess\Http\Request;
use PhpChess\Http\Response;
use PhpChess\Infra\Content\ContentRepository;
use PhpChess\Kernel\Services;

/**
 * The admin's content, for everyone. Server messages are shown on every page by the layout; news and the tip of the
 * day on the start page (HomeController).
 *
 * Addresses (Routes.php):
 *   GET /faq            the FAQ
 *   GET /news           all news, newest first
 *   GET /pages/{slug}   a static page, such as /pages/rules
 *
 * Called by the router.
 */
final class ContentController
{
    public function __construct(
        private readonly Services $services // every service of the site, built on first use
    ) {
    }

    /***************************
     * CONTENT CONTROLLER: FAQ *
     ***************************/

    /** Answers GET /faq. */
    public function faq(Request $request): Response
    {
        return $this->services->pages()->render($request, 'content/faq', $this->services->translator()->text('content.faq'), [
            'entries' => $this->services->content()->listKind(ContentRepository::FAQ, true),
        ]);
    }

    /*****************************
     * CONTENT CONTROLLER: ABOUT *
     *****************************/

    /** GET /about: the version, the licence and who wrote each language. */
    public function about(Request $request): Response
    {
        // Each language file names its own translators under "language.credits".
        $languages = [];
        foreach ($this->services->translator()->availableLanguages() as $code) {
            $texts = new Translator($this->services->appRoot . '/lang', $code);
            $languages[] = ['name' => $texts->text('language.' . $code), 'credits' => $texts->text('language.credits')];
        }

        return $this->services->pages()->render($request, 'content/about', $this->services->translator()->text('about.title'), [
            'languages' => $languages,
            'version' => Version::CURRENT,
        ]);
    }

    /****************************
     * CONTENT CONTROLLER: NEWS *
     ****************************/

    /** Answers GET /news. */
    public function news(Request $request): Response
    {
        return $this->services->pages()->render($request, 'content/news', $this->services->translator()->text('content.news'), [
            'news' => $this->services->content()->listKind(ContentRepository::NEWS, true, 50),
        ]);
    }

    /****************************
     * CONTENT CONTROLLER: PAGE *
     ****************************/

    /**
     * Answers GET /pages/{slug}.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function page(Request $request, array $parts): Response
    {
        $page = $this->services->content()->findPage($parts['slug'] ?? '');
        if ($page === null) {
            $text = $this->services->translator()->text('page.not_found');

            return $this->services->pages()->render($request, 'play/message', $text, ['message' => $text], 404);
        }

        return $this->services->pages()->render($request, 'content/page', $page['title'], ['page' => $page]);
    }

    /**************************************
     * CONTENT CONTROLLER: TIP OF THE DAY *
     **************************************/

    /**
     * The tip of the day: the same tip all day, the next one tomorrow.
     *
     * @return array{id: int, kind: string, slug: string, title: string, body: string, is_published: bool, sort_order: int, created_at: string}|null (PHPStan strict code check)
     */
    public static function tipOfTheDay(ContentRepository $content, int $now): ?array
    {
        $tips = $content->listKind(ContentRepository::TIP, true);
        if ($tips === []) {
            return null;
        }

        return $tips[intdiv($now, 86400) % count($tips)];
    }
}
