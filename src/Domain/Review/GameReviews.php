<?php

/************************************
 * THE RULES OF ANALYSIS AND REVIEW *
 ************************************/

declare(strict_types=1);

namespace PhpChess\Domain\Review;

use PhpChess\Domain\ActionRefused;
use PhpChess\Domain\Play\Game;
use PhpChess\Infra\System\SettingsRepository;

/**
 * Asked by ReviewController and the Lichess import. The rules of game
 * analysis and review.
 *
 *   - Only a player of the game may ask, and only after the game finished
 *     (nothing comments during play). Each player gets their own.
 *   - Each is made once: asking again opens the stored board.
 *   - An admin setting limits new analyses per member per day;
 *     opening a stored one never counts.
 */
final class GameReviews
{
    public const string MODE_ANALYSIS = 'analysis';
    public const string MODE_REVIEW = 'review';
    public const array MODES = [self::MODE_ANALYSIS, self::MODE_REVIEW];

    /** The admin setting: new analyses per member per day, 0 = no limit. */
    public const string DAILY_LIMIT_SETTING = 'review.daily_limit';
    public const int DAILY_LIMIT = 10;

    /** Plies sent in one batch by the browser (the first ~10 moves first). */
    public const int BATCH_PLIES = 20;

    /** The second pass: at most this many plies, this many plies deeper, never deeper than MAX. */
    public const int MAX_REFINE = 12;
    public const int REFINE_EXTRA_DEPTH = 2;
    public const int MAX_REFINE_DEPTH = 8;

    /** A swing of this many centipawns or more is checked again in the second pass. */
    public const int REFINE_SWING = 100;

    /** Pieces under pressure are named from this rating on (the 1400 band). */
    public const int FULL_PRESSURE_FROM = 1400;

    /*********************************
     * GAME REVIEWS: THE DAILY LIMIT *
     *********************************/

    /**
     * New analyses a member may start per day, from the admin setting; 0 means
     * no limit.
     */
    public static function dailyLimitIn(SettingsRepository $settings): int
    {
        return max(0, $settings->getInt(self::DAILY_LIMIT_SETTING, self::DAILY_LIMIT));
    }

    /*****************************************
     * GAME REVIEWS: MAY THIS MEMBER ANALYSE *
     *****************************************/

    /**
     * Refuses unless the member played the game and it is finished.
     *
     * @throws ActionRefused when this member may not analyse this game (PHPStan strict code check)
     */
    public static function checkMayAnalyse(?Game $game, int $userId): void
    {
        if ($game === null || !$game->isPlayer($userId)) {
            throw new ActionRefused('review.not_allowed');
        }
        if ($game->state !== Game::STATE_FINISHED) {
            throw new ActionRefused('review.not_finished');
        }
    }

    /******************************************
     * GAME REVIEWS: THE DEPTH OF AN ANALYSIS *
     ******************************************/

    /**
     * The depth the analysis runs at: the one stored with its first engine facts
     * (the device's probe picked it), or 0 when none is stored yet (the page probes).
     *
     * @param list<array<mixed>> $facts (PHPStan strict code check)
     */
    public static function depthOf(array $facts): int
    {
        foreach ($facts as $fact) {
            if (($fact['book'] ?? true) === false && is_int($fact['depth'] ?? null)) {
                return $fact['depth'];
            }
        }

        return 0;
    }

    /*****************************************
     * GAME REVIEWS: THE SECOND PASS'S DEPTH *
     *****************************************/

    /**
     * The second pass's depth: a little deeper than the first, never beyond
     * MAX_REFINE_DEPTH.
     */
    public static function refineDepth(int $depth): int
    {
        return min(self::MAX_REFINE_DEPTH, max(4, $depth) + self::REFINE_EXTRA_DEPTH);
    }

    /*******************************************
     * GAME REVIEWS: PLIES FOR THE SECOND PASS *
     *******************************************/

    /**
     * The plies the second pass checks again: a swing of REFINE_SWING or more, or a mate,
     * the biggest first, at most MAX_REFINE.
     *
     * @param list<array{book: bool, best: string, bestCp: int, bestMate: int|null, playedCp: int, playedMate: int|null}> $facts (PHPStan strict code check)
     * @return list<int> (PHPStan strict code check)
     */
    public static function pliesToRefine(array $facts): array
    {
        $swings = [];
        foreach ($facts as $ply => $fact) {
            if ($fact['book'] || $fact['best'] === '') {
                continue;
            }
            $loss = AnalysisFacts::loss($fact);
            if ($loss >= self::REFINE_SWING || $fact['bestMate'] !== null || $fact['playedMate'] !== null) {
                $swings[$ply] = $loss;
            }
        }
        arsort($swings);

        return array_slice(array_keys($swings), 0, self::MAX_REFINE);
    }

    /********************************************
     * GAME REVIEWS: FACTS WITHOUT ENGINE LINES *
     ********************************************/

    /**
     * True for stored facts from an older version without engine lines: such
     * an analysis is redone once.
     *
     * @param list<array<mixed>> $facts (PHPStan strict code check)
     */
    public static function isFromBeforeLines(array $facts): bool
    {
        foreach ($facts as $fact) {
            if (!array_key_exists('playedLine', $fact)) {
                return true;
            }
        }

        return false;
    }

    /***************************************
     * GAME REVIEWS: CHECK THE DAILY LIMIT *
     ***************************************/

    /**
     * Refuses when the member already started as many analyses today as the
     * limit allows.
     *
     * @throws ActionRefused when the daily limit is reached (PHPStan strict code check)
     */
    public static function checkDailyLimit(int $startedToday, int $limit): void
    {
        if ($limit > 0 && $startedToday >= $limit) {
            throw new ActionRefused('review.daily_limit', ['max' => $limit]);
        }
    }
}
