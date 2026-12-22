<?php

/********************************
 * WHAT EVERY ADMIN PAGE SHARES *
 ********************************/

declare(strict_types=1);

namespace PhpChess\Http\Web\Admin;

use PhpChess\Domain\Identity\User;
use PhpChess\Http\Request;
use PhpChess\Http\Response;
use PhpChess\Kernel\Services;
use LogicException;

/**
 * What every admin page shares: the warning banner, the admin menu, the
 * logged-in admin and the audit log.
 *
 * Used by every controller in Http/Web/Admin. render() adds the banner's
 * warnings (UnsafeStateCheck) to every admin page; audit() records an admin
 * action with who did it and from where.
 */
final class AdminPages
{
    public function __construct(
        private readonly Services $services // every service of the site, built on first use
    ) {
    }

    /***********************
     * ADMIN PAGES: RENDER *
     ***********************/

    /**
     * Renders an admin page with the warning banner and the admin menu.
     *
     * @param array<string, mixed> $variables (PHPStan strict code check)
     */
    public function render(Request $request, string $templateName, string $titleKey, array $variables = [], int $status = 200): Response
    {
        $warnings = $this->services->unsafeStateCheck()->warnings($request->isHttps, $this->services->now);

        return $this->services->pages()->render($request, $templateName, $this->text($titleKey), $variables + [
            'warnings' => $warnings,
            'currentAdminPath' => $request->path,
        ], $status);
    }

    /*************************
     * ADMIN PAGES: REDIRECT *
     *************************/

    /** Back to an admin page with a notice. */
    public function redirect(Request $request, string $path, string $type, string $messageKey): Response
    {
        return $this->services->pages()->redirectWithMessage($request, $path, $type, $this->text($messageKey));
    }

    /**********************
     * ADMIN PAGES: AUDIT *
     **********************/

    /** Records one admin action in the audit log. */
    public function audit(Request $request, string $action, string $details): void
    {
        $this->services->auditLog()->record($this->admin()->id, $action, $details, $request->clientIp);
    }

    /**********************
     * ADMIN PAGES: ADMIN *
     **********************/

    /** The logged-in admin; admin routes always have one. */
    public function admin(): User
    {
        $user = $this->services->authentication()->currentUser();
        if ($user === null || !$user->isAdmin()) {
            throw new LogicException('An admin route ran without a logged-in admin.');
        }

        return $user;
    }

    /*********************
     * ADMIN PAGES: TEXT *
     *********************/

    /** A text in the admin's language. */
    public function text(string $key): string
    {
        return $this->services->translator()->text($key);
    }
}
