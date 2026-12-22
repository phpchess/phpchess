<?php

/****************************************************
 * REMOVES PLAYERS' OLD OWN STUDY GAMES, ONCE A DAY *
 ****************************************************/

declare(strict_types=1);

namespace PhpChess\Infra\Jobs;

use PhpChess\Domain\Lichess\StudyImport;
use PhpChess\Infra\Lichess\StudyRepository;
use PhpChess\Infra\System\SettingsRepository;

/**
 * Removes players' old own study games, once a day.
 *
 * A game a player imported or pasted is removed when it is older than the
 * admin's number of days (30 unless changed; 0 means never), unless the
 * player pressed "Keep". The game list shows each game's removal date,
 * so nothing disappears by surprise. Theme games are never removed here.
 *
 * Used by Kernel.
 */
final class StudyGamesCleanupJob implements Job
{
    private const int ROWS_PER_RUN = 1000;

    public function __construct(
        private readonly StudyRepository $studies, // study themes and study games (study_themes and study_games tables)
        private readonly SettingsRepository $settings, // reads and writes the site settings (settings table)
        /** A fixed time for tests; null means the real clock, like the other jobs. */
        private readonly ?int $fixedNow = null,
    ) {
    }

    /*********************************
     * STUDY GAMES CLEANUP JOB: NAME *
     *********************************/

    /** The job's fixed name in the jobs table. */
    public function name(): string
    {
        return 'study-games-cleanup';
    }

    /*********************************************
     * STUDY GAMES CLEANUP JOB: INTERVAL SECONDS *
     *********************************************/

    /** The least number of seconds between two runs. */
    public function intervalSeconds(): int
    {
        return 86400;
    }

    /********************************
     * STUDY GAMES CLEANUP JOB: RUN *
     ********************************/

    /** Does one batch of the work and returns a short result text. */
    public function run(): string
    {
        $days = StudyImport::ownGameDaysIn($this->settings);
        if ($days === 0) {
            return 'own study games are kept for ever';
        }
        $removed = $this->studies->removeOldOwnGames(($this->fixedNow ?? time()) - $days * 86400, self::ROWS_PER_RUN);

        return "{$removed} old own study games removed";
    }
}
