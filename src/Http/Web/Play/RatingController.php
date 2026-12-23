<?php

/********************************************
 * THE RATING LIST AND RATING HISTORY PAGES *
 ********************************************/

declare(strict_types=1);

namespace PhpChess\Http\Web\Play;

use PhpChess\Domain\Play\Game;
use PhpChess\Domain\Rating\EloCalculator;
use PhpChess\Http\Request;
use PhpChess\Http\Response;
use PhpChess\Http\Web\MemberPages;
use PhpChess\Http\Web\StrengthTestController;
use PhpChess\Kernel\Services;

/**
 * Called by the router for members, while the "player list visibility"
 * switch is on. Shows correspondence ratings; reads only.
 *   GET /ratings              the rating list of the players with enough games
 *   GET /players/{id}/ratings one player's rating, statistics and history chart
 */
final class RatingController
{
    public function __construct(
        private readonly Services $services, // every service of the site, built on first use
        private readonly PlayPages $pages,   // the logged-in player, texts and notices for play pages
    ) {
    }

    /*********************************
     * RATING PAGES: THE RATING LIST *
     *********************************/

    /** GET /ratings: the correspondence ratings of the players with enough games to be shown. */
    public function list(Request $request): Response
    {
        $speed = Game::SPEED_CORRESPONDENCE;

        return $this->services->pages()->render($request, 'play/ratings', $this->pages->text('ratings.title'), [
            'speed' => $speed,
            'players' => $this->services->play()->ratingRepository()->ratingList($speed, EloCalculator::NEWBIE_GAMES),
        ]);
    }

    /**************************************
     * RATING PAGES: ONE PLAYER'S HISTORY *
     **************************************/

    /**
     * GET /players/{id}/ratings: one player's rating, statistics and history
     * chart, with the strength test offered on their own page. A missing or
     * inactive player gets the not-found page.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function history(Request $request, array $parts): Response
    {
        $player = $this->services->users()->findById(MemberPages::idFrom($parts));
        if ($player === null || !$player->isActive()) {
            return $this->pages->notFound($request);
        }
        $speed = Game::SPEED_CORRESPONDENCE;
        $repository = $this->services->play()->ratingRepository();

        return $this->services->pages()->render($request, 'play/rating_history', $this->pages->text('ratings.history_title', ['name' => $player->username]), [
            'player' => $player,
            'speed' => $speed,
            'shown' => $this->services->play()->ratings()->shownRating($player->id, $speed),
            'statistics' => $repository->find($player->id, $speed),
            'history' => $repository->history($player->id, $speed),
            'offerStrengthTest' => $this->services->authentication()->currentUser()?->id === $player->id
                && StrengthTestController::shouldOffer($this->services, $player->id),
        ]);
    }
}
