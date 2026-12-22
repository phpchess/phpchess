<?php

/*******************
 * THE CLEANUP JOB *
 *******************/

declare(strict_types=1);

namespace PhpChess\Infra\Jobs;

use PhpChess\Infra\Database;
use PhpChess\Infra\Identity\LoginAttemptRepository;
use PhpChess\Infra\Identity\TokenRepository;

/**
 * The cleanup job: removes data that is no longer needed (retention).
 *
 * Removes old rate-limit counters, expired and used tokens, login attempts
 * older than 90 days, and old log files. Later chunks add their own cleanup
 * here (old notifications), and admin cleanup pages like phpChess 4.x's
 * scripts follow later. Each run deletes a limited number of rows, so
 * it stays short.
 *
 * Used by Kernel.
 */
final class CleanupJob implements Job
{
    /** Rate-limit counters older than this are deleted. */
    private const int RATE_LIMIT_KEEP_SECONDS = 86400;

    /** Log files older than this are deleted. */
    private const int LOG_KEEP_DAYS = 30;

    private const int ROWS_PER_RUN = 5000;

    public function __construct(
        private readonly Database $database, // the database connection
        private readonly string $logFolder,
        private readonly TokenRepository $tokens, // one-time links sent by email (user_tokens table)
        private readonly LoginAttemptRepository $loginAttempts, // login tries (login_attempts table)
    ) {
    }

    /*********************
     * CLEANUP JOB: NAME *
     *********************/

    /** The job's fixed name in the jobs table. */
    public function name(): string
    {
        return 'cleanup';
    }

    /*********************************
     * CLEANUP JOB: INTERVAL SECONDS *
     *********************************/

    /** The least number of seconds between two runs. */
    public function intervalSeconds(): int
    {
        return 3600;
    }

    /********************
     * CLEANUP JOB: RUN *
     ********************/

    /** Does one batch of the work and returns a short result text. */
    public function run(): string
    {
        $deletedCounters = $this->database->run(
            'DELETE FROM ' . $this->database->table('rate_limits')
            . ' WHERE window_start < UTC_TIMESTAMP() - INTERVAL ' . self::RATE_LIMIT_KEEP_SECONDS . ' SECOND'
            . ' LIMIT ' . self::ROWS_PER_RUN,
        )->rowCount();

        $deletedTokens = $this->tokens->deleteOldTokens();
        $deletedAttempts = $this->loginAttempts->deleteOlderThan90Days();
        $deletedLogs = $this->deleteOldLogFiles();

        return "{$deletedCounters} rate-limit rows, {$deletedTokens} tokens, {$deletedAttempts} login attempts"
            . " and {$deletedLogs} old log files removed";
    }

    /************************
     * CLEANUP JOB: HELPERS *
     ************************/

    /** Deletes the daily request logs (requests-YYYY-MM-DD.log) older than LOG_KEEP_DAYS. */
    private function deleteOldLogFiles(): int
    {
        $files = glob($this->logFolder . '/requests-*.log');
        if ($files === false) {
            return 0;
        }

        $oldestKept = time() - self::LOG_KEEP_DAYS * 86400;
        $deleted = 0;
        foreach ($files as $file) {
            $modifiedAt = filemtime($file);
            if ($modifiedAt !== false && $modifiedAt < $oldestKept && unlink($file)) {
                $deleted++;
            }
        }

        return $deleted;
    }
}
