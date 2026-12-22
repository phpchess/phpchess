<?php

/*******************************************************
 * RENDERS A PAGE OF THE SITE INSIDE THE SHARED LAYOUT *
 *******************************************************/

declare(strict_types=1);

namespace PhpChess\Http;

use PhpChess\Domain\Identity\Preferences;
use PhpChess\Domain\Identity\User;
use PhpChess\Domain\Language\Translator;
use PhpChess\Domain\Look\Skin;
use PhpChess\Domain\Review\Tutor;
use PhpChess\Kernel\Csrf;
use PhpChess\Kernel\Session;

/**
 * Renders a page of the site inside the shared layout.
 *
 * Every controller of the site uses this: it renders the page's own template,
 * then puts it in templates/layout.php with the header, the menu, the notices
 * ("flash messages") and the skin. Every template gets the same helpers:
 *
 *   $t          the Translator: e($t->text('login.title'))
 *   $basePath   the start of every link: <a href="<?= e($basePath) ?>/login">
 *   $csrfToken  for every form
 *   $user       the logged-in User, or null
 *   $template   to render a part: $template->render('partials/...', [...])
 *
 * Flash messages are short notices shown once on the next page, for example
 * "Your preferences are saved." after a redirect.
 *
 * Used by AccountController and Services.
 */
final class PageRenderer
{
    private const string FLASH_KEY = 'flash_messages';

    /** Set to true at the first login when the strength test should pop up. */
    public const string STRENGTH_TEST_POP_UP_KEY = 'strength_test.pop_up';

    /**
     * @param array{id: int, title: string, body: string}|null $serverMessage  the admin's server message (PHPStan strict code check)
     * @param array<string, bool>                              $menuSwitches   which switched features the menu shows (PHPStan strict code check)
     */
    public function __construct(
        private readonly Template $template, // renders the templates
        private readonly Translator $translator, // texts in the reader's language
        private readonly Session $session, // the visitor's session
        private readonly Csrf $csrf, // the hidden form token that proves a form came from this site
        private readonly Skin $skin,
        private readonly string $siteName,
        private readonly ?User $user,
        private readonly Preferences $preferences,
        private readonly int $myMoveCount = 0,
        private readonly int $unreadMessageCount = 0,
        private readonly ?array $serverMessage = null,
        private readonly array $menuSwitches = [],
        private readonly int $tutorNumber = Tutor::DEFAULT_TUTOR,
        private readonly string $moveList = 'auto',
        private readonly string $reviewTutorPlace = 'above',
        private readonly int $moveSpeedTenths = 10,
    ) {
    }

    /*************************
     * PAGE RENDERER: RENDER *
     *************************/

    /**
     * Renders one page.
     *
     * @param string               $templateName  for example "account/login"
     * The page's name is $title: the top bar shows it with an icon, the
     * icon of the menu section the page belongs to, or the page's own when it
     * passes "pageIcon" among its variables.
     *
     * @param string               $title         the page's name, already translated
     * @param array<string, mixed> $variables     the template's own variables (PHPStan strict code check)
     */
    public function render(Request $request, string $templateName, string $title, array $variables = [], int $status = 200): Response
    {
        $common = [
            't' => $this->translator,
            'basePath' => $request->basePath,
            'csrfToken' => $this->csrf->token(),
            'user' => $this->user,
            'title' => $title,
        ];
        $contentHtml = $this->template->render($templateName, $variables + $common);

        $layoutHtml = $this->template->render('layout', $common + [
            'contentHtml' => $contentHtml,
            'pageIcon' => is_string($variables['pageIcon'] ?? null) ? $variables['pageIcon'] : '',
            'siteName' => $this->siteName,
            'skin' => $this->skin,
            'colourScheme' => $this->preferences->colourScheme,
            'boardTheme' => $this->preferences->boardTheme,
            'language' => $this->translator->language,
            'flashMessages' => $this->takeFlashMessages(),
            'currentPath' => $request->path,
            'myMoveCount' => $this->myMoveCount,
            'unreadMessageCount' => $this->unreadMessageCount,
            'menuSwitches' => $this->menuSwitches,
            'serverMessage' => $this->serverMessage,
            'isWide' => ($variables['isWide'] ?? false) === true,
            'showStrengthTestPopUp' => $this->takeStrengthTestPopUp(),
            'endCardJson' => $this->endCardJson($request->basePath),
            'moveList' => $this->moveList,
            'reviewTutorPlace' => $this->reviewTutorPlace,
            'moveSpeedMilliseconds' => $this->moveSpeedTenths * 100,
        ]);

        return Response::html($layoutHtml, $status);
    }

    /** The texts that end every activity on a positive note. */
    private const array END_TEXT_KEYS = [
        'end.win', 'end.win_line', 'end.draw', 'end.draw_line', 'end.loss', 'end.loss_line',
        'end.rated_win', 'end.rated_draw', 'end.rated_loss', 'end.rated_line',
        'end.puzzle_solved', 'end.puzzle_solved_line', 'end.puzzle_shown', 'end.puzzle_shown_line',
        'end.trainer_done', 'end.trainer_done_line', 'end.review_done', 'end.review_done_line',
        'end.close', 'end.to_review', 'end.next_puzzle', 'end.again', 'end.play_more',
    ];

    /************************************
     * PAGE RENDERER: HELPERS OF RENDER *
     ************************************/

    /**
     * What the end card (end-card.js) needs on every page: the tutor's
     * faces and the texts, as JSON for the body's data-end-card.
     */
    private function endCardJson(string $basePath): string
    {
        $faces = [];
        foreach (array_keys(Tutor::FACES) as $mood) {
            $faces[$mood] = $basePath . Tutor::facePath($this->tutorNumber, $mood);
        }
        $texts = [];
        foreach (self::END_TEXT_KEYS as $key) {
            $texts[$key] = $this->translator->text($key);
        }

        return json_encode(['faces' => $faces, 'texts' => $texts], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /******************************
     * PAGE RENDERER: RENDER PART *
     ******************************/

    /**
     * Renders one part of a page, without the layout: for a script that
     * swaps a part of the open page (the Play page's boxes).
     *
     * @param array<string, mixed> $variables  the template's own variables (PHPStan strict code check)
     */
    public function renderPart(Request $request, string $templateName, array $variables = []): Response
    {
        $html = $this->template->render($templateName, $variables + [
            't' => $this->translator,
            'basePath' => $request->basePath,
            'csrfToken' => $this->csrf->token(),
            'user' => $this->user,
        ]);

        return Response::html($html)->withHeader('Cache-Control', 'no-store');
    }

    /****************************************
     * PAGE RENDERER: REDIRECT WITH MESSAGE *
     ****************************************/

    /** A redirect with a notice shown on the next page ("success" or "error"). */
    public function redirectWithMessage(Request $request, string $path, string $type, string $message): Response
    {
        $this->addFlashMessage($type, $message);

        return Response::redirect($request->basePath . $path);
    }

    /************************************
     * PAGE RENDERER: ADD FLASH MESSAGE *
     ************************************/

    /** Keeps a notice for the next page. */
    public function addFlashMessage(string $type, string $message): void
    {
        $messages = $this->session->get(self::FLASH_KEY);
        $messages = is_array($messages) ? $messages : [];
        $messages[] = ['type' => $type === 'error' ? 'error' : 'success', 'text' => $message];
        $this->session->set(self::FLASH_KEY, $messages);
    }

    /***********************************************
     * PAGE RENDERER: HELPERS OF ADD FLASH MESSAGE *
     ***********************************************/

    /**
     * True once, on the first page after the first login, when the strength
     * test should pop up (set by AccountController::logIn()).
     */
    private function takeStrengthTestPopUp(): bool
    {
        $show = $this->session->get(self::STRENGTH_TEST_POP_UP_KEY) === true;
        $this->session->remove(self::STRENGTH_TEST_POP_UP_KEY);

        return $show;
    }

    /**
     * @return list<array{type: string, text: string}> (PHPStan strict code check)
     */
    private function takeFlashMessages(): array
    {
        $stored = $this->session->get(self::FLASH_KEY);
        $this->session->remove(self::FLASH_KEY);
        if (!is_array($stored)) {
            return [];
        }

        $messages = [];
        foreach ($stored as $message) {
            if (is_array($message) && is_string($message['type'] ?? null) && is_string($message['text'] ?? null)) {
                $messages[] = ['type' => $message['type'], 'text' => $message['text']];
            }
        }

        return $messages;
    }
}
