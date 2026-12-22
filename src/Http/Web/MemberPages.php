<?php

/*******************************
 * HELPERS SHARED BY THE PAGES *
 *******************************/

declare(strict_types=1);

namespace PhpChess\Http\Web;

use LogicException;
use PhpChess\Domain\ActionRefused;
use PhpChess\Domain\Identity\User;
use PhpChess\Http\Request;
use PhpChess\Http\Response;
use PhpChess\Kernel\Services;

/**
 * Helpers shared by the pages (community, school, own data, devices):
 * the logged-in member, texts, redirects with a notice, and reading ids
 * and names from the address. PlayPages does the same for the play pages.
 *
 * Used in many places, among them MembersController, DevicesController and
 * NotificationsController.
 */
final class MemberPages
{
    public function __construct(
        private readonly Services $services // every service of the site, built on first use
    ) {
    }

    /**********************
     * MEMBER PAGES: USER *
     **********************/

    /** The logged-in user; these routes are for members only, so there always is one. */
    public function user(): User
    {
        $user = $this->services->authentication()->currentUser();
        if ($user === null) {
            throw new LogicException('A members-only route ran without a logged-in user.');
        }

        return $user;
    }

    /**********************
     * MEMBER PAGES: TEXT *
     **********************/

    /**
     * A text in the member's language.
     *
     * @param array<string, string|int> $values (PHPStan strict code check)
     */
    public function text(string $key, array $values = []): string
    {
        return $this->services->translator()->text($key, $values);
    }

    /************************
     * MEMBER PAGES: RENDER *
     ************************/

    /**
     * Shows a page. Its name (the browser tab and the top bar) is the
     * text of $titleKey, filled in with $titleValues.
     *
     * @param array<string, mixed>      $variables (PHPStan strict code check)
     * @param array<string, string|int> $titleValues (PHPStan strict code check)
     */
    public function render(Request $request, string $template, string $titleKey, array $variables = [], int $status = 200, array $titleValues = []): Response
    {
        return $this->services->pages()->render($request, $template, $this->text($titleKey, $titleValues), $variables, $status);
    }

    /**********************
     * MEMBER PAGES: DONE *
     **********************/

    /**
     * Back to a page with a success notice.
     *
     * @param array<string, string|int> $values (PHPStan strict code check)
     */
    public function done(Request $request, string $path, string $messageKey, array $values = []): Response
    {
        return $this->services->pages()->redirectWithMessage($request, $path, 'success', $this->text($messageKey, $values));
    }

    /*************************
     * MEMBER PAGES: REFUSED *
     *************************/

    /** Back to a page with the refusal's text as an error notice. */
    public function refused(Request $request, string $path, ActionRefused $refusal): Response
    {
        return $this->services->pages()->redirectWithMessage($request, $path, 'error', $this->text($refusal->languageKey, $refusal->values));
    }

    /***************************
     * MEMBER PAGES: NOT FOUND *
     ***************************/

    /** The plain "not found" page, used for anything missing or hidden alike. */
    public function notFound(Request $request): Response
    {
        return $this->render($request, 'play/message', 'page.not_found', ['message' => $this->text('page.not_found')], 404);
    }

    /*************************
     * MEMBER PAGES: ID FROM *
     *************************/

    /**
     * A number from the address, such as the 12 of /school/classes/12; 0 when it isn't one.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public static function idFrom(array $parts, string $name = 'id'): int
    {
        $value = $parts[$name] ?? '';

        return preg_match('/^[1-9][0-9]{0,9}$/', $value) === 1 ? (int) $value : 0;
    }

    /***************************
     * MEMBER PAGES: NAME FROM *
     ***************************/

    /**
     * A user name from the address (already URL-decoded by the router), or '' when it can't be one.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public static function nameFrom(array $parts, string $name = 'name'): string
    {
        $value = rawurldecode($parts[$name] ?? '');

        return preg_match('/^[A-Za-z0-9_.-]{1,40}$/', $value) === 1 ? $value : '';
    }
}
