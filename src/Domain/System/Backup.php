<?php

/**************************************************************
 * THE DATABASE BACKUP, ITS RESTORE AND THE RESTORE SELF-TEST *
 **************************************************************/

declare(strict_types=1);

namespace PhpChess\Domain\System;

use PhpChess\Domain\ActionRefused;
use PhpChess\Infra\System\BackupRepository;
use PhpChess\Infra\System\SettingsRepository;
use Throwable;

/**
 * The database backup, its restore and the restore self-test.
 *
 *   1. writeLines() gives the whole database as lines of a backup file
 *      (BackupFormat). writeGzip() compresses them piece by piece into a
 *      temporary stream (php://temp: memory, then PHP's temp folder, never
 *      the web folder, gone when the request ends), so the download can
 *      say its exact size. No mysqldump program is needed.
 *   2. restoreFile() reads such a file back. It first reads the whole file
 *      to check it (ours, complete, same database version); only then does
 *      it empty each table and put its rows back, in one transaction.
 *      It never runs SQL from the file: every row goes in as a prepared
 *      statement, to a table and columns that really exist.
 *   3. selfTest() writes a small test table, backs it up, removes it, reads
 *      it back and compares. Real data is never touched.
 *
 * Settings: backup.last_at (time of the last download), backup.remind_days
 * (7: warn when older), backup.selftest_result ('passed' / 'failed: ...').
 *
 * Used by WorkList, BackupController, InstallerController and Services.
 */
final class Backup
{
    public const int DEFAULT_REMIND_DAYS = 7;

    public function __construct(
        private readonly BackupRepository $repository, // reads and writes whole tables for a backup
        private readonly SettingsRepository $settings, // reads and writes the site settings (settings table)
    ) {
    }

    /***********************
     * BACKUP: WRITE LINES *
     ***********************/

    /**
     * Every line of the backup file, one after the other.
     *
     * @param list<string>|null $onlyTables  full table names; null for all of them (PHPStan strict code check)
     * @return \Generator<int, string> (PHPStan strict code check)
     */
    public function writeLines(int $now, ?array $onlyTables = null): \Generator
    {
        yield from BackupFormat::headerLines($this->repository->schemaNumber(), $this->ownPrefix(), $now);

        foreach ($onlyTables ?? $this->repository->tableNames() as $table) {
            yield from BackupFormat::tableLines($table, $this->repository->createStatement($table));
            $offset = 0;
            do {
                $rows = $this->repository->rowBatch($table, $offset);
                foreach ($rows as $row) {
                    yield BackupFormat::insertLine($table, $row);
                }
                $offset += BackupRepository::BATCH;
            } while (count($rows) === BackupRepository::BATCH);
        }

        yield from BackupFormat::footerLines();
    }

    /**********************
     * BACKUP: WRITE GZIP *
     **********************/

    /**
     * Writes the backup gzip-compressed into an open stream, piece by piece.
     * Notes the time, so the work list knows when the last backup was made.
     *
     * @param resource $stream
     */
    public function writeGzip($stream, int $now): void
    {
        $compressor = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
        if ($compressor === false) {
            throw new \RuntimeException('This PHP has no zlib; the backup cannot be compressed.');
        }
        foreach ($this->writeLines($now) as $line) {
            fwrite($stream, (string) deflate_add($compressor, $line . "\n", ZLIB_NO_FLUSH));
        }
        fwrite($stream, (string) deflate_add($compressor, '', ZLIB_FINISH));
        $this->settings->set('backup.last_at', $now);
    }

    /*********************
     * BACKUP: FILE NAME *
     *********************/

    /** The file name for a download made now, for example "phpchess-backup-2026-11-30.sql.gz". */
    public static function fileName(int $now): string
    {
        return 'phpchess-backup-' . gmdate('Y-m-d-His', $now) . '.sql.gz';
    }

    /************************
     * BACKUP: RESTORE FILE *
     ************************/

    /**
     * Reads a backup file (.sql.gz or .sql) back into the database.
     * Returns how many tables and rows came back.
     *
     * @return array{tables: int, rows: int} (PHPStan strict code check)
     */
    public function restoreFile(string $path): array
    {
        $readLines = function () use ($path): \Generator {
            // gzopen() also reads a file that is not compressed.
            $file = @gzopen($path, 'rb');
            if ($file === false) {
                throw new ActionRefused('backup.not_a_backup');
            }
            try {
                while (($line = gzgets($file)) !== false) {
                    yield rtrim($line, "\r\n");
                }
            } finally {
                gzclose($file);
            }
        };

        return $this->restoreLines($readLines);
    }

    /*************************
     * BACKUP: RESTORE LINES *
     *************************/

    /**
     * Reads backup lines back in. The function is called twice: once to
     * check the whole file, once to write.
     *
     * @param callable(): iterable<string> $readLines (PHPStan strict code check)
     * @param list<string>|null $onlyTables  full table names allowed; null for all of this install's (PHPStan strict code check)
     * @return array{tables: int, rows: int} (PHPStan strict code check)
     */
    public function restoreLines(callable $readLines, ?array $onlyTables = null): array
    {
        $allowedTables = $onlyTables ?? $this->repository->tableNames();

        // First reading: is it ours, complete, and from this database version?
        $filePrefix = $this->checkWholeFile($readLines(), $allowedTables);

        // Second reading: empty each table, then put its rows back.
        $tables = 0;
        $rows = 0;
        $columnsOfTable = [];
        $this->repository->inOneTransaction(function () use ($readLines, $filePrefix, $allowedTables, &$tables, &$rows, &$columnsOfTable): void {
            $this->repository->setForeignKeyChecks(false);
            try {
                foreach ($readLines() as $line) {
                    $tableStart = BackupFormat::readTableStart($line);
                    if ($tableStart !== null) {
                        $table = $this->localName($tableStart, $filePrefix);
                        $this->repository->emptyTable($table);
                        $columnsOfTable[$table] = $this->repository->columnsOf($table);
                        $tables++;
                        continue;
                    }
                    $insert = BackupFormat::readInsertLine($line);
                    if ($insert === null) {
                        continue;
                    }
                    $table = $this->localName($insert['table'], $filePrefix);
                    if (!in_array($table, $allowedTables, true) || !isset($columnsOfTable[$table])) {
                        throw new ActionRefused('backup.not_a_backup');
                    }
                    foreach (array_keys($insert['row']) as $column) {
                        if (!in_array($column, $columnsOfTable[$table], true)) {
                            throw new ActionRefused('backup.other_version');
                        }
                    }
                    $this->repository->insertRow($table, $insert['row']);
                    $rows++;
                }
            } finally {
                $this->repository->setForeignKeyChecks(true);
            }
        });

        return ['tables' => $tables, 'rows' => $rows];
    }

    /************************************
     * BACKUP: HELPERS OF RESTORE LINES *
     ************************************/

    /**
     * Reads the whole file once and refuses it unless it is a complete
     * phpChess backup of this database version. Returns the file's prefix.
     *
     * @param iterable<string> $lines (PHPStan strict code check)
     * @param list<string> $allowedTables (PHPStan strict code check)
     */
    private function checkWholeFile(iterable $lines, array $allowedTables): string
    {
        $header = [];
        $lineNumber = 0;
        $lastLine = '';
        foreach ($lines as $line) {
            $lineNumber++;
            if ($lineNumber === 1 && $line !== BackupFormat::FIRST_LINE) {
                throw new ActionRefused('backup.not_a_backup');
            }
            $headerPart = BackupFormat::readHeaderLine($line);
            if ($headerPart !== null) {
                $header[$headerPart[0]] = $headerPart[1];
            }
            $tableStart = BackupFormat::readTableStart($line);
            if ($tableStart !== null && !in_array($this->localName($tableStart, $header['prefix'] ?? ''), $allowedTables, true)) {
                throw new ActionRefused('backup.unknown_table', ['table' => $tableStart]);
            }
            if ($line !== '') {
                $lastLine = $line;
            }
        }

        if (($header['format'] ?? '') !== (string) BackupFormat::VERSION || !isset($header['prefix'])) {
            throw new ActionRefused('backup.not_a_backup');
        }
        if ($lastLine !== BackupFormat::LAST_LINE) {
            throw new ActionRefused('backup.incomplete');
        }
        if (($header['schema'] ?? '') !== (string) $this->repository->schemaNumber()) {
            throw new ActionRefused('backup.other_version', ['schema' => $header['schema'] ?? '?']);
        }

        return $header['prefix'];
    }

    /** A table name from the file, with this install's prefix instead of the file's. */
    private function localName(string $fileTable, string $filePrefix): string
    {
        $shortName = $filePrefix !== '' && str_starts_with($fileTable, $filePrefix) ? substr($fileTable, strlen($filePrefix)) : $fileTable;

        return $this->ownPrefix() . $shortName;
    }

    /*********************
     * BACKUP: SELF TEST *
     *********************/

    /**
     * Writes a test table, backs it up, removes its rows, restores them
     * and compares. Returns '' when everything came back the same, or what
     * went wrong. The result is kept in the setting backup.selftest_result.
     */
    public function selfTest(int $now): string
    {
        $testRows = [
            ['id' => 1, 'label' => 'plain text', 'note' => null, 'amount' => '12.50', 'made_at' => '2026-01-02 03:04:05.678'],
            ['id' => 2, 'label' => "quote ' and backslash \\", 'note' => "two\nlines", 'amount' => null, 'made_at' => '2026-11-30 23:59:59.000'],
            ['id' => 3, 'label' => 'Ümlaut, 象棋 and ♞', 'note' => '', 'amount' => '-0.01', 'made_at' => '2000-01-01 00:00:00.000'],
        ];

        $problem = '';
        try {
            $this->repository->createSelfTestTable();
            $table = $this->repository->selfTestTableName();
            foreach ($testRows as $row) {
                $this->repository->insertRow($table, $row);
            }
            $lines = iterator_to_array($this->writeLines($now, [$table]), false);
            $this->repository->emptyTable($table);
            $this->restoreLines(fn (): array => $lines, [$table]);
            $restored = $this->repository->rowBatch($table, 0);
            $problem = self::compareRows($testRows, $restored);
        } catch (Throwable $error) {
            $problem = $error instanceof ActionRefused ? $error->languageKey : $error->getMessage();
        } finally {
            try {
                $this->repository->dropSelfTestTable();
            } catch (Throwable) {
                // The table stays; the next self-test removes it first.
            }
        }

        $this->settings->set('backup.selftest_result', $problem === '' ? 'passed' : 'failed: ' . mb_substr($problem, 0, 200));
        $this->settings->set('backup.selftest_at', $now);

        return $problem;
    }

    /********************************
     * BACKUP: HELPERS OF SELF TEST *
     ********************************/

    /**
     * '' when the restored rows equal the test rows, or the first difference.
     *
     * @param list<array<string, mixed>> $expected (PHPStan strict code check)
     * @param list<array<string, mixed>> $actual (PHPStan strict code check)
     */
    private static function compareRows(array $expected, array $actual): string
    {
        if (count($expected) !== count($actual)) {
            return 'expected ' . count($expected) . ' rows, got ' . count($actual);
        }
        foreach ($expected as $index => $row) {
            foreach ($row as $column => $value) {
                $got = $actual[$index][$column] ?? null;
                // Compared as text: the database gives numbers and times back as text.
                $same = $value === null ? $got === null : is_scalar($got) && is_scalar($value) && (string) $got === (string) $value;
                if (!$same) {
                    return 'row ' . ($index + 1) . ", column {$column} came back different";
                }
            }
        }

        return '';
    }

    /**************************
     * BACKUP: LAST BACKUP AT *
     **************************/

    /** When the last backup was downloaded (Unix time), or 0 for never. */
    public function lastBackupAt(): int
    {
        return $this->settings->getInt('backup.last_at');
    }

    /***********************
     * BACKUP: REMIND DAYS *
     ***********************/

    /** After how many days without a backup the work list warns. */
    public function remindDays(): int
    {
        return $this->settings->getInt('backup.remind_days', self::DEFAULT_REMIND_DAYS);
    }

    /******************
     * BACKUP: IS DUE *
     ******************/

    /** True when the last backup is too old (or there is none). */
    public function isDue(int $now): bool
    {
        return $now - $this->lastBackupAt() > $this->remindDays() * 86400;
    }

    /****************************
     * BACKUP: SELF TEST RESULT *
     ****************************/

    /** The self-test's last result: 'passed', 'failed: ...', or '' when it never ran. */
    public function selfTestResult(): string
    {
        return $this->settings->getString('backup.selftest_result');
    }

    /*******************
     * BACKUP: HELPERS *
     *******************/

    /** This install's table prefix, read from a table name the repository gives. */
    private function ownPrefix(): string
    {
        $selfTestName = $this->repository->selfTestTableName();

        return substr($selfTestName, 0, strlen($selfTestName) - strlen(BackupRepository::SELFTEST_TABLE));
    }
}
