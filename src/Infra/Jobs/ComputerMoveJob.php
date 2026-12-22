<?php

/***************************************
 * THE COMPUTER'S CORRESPONDENCE MOVES *
 ***************************************/

declare(strict_types=1);

namespace PhpChess\Infra\Jobs;

use PhpChess\Domain\Computer\ComputerGames;

/**
 * The computer's correspondence moves: plays the held
 * replies whose time has come, so the computer keeps the pace of the game
 * even when nobody is online.
 *
 * Runs every minute, from a real cron job or from the pseudo-cron after
 * page visits. Each move goes through Games::move()
 * like any other, which also tells the player.
 *
 * Used by Kernel.
 */
final class ComputerMoveJob implements Job
{
    private const int MOVES_PER_RUN = 50;

    public function __construct(
        private readonly ComputerGames $computerGames, // games against the computer
        private readonly ?int $fixedNow = null,
    ) {
    }

    /***************************
     * COMPUTER MOVE JOB: NAME *
     ***************************/

    /** The job's fixed name in the jobs table. */
    public function name(): string
    {
        return 'computer_moves';
    }

    /***************************************
     * COMPUTER MOVE JOB: INTERVAL SECONDS *
     ***************************************/

    /** The least number of seconds between two runs. */
    public function intervalSeconds(): int
    {
        return 60;
    }

    /**************************
     * COMPUTER MOVE JOB: RUN *
     **************************/

    /** Does one batch of the work and returns a short result text. */
    public function run(): string
    {
        $now = $this->fixedNow ?? time();
        $played = $this->computerGames->playDueReplies($now, self::MOVES_PER_RUN);

        return "{$played} computer moves played";
    }
}
