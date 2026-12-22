<?php

/*********************
 * RATINGS PER SPEED *
 *********************/

declare(strict_types=1);

namespace PhpChess\Domain\Rating;

use PhpChess\Domain\Play\Game;
use PhpChess\Domain\Play\TimeControl;
use PhpChess\Infra\Rating\RatingRepository;
use PhpChess\Infra\System\SettingsRepository;

/**
 * Ratings per speed.
 *
 * Called by GameEndings::finishLocked() inside its transaction, after the result is
 * written. A rating is applied once per game and player: the history row is
 * written first, and when it already exists (rating_history is unique per
 * game and user) nothing changes. Unrated games and aborted games
 * never change a rating, whichever way they end.
 *
 * Start value: the admin setting rating.start_value (default 600), or
 * the strength band the player chose at registration.
 */
final class Ratings
{
    public const int DEFAULT_START_VALUE = 600;

    /** The self-rating bands offered at registration, with their start ratings. "unknown" and "newbie" use the admin's start value. */
    public const array STRENGTH_BANDS = [
        'unknown' => 0,
        'newbie' => 0,
        'casual' => 900,
        'club' => 1300,
        'strong_club' => 1700,
        'expert' => 2000,
    ];

    public function __construct(
        private readonly RatingRepository $ratings, // ratings and their history (ratings and rating_history tables)
        private readonly SettingsRepository $settings, // reads and writes the site settings (settings table)
    ) {
    }

    /******************************
     * RATINGS: APPLY GAME RESULT *
     ******************************/

    /** Applies the result of a finished game to both players' ratings, once. */
    public function applyGameResult(Game $game, string $result, int $now): void
    {
        if (!$game->isRated || $result === Game::RESULT_ABORTED) {
            return;
        }
        $whiteScore = match ($result) {
            Game::RESULT_WHITE_WON => 1.0,
            Game::RESULT_BLACK_WON => 0.0,
            default => 0.5,
        };

        // Both rows locked in a fixed order (lower id first), so two games
        // ending at once can't wait on each other.
        $playerIds = [$game->whiteId, $game->blackId];
        sort($playerIds);
        $before = [];
        foreach ($playerIds as $playerId) {
            $this->ratings->createIfMissing($playerId, $game->speed, $this->startValue());
            $before[$playerId] = $this->ratings->find($playerId, $game->speed, true) ?? ['rating' => $this->startValue(), 'games_played' => 0];
        }

        $scores = [$game->whiteId => $whiteScore, $game->blackId => 1 - $whiteScore];
        foreach ($scores as $playerId => $score) {
            $opponentId = $game->opponentOf($playerId);
            $newRating = EloCalculator::newRating(
                $before[$playerId]['rating'],
                $before[$opponentId]['rating'],
                $score,
                $before[$playerId]['games_played'],
            );
            $isFirstTime = $this->ratings->addHistory($game->id, $playerId, $game->speed, $before[$playerId]['rating'], $newRating, $now);
            if ($isFirstTime) {
                $this->ratings->saveAfterGame($playerId, $game->speed, $newRating, $score);
            }
        }
    }

    /************************
     * RATINGS: START VALUE *
     ************************/

    /** The admin's start value for new players. */
    public function startValue(): int
    {
        return $this->settings->getInt('rating.start_value', self::DEFAULT_START_VALUE);
    }

    /********************************
     * RATINGS: SET START FROM BAND *
     ********************************/

    /**
     * Sets a new player's start rating at every speed from the band chosen at registration.
     *
     * @param list<string> $speeds (PHPStan strict code check)
     */
    public function setStartFromBand(int $userId, string $band, array $speeds = [Game::SPEED_CORRESPONDENCE]): void
    {
        $bandValue = self::STRENGTH_BANDS[$band] ?? 0;
        $startRating = $bandValue > 0 ? $bandValue : $this->startValue();
        foreach ($speeds as $speed) {
            $this->ratings->createIfMissing($userId, $speed, $startRating);
        }
    }

    /********************************
     * RATINGS: SET START FROM TEST *
     ********************************/

    /**
     * Uses the strength test's band as the start rating at every speed
     * where the player has not played yet; played speeds keep their rating.
     */
    public function setStartFromTest(int $userId, string $band): void
    {
        $bandValue = self::STRENGTH_BANDS[$band] ?? 0;
        $startRating = $bandValue > 0 ? $bandValue : $this->startValue();
        foreach ([Game::SPEED_CORRESPONDENCE, TimeControl::SPEED_RAPID, TimeControl::SPEED_BLITZ] as $speed) {
            $this->ratings->replaceStartRating($userId, $speed, $startRating);
        }
    }

    /*************************
     * RATINGS: SHOWN RATING *
     *************************/

    /**
     * What to show for a player's rating at a speed: the number, "provisional"
     * (shown with a "?"), or nothing for a newbie (fewer than 3 games).
     *
     * @return array{rating: int, games_played: int, is_newbie: bool, is_provisional: bool} (PHPStan strict code check)
     */
    public function shownRating(int $userId, string $speed): array
    {
        $row = $this->ratings->find($userId, $speed);
        $rating = $row['rating'] ?? $this->startValue();
        $gamesPlayed = $row['games_played'] ?? 0;

        return [
            'rating' => $rating,
            'games_played' => $gamesPlayed,
            'is_newbie' => $gamesPlayed < EloCalculator::NEWBIE_GAMES,
            'is_provisional' => $gamesPlayed < EloCalculator::PROVISIONAL_GAMES,
        ];
    }
}
