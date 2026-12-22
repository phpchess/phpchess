<?php

/************************************
 * HELPERS FOR THE TOURNAMENT PAGES *
 ************************************/

declare(strict_types=1);

namespace PhpChess\Http\Web\Tournament;

use PhpChess\Domain\ActionRefused;
use PhpChess\Domain\Identity\User;
use PhpChess\Domain\Tournament\Tournament;
use PhpChess\Http\Request;
use PhpChess\Http\Response;
use PhpChess\Http\Web\MemberPages;
use PhpChess\Http\Web\Play\PlayPages;
use PhpChess\Kernel\Services;

/**
 * Used by TournamentsController (players) and TournamentManageController
 * (organisers). Finds the tournament of an address with the access check, and
 * answers after a button (back to the page with a notice). A tournament the
 * member may not see answers 404, so a hidden tournament is not revealed.
 */
final class TournamentPages
{
    public function __construct(
        private readonly Services $services,       // every service of the site, built on first use
        private readonly MemberPages $memberPages, // the logged-in member, texts, notices and the error pages
    ) {
    }

    /*************************************************
     * TOURNAMENT PAGE HELPERS: THE LOGGED-IN MEMBER *
     *************************************************/

    /**
     * The member looking at the page.
     */
    public function user(): User
    {
        return $this->memberPages->user();
    }

    /************************************************************
     * TOURNAMENT PAGE HELPERS: A TOURNAMENT THE MEMBER MAY SEE *
     ************************************************************/

    /**
     * The tournament of /tournaments/{id}, or null when it does not exist or
     * the member may not see it (a closed tournament): both answer
     * 404, so a hidden tournament is not revealed.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function visibleTournament(array $parts): ?Tournament
    {
        $tournament = $this->services->tournaments()->repository()->find(PlayPages::idFrom($parts));
        if ($tournament === null || !$this->services->tournaments()->access()->maySee($tournament, $this->user())) {
            return null;
        }

        return $tournament;
    }

    /************************************************************
     * TOURNAMENT PAGE HELPERS: A TOURNAMENT THE MEMBER MANAGES *
     ************************************************************/

    /**
     * The tournament for a manage page: only for its organisers and admins.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function managedTournament(array $parts): ?Tournament
    {
        $tournament = $this->visibleTournament($parts);
        if ($tournament === null || !$this->services->tournaments()->access()->mayManage($tournament, $this->user())) {
            return null;
        }

        return $tournament;
    }

    /*****************************************
     * TOURNAMENT PAGE HELPERS: RUN A BUTTON *
     *****************************************/

    /**
     * Runs one button and goes back to $path with "done" or the refusal.
     *
     * @param callable(): void $action (PHPStan strict code check)
     */
    public function run(Request $request, string $path, string $doneKey, callable $action): Response
    {
        try {
            $action();
        } catch (ActionRefused $refusal) {
            return $this->memberPages->refused($request, $path, $refusal);
        }

        return $this->memberPages->done($request, $path, $doneKey);
    }

    /****************************************
     * TOURNAMENT PAGE HELPERS: SHOW A PAGE *
     ****************************************/

    /**
     * Shows a template inside the site layout with the given title and
     * variables.
     *
     * @param array<string, mixed> $variables (PHPStan strict code check)
     */
    public function render(Request $request, string $template, string $title, array $variables = []): Response
    {
        return $this->services->pages()->render($request, $template, $title, $variables);
    }

    /**************************************
     * TOURNAMENT PAGE HELPERS: NOT FOUND *
     **************************************/

    /**
     * The 404 page.
     */
    public function notFound(Request $request): Response
    {
        return $this->memberPages->notFound($request);
    }

    /************************************************************
     * TOURNAMENT PAGE HELPERS: A TEXT IN THE MEMBER'S LANGUAGE *
     ************************************************************/

    /**
     * The text of a language key, with its {placeholders} filled in.
     *
     * @param array<string, string|int> $values (PHPStan strict code check)
     */
    public function text(string $key, array $values = []): string
    {
        return $this->memberPages->text($key, $values);
    }
}
