<?php

/*****************
 * THE CLOCK JOB *
 *****************/

declare(strict_types=1);

namespace PhpChess\Infra\Jobs;

use PhpChess\Domain\Play\GameEndings;
use PhpChess\Infra\Play\ChallengeRepository;
use PhpChess\Infra\Play\GameRepository;

/**
 * The clock job: ends games whose move deadline has passed (correspondence)
 * or whose flag has fallen without a poll noticing it (timed, a backup),
 * and closes challenges past their expiry.
 *
 * Runs every minute. Each overdue game goes through GameEndings::endIfOverdue(),
 * which locks the game, takes vacation days into account and ends it with
 * GameEndings::end()'s rules, so a move that arrives at the same moment is
 * either before or after the timeout, never both.
 *
 * Used by Kernel.
 */
final class GameClockJob implements Job
{
    private const int GAMES_PER_RUN = 50;

    public function __construct(
        private readonly GameEndings $endings, // ends a game and writes its result (games, ratings, notices and tournament_pairings tables)
        private readonly GameRepository $gameRecords, // the games and their moves (games and moves tables)
        private readonly ChallengeRepository $challenges, // the challenges table
        private readonly ?int $fixedNow = null,
    ) {
    }

    /************************
     * GAME CLOCK JOB: NAME *
     ************************/

    /** The job's fixed name in the jobs table. */
    public function name(): string
    {
        return 'game_clocks';
    }

    /************************************
     * GAME CLOCK JOB: INTERVAL SECONDS *
     ************************************/

    /** The least number of seconds between two runs. */
    public function intervalSeconds(): int
    {
        return 60;
    }

    /***********************
     * GAME CLOCK JOB: RUN *
     ***********************/

    /** Does one batch of the work and returns a short result text. */
    public function run(): string
    {
        $now = $this->fixedNow ?? time();

        $endedCount = 0;
        foreach ($this->gameRecords->overdueGameIds($now, self::GAMES_PER_RUN) as $gameId) {
            $nowMs = $this->fixedNow === null ? (int) floor(microtime(true) * 1000) : $now * 1000;
            if ($this->endings->endIfOverdue($gameId, $now, $nowMs)) {
                $endedCount++;
            }
        }
        $expiredCount = $this->challenges->expireOld($now);

        return "{$endedCount} games ended on time, {$expiredCount} challenges expired";
    }
}
