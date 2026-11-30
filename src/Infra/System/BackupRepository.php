<?php

declare(strict_types=1);

namespace PhpChess\Infra\System;

use PhpChess\Infra\Repository;

/**
 * The database side of the backup (A170, A177): lists phpChess's tables,
 * reads their structure and rows in batches, empties a table and puts rows
 * back with prepared statements, and owns the small self-test table.
 *
 * Table and column names never come from a file as they are: the restore
 * checks each one against the tables and columns that really exist first.
 */
final class BackupRepository extends Repository
{
    /** Rows read per query, so a big table never fills the memory. */
    public const int BATCH = 500;

    /** The table the restore self-test writes, backs up and reads back (A177). */
    public const string SELFTEST_TABLE = 'backup_selftest';

    // --- Reading ---

    /**
     * The full names of this install's tables (with the prefix), A to Z.
     *
     * @return list<string>
     */
    public function tableNames(): array
    {
        $names = [];
        foreach ($this->database->fetchAll('SHOW TABLES') as $row) {
            $name = self::textOf(array_values($row)[0] ?? '');
            if ($name !== '' && str_starts_with($name, $this->database->tablePrefix)) {
                $names[] = $name;
            }
        }
        sort($names);

        return $names;
    }

    /** The CREATE TABLE statement of one table, as the server shows it. */
    public function createStatement(string $fullTableName): string
    {
        $row = $this->database->fetchRow('SHOW CREATE TABLE `' . $this->checkedFullName($fullTableName) . '`');

        return self::textOf($row['Create Table'] ?? '');
    }

    /**
     * One batch of rows, in the table's own order.
     *
     * @return list<array<string, mixed>>
     */
    public function rowBatch(string $fullTableName, int $offset): array
    {
        return $this->database->fetchAll(
            'SELECT * FROM `' . $this->checkedFullName($fullTableName) . '` LIMIT ' . self::BATCH . ' OFFSET ' . max(0, $offset),
        );
    }

    /** The newest database update the install has run (the "schema" number). */
    public function schemaNumber(): int
    {
        return self::intOf($this->database->fetchValue('SELECT MAX(migration_number) FROM `' . $this->table('schema_migrations') . '`'));
    }

    /**
     * The real column names of a table.
     *
     * @return list<string>
     */
    public function columnsOf(string $fullTableName): array
    {
        $rows = $this->database->fetchAll('SHOW COLUMNS FROM `' . $this->checkedFullName($fullTableName) . '`');

        return array_map(fn (array $row): string => self::textOf($row['Field']), $rows);
    }

    // --- Writing (restore) ---

    /**
     * Runs the whole restore as one transaction: all rows come back, or none.
     *
     * @param callable(): void $work
     */
    public function inOneTransaction(callable $work): void
    {
        $this->database->transaction($work);
    }

    /** Switches the foreign key checks off (true) or back on, for the restore. */
    public function setForeignKeyChecks(bool $on): void
    {
        if ($on) {
            $this->database->run('SET FOREIGN_KEY_CHECKS = 1');

            return;
        }
        $this->database->run('SET FOREIGN_KEY_CHECKS = 0');
    }

    /** Removes every row of a table, before its rows come back from the backup. */
    public function emptyTable(string $fullTableName): void
    {
        $this->database->run('DELETE FROM `' . $this->checkedFullName($fullTableName) . '`');
    }

    /**
     * Puts one row back. Its columns must already be checked by the caller.
     *
     * @param array<string, string|int|float|null> $row
     */
    public function insertRow(string $fullTableName, array $row): void
    {
        $columns = array_keys($row);
        $this->database->run(
            'INSERT INTO `' . $this->checkedFullName($fullTableName) . '` (`' . implode('`, `', $columns) . '`) VALUES ('
            . implode(', ', array_fill(0, count($columns), '?')) . ')',
            array_values($row),
        );
    }

    // --- The self-test table (A177) ---

    /** Creates the self-test table, empty. */
    public function createSelfTestTable(): void
    {
        $this->dropSelfTestTable();
        $this->database->run(
            'CREATE TABLE ' . $this->table(self::SELFTEST_TABLE) . ' ('
            . ' id INT UNSIGNED NOT NULL PRIMARY KEY,'
            . ' label VARCHAR(100) NOT NULL,'
            . ' note TEXT NULL,'
            . ' amount DECIMAL(8,2) NULL,'
            . ' made_at DATETIME(3) NOT NULL'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        );
    }

    public function dropSelfTestTable(): void
    {
        $this->database->run('DROP TABLE IF EXISTS ' . $this->table(self::SELFTEST_TABLE));
    }

    /** The self-test table's full name, with the prefix. */
    public function selfTestTableName(): string
    {
        return $this->table(self::SELFTEST_TABLE);
    }

    // --- Helpers ---

    /** A full table name, refused unless it is one of this install's table names in form. */
    private function checkedFullName(string $fullTableName): string
    {
        $prefix = $this->database->tablePrefix;
        if (!str_starts_with($fullTableName, $prefix)) {
            throw new \RuntimeException("Not a phpChess table: {$fullTableName}");
        }

        // table() checks the name's characters and adds the prefix back.
        return $this->table(substr($fullTableName, strlen($prefix)));
    }
}
