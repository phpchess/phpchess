<?php

/**********************
 * THE PUZZLE TRAINER *
 **********************/

declare(strict_types=1);

namespace PhpChess\Http\Web;

use PhpChess\Domain\Puzzles\PuzzleSet;
use PhpChess\Http\Request;
use PhpChess\Http\Response;
use PhpChess\Kernel\Services;

/**
 * The puzzle trainer: the bundled Lichess puzzles on our
 * own board. No outside request: the puzzles ship with phpChess.
 *
 * Addresses (Routes.php), members only:
 *   GET  /learn/puzzles        the page: choose a motif and a level, then solve
 *   POST /learn/puzzles/next   motif, level; answers {puzzle} or {error}
 *
 * The browser checks the moves itself (puzzles.js): a puzzle is practice,
 * so there is nothing to win by cheating. The last puzzles shown are kept
 * in the session so the same one doesn't come back at once.
 *
 * Called by the router.
 */
final class PuzzlesController
{
    private const string RECENT_KEY = 'puzzles.recent';

    private const int RECENT_TO_REMEMBER = 50;

    public function __construct(
        private readonly Services $services, // every service of the site, built on first use
        private readonly MemberPages $pages // the logged-in member, texts, notices and the error pages
    ) {
    }

    /****************************
     * PUZZLES CONTROLLER: SHOW *
     ****************************/

    /** Answers GET /learn/puzzles. */
    public function show(Request $request): Response
    {
        $user = $this->pages->user();

        return $this->services->pages()->render($request, 'puzzles/trainer', $this->pages->text('puzzles.title'), [
            'motifs' => PuzzleSet::MOTIFS,
            'levels' => array_keys(PuzzleSet::LEVELS),
            'boardTheme' => $this->services->preferenceRepository()->findForUser($user->id)->boardTheme,
            'puzzleCount' => $this->services->puzzleSet()->count(),
            // A plain link, not a request: it works with the switch off too.
            'lichessTrainingLink' => 'https://lichess.org/training/',
        ]);
    }

    /****************************
     * PUZZLES CONTROLLER: NEXT *
     ****************************/

    /** Answers POST /learn/puzzles/next. */
    public function next(Request $request): Response
    {
        $this->pages->user();
        $motif = $request->formValue('motif', 'any');
        $level = $request->formValue('level', 'improving');
        if (!in_array($motif, PuzzleSet::MOTIFS, true) || !isset(PuzzleSet::LEVELS[$level])) {
            return Response::json(['error' => $this->pages->text('puzzles.none')], 400);
        }

        $recent = $this->services->session->get(self::RECENT_KEY);
        $recentIds = is_array($recent) ? array_values(array_filter($recent, 'is_string')) : [];

        $puzzle = $this->services->puzzleSet()->next($motif, $level, $recentIds);
        if ($puzzle === null) {
            return Response::json(['error' => $this->pages->text('puzzles.none')], 404);
        }

        $recentIds[] = $puzzle['id'];
        $this->services->session->set(self::RECENT_KEY, array_slice($recentIds, -self::RECENT_TO_REMEMBER));

        return Response::json(['puzzle' => [
            'id' => $puzzle['id'],
            'fen' => $puzzle['fen'],
            'moves' => $puzzle['moves'],
            'rating' => $puzzle['rating'],
        ]]);
    }
}
