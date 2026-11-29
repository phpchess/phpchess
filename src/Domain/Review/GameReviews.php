<?php

declare(strict_types=1);

namespace PhpChess\Domain\Review;

use PhpChess\Domain\ActionRefused;
use PhpChess\Domain\Play\Game;
use PhpChess\Infra\System\SettingsRepository;

/**
 * The rules of game analysis and review (Tutor-3, A126, A137, A142).
 *
 *   - Only a player of the game may ask, and only after the game finished
 *     (nothing comments during play, A126). Each player gets their own.
 *   - Each is made once: asking again opens the stored board (A137).
 *   - An admin setting limits new analyses per member per day (A142);
 *     opening a stored one never counts.
 */
final class GameReviews
{
    public const string MODE_ANALYSIS = 'analysis';
    public const string MODE_REVIEW = 'review';
    public const array MODES = [self::MODE_ANALYSIS, self::MODE_REVIEW];

    /** The admin setting: new analyses per member per day, 0 = no limit (A142). */
    public const string DAILY_LIMIT_SETTING = 'review.daily_limit';
    public const int DAILY_LIMIT = 10;

    /** Plies sent in one batch by the browser (A141: the first ~10 moves first). */
    public const int BATCH_PLIES = 20;

    /** The search depth of the analysis: fixed, so every device gives the same result (A141). */
    public const int DEPTH = 3;

    public static function dailyLimitIn(SettingsRepository $settings): int
    {
        return max(0, $settings->getInt(self::DAILY_LIMIT_SETTING, self::DAILY_LIMIT));
    }

    /** @throws ActionRefused when this member may not analyse this game */
    public static function checkMayAnalyse(?Game $game, int $userId): void
    {
        if ($game === null || !$game->isPlayer($userId)) {
            throw new ActionRefused('review.not_allowed');
        }
        if ($game->state !== Game::STATE_FINISHED) {
            throw new ActionRefused('review.not_finished');
        }
    }

    /** @throws ActionRefused when the daily limit is reached */
    public static function checkDailyLimit(int $startedToday, int $limit): void
    {
        if ($limit > 0 && $startedToday >= $limit) {
            throw new ActionRefused('review.daily_limit', ['max' => $limit]);
        }
    }
}
