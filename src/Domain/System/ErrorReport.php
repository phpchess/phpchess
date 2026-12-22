<?php

/*********************************************************
 * READS THE ERROR LOGS INTO GROUPS THE ADMIN CAN ACT ON *
 *********************************************************/

declare(strict_types=1);

namespace PhpChess\Domain\System;

use PhpChess\Infra\System\ErrorGroupRepository;
use PhpChess\Infra\System\SettingsRepository;

/**
 * Reads the error logs into groups the admin can act on.
 *
 * phpChess writes its errors to storage/logs/errors.log (ErrorHandler) and
 * PHP writes its own to storage/logs/php-errors.log. readNewLines() reads
 * only what was added since the last time (the setting
 * "errors.read_up_to.<file>" keeps where it stopped), so a long log is
 * read once, never again. A log that got shorter was cleaned: it is read
 * from the start.
 *
 * Each error is counted in its group (ErrorGroupRepository); numbers in the
 * message (ids, times) are left out of the group's fingerprint, so
 * "game 12 not found" and "game 13 not found" are one group.
 *
 * Used by WorkList and Services.
 */
final class ErrorReport
{
    /** The log files read, in storage/logs/. */
    public const array LOG_FILES = ['errors.log', 'php-errors.log'];

    /** At most this many bytes per file and visit, so a page never waits long. */
    private const int MOST_BYTES_PER_READ = 1_000_000;

    public function __construct(
        private readonly ErrorGroupRepository $groups, // errors, grouped by kind (error_groups table)
        private readonly SettingsRepository $settings, // reads and writes the site settings (settings table)
        private readonly string $logFolder,
        private readonly string $appRoot,
    ) {
    }

    /********************************
     * ERROR REPORT: READ NEW LINES *
     ********************************/

    /** Reads what the logs gained since last time. Returns how many errors were counted. */
    public function readNewLines(): int
    {
        $counted = 0;
        foreach (self::LOG_FILES as $fileName) {
            $counted += $this->readOneLog($fileName);
        }

        return $counted;
    }

    /*******************************************
     * ERROR REPORT: HELPERS OF READ NEW LINES *
     *******************************************/

    private function readOneLog(string $fileName): int
    {
        $path = $this->logFolder . '/' . $fileName;
        if (!is_file($path) || !is_readable($path)) {
            return 0;
        }
        $settingName = 'errors.read_up_to.' . str_replace(['.', '-'], '_', $fileName);
        $readUpTo = $this->settings->getInt($settingName);
        $size = (int) filesize($path);
        if ($size < $readUpTo) {
            $readUpTo = 0; // The log was cleaned or replaced.
        }
        if ($size === $readUpTo) {
            return 0;
        }

        $file = fopen($path, 'rb');
        if ($file === false) {
            return 0;
        }
        fseek($file, $readUpTo);
        $text = (string) fread($file, self::MOST_BYTES_PER_READ);
        fclose($file);

        // Only whole lines: an unfinished last line is read next time.
        $lastBreak = strrpos($text, "\n");
        if ($lastBreak === false) {
            return 0;
        }
        $text = substr($text, 0, $lastBreak + 1);
        $this->settings->set($settingName, $readUpTo + strlen($text));

        $counted = 0;
        foreach (explode("\n", $text) as $line) {
            $error = $this->parseLine($line);
            if ($error !== null) {
                $this->groups->record(self::fingerprint($error['kind'], $error['message']), $error['kind'], $error['message'], $error['place'], $error['at']);
                $counted++;
            }
        }

        return $counted;
    }

    /****************************
     * ERROR REPORT: PARSE LINE *
     ****************************/

    /**
     * One log line read as an error, or null for other lines (the trace lines).
     *
     *   errors.log:     [2026-11-30 12:00:00] PDOException: message in /path/file.php:42
     *   php-errors.log: [30-Nov-2026 12:00:00 UTC] PHP Warning:  message in /path/file.php on line 42
     *
     * @return array{kind: string, message: string, place: string, at: int}|null (PHPStan strict code check)
     */
    public function parseLine(string $line): ?array
    {
        $line = rtrim($line);
        if (preg_match('/^\[(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\] ([A-Za-z0-9_\\\\]+): (.*) in (.+):(\d+)$/', $line, $match) === 1) {
            return $this->error($match[2], $match[3], $match[4] . ':' . $match[5], $match[1] . ' UTC');
        }
        if (preg_match('/^\[([^\]]+)\] PHP ([A-Za-z ]+?):\s+(.*) in (.+) on line (\d+)$/', $line, $match) === 1) {
            return $this->error('PHP ' . $match[2], $match[3], $match[4] . ':' . $match[5], $match[1]);
        }

        return null;
    }

    /***************************************
     * ERROR REPORT: HELPERS OF PARSE LINE *
     ***************************************/

    /** @return array{kind: string, message: string, place: string, at: int} (PHPStan strict code check) */
    private function error(string $kind, string $message, string $place, string $when): array
    {
        // The place without the install's folder, which says nothing to the admin.
        $place = str_replace([$this->appRoot . '/', $this->appRoot . '\\', '\\'], ['', '', '/'], $place);
        $at = strtotime($when);

        return ['kind' => $kind, 'message' => $message, 'place' => $place, 'at' => $at === false ? time() : $at];
    }

    /*****************************
     * ERROR REPORT: FINGERPRINT *
     *****************************/

    /** The same text for every repeat of one error: its kind and message, numbers left out. */
    public static function fingerprint(string $kind, string $message): string
    {
        return sha1($kind . '|' . preg_replace('/\d+/', '#', $message));
    }
}
