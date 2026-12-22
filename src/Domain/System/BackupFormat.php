<?php

/****************************************************
 * THE TEXT OF A DATABASE BACKUP FILE, LINE BY LINE *
 ****************************************************/

declare(strict_types=1);

namespace PhpChess\Domain\System;

/**
 * The text of a database backup file, line by line.
 *
 * A backup is a plain SQL file that phpMyAdmin can import into an empty
 * database. phpChess writes it in a strict shape, so that it can also read
 * it back itself without ever running SQL from a file:
 *
 *   -- phpChess database backup            the first line, always
 *   -- format: 1                           this file's shape
 *   -- schema: 16                          the last database update it has
 *   -- prefix: phpc_                       the table names' prefix
 *   -- written: 2026-11-30 12:00:00 UTC
 *   SET NAMES utf8mb4;
 *   SET FOREIGN_KEY_CHECKS = 0;
 *   DROP TABLE IF EXISTS `phpc_users`;     one table starts
 *   CREATE TABLE `phpc_users` (...);       its structure, on one line
 *   INSERT INTO `phpc_users` (`id`, `username`) VALUES (1, 'anna');   one line per row
 *   SET FOREIGN_KEY_CHECKS = 1;
 *   -- end of backup                       the last line: the file is complete
 *
 * Values are written so that no escaping rules are needed: numbers as they
 * are, NULL as NULL, simple text in single quotes, and any text with quotes,
 * backslashes, line breaks or other special characters as a hex number
 * (0x616E6E61 is 'anna'). MySQL and MariaDB read both forms the same way.
 *
 * Used by Backup.
 */
final class BackupFormat
{
    public const int VERSION = 1;
    public const string FIRST_LINE = '-- phpChess database backup';
    public const string LAST_LINE = '-- end of backup';

    /*******************************
     * BACKUP FORMAT: HEADER LINES *
     *******************************/

    /**
     * The lines at the top of the file.
     *
     * @return list<string> (PHPStan strict code check)
     */
    public static function headerLines(int $schema, string $prefix, int $now): array
    {
        return [
            self::FIRST_LINE,
            '-- format: ' . self::VERSION,
            '-- schema: ' . $schema,
            '-- prefix: ' . $prefix,
            '-- written: ' . gmdate('Y-m-d H:i:s', $now) . ' UTC',
            '-- Restore: in phpChess (Admin, Backups), or import into an empty database with phpMyAdmin.',
            'SET NAMES utf8mb4;',
            'SET FOREIGN_KEY_CHECKS = 0;',
        ];
    }

    /*******************************
     * BACKUP FORMAT: FOOTER LINES *
     *******************************/

    /**
     * The lines at the end of the file.
     *
     * @return list<string> (PHPStan strict code check)
     */
    public static function footerLines(): array
    {
        return ['SET FOREIGN_KEY_CHECKS = 1;', self::LAST_LINE];
    }

    /******************************
     * BACKUP FORMAT: TABLE LINES *
     ******************************/

    /**
     * The two lines that start a table: remove the old one, create it again.
     *
     * @return list<string> (PHPStan strict code check)
     */
    public static function tableLines(string $table, string $createStatement): array
    {
        // SHOW CREATE TABLE gives several lines; the file keeps one statement per line.
        $oneLine = (string) preg_replace('/\s*\R\s*/', ' ', trim($createStatement));

        return ['DROP TABLE IF EXISTS `' . $table . '`;', $oneLine . ';'];
    }

    /******************************
     * BACKUP FORMAT: INSERT LINE *
     ******************************/

    /**
     * One row as an INSERT line.
     *
     * @param array<string, mixed> $row  column => value (PHPStan strict code check)
     */
    public static function insertLine(string $table, array $row): string
    {
        $columns = array_map(fn (string $column): string => '`' . $column . '`', array_keys($row));
        $values = array_map(self::literal(...), array_values($row));

        return 'INSERT INTO `' . $table . '` (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ');';
    }

    /**************************
     * BACKUP FORMAT: LITERAL *
     **************************/

    /** One value written as SQL: NULL, a number, 'simple text' or a hex number. */
    public static function literal(mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        $text = is_scalar($value) ? (string) $value : '';
        if ($text === '') {
            return "''";
        }
        // Simple text: letters, digits, spaces and punctuation, but no quote or backslash.
        if (preg_match('/^[\x20-\x26\x28-\x5B\x5D-\x7E]*$/', $text) === 1) {
            return "'" . $text . "'";
        }

        return '0x' . strtoupper(bin2hex($text));
    }

    /***********************************
     * BACKUP FORMAT: READ HEADER LINE *
     ***********************************/

    /**
     * What one header line says, for example ['schema', '16'], or null.
     *
     * @return array{0: string, 1: string}|null (PHPStan strict code check)
     */
    public static function readHeaderLine(string $line): ?array
    {
        if (preg_match('/^-- (format|schema|prefix|written): (.*)$/', rtrim($line), $match) !== 1) {
            return null;
        }

        return [$match[1], $match[2]];
    }

    /***********************************
     * BACKUP FORMAT: READ TABLE START *
     ***********************************/

    /** The table name of a "DROP TABLE IF EXISTS `x`;" line, or null. */
    public static function readTableStart(string $line): ?string
    {
        if (preg_match('/^DROP TABLE IF EXISTS `([A-Za-z0-9_]+)`;$/', rtrim($line), $match) !== 1) {
            return null;
        }

        return $match[1];
    }

    /***********************************
     * BACKUP FORMAT: READ INSERT LINE *
     ***********************************/

    /**
     * An INSERT line read back: the table and the row (column => value), or
     * null when the line is not one of ours.
     *
     * @return array{table: string, row: array<string, string|int|float|null>}|null (PHPStan strict code check)
     */
    public static function readInsertLine(string $line): ?array
    {
        $pattern = '/^INSERT INTO `([A-Za-z0-9_]+)` \(([^)]*)\) VALUES \((.*)\);$/';
        if (preg_match($pattern, rtrim($line), $match) !== 1) {
            return null;
        }

        // The column names: `a`, `b`, `c`
        $columns = [];
        foreach (explode(', ', $match[2]) as $quotedColumn) {
            if (preg_match('/^`([A-Za-z0-9_]+)`$/', $quotedColumn, $columnMatch) !== 1) {
                return null;
            }
            $columns[] = $columnMatch[1];
        }

        $values = self::readValues($match[3]);
        if ($values === null || count($values) !== count($columns)) {
            return null;
        }

        return ['table' => $match[1], 'row' => array_combine($columns, $values)];
    }

    /**************************
     * BACKUP FORMAT: HELPERS *
     **************************/

    /**
     * The values of "1, 'text', NULL, 0x41" read one after the other.
     *
     * @return list<string|int|float|null>|null  null when a value is not in our shape (PHPStan strict code check)
     */
    private static function readValues(string $text): ?array
    {
        $values = [];
        $position = 0;
        $length = strlen($text);
        // One value, then either ", " and the next, or the end. Hex comes
        // before numbers, or the "0" of "0x41" would be read as a number.
        $valuePattern = "/\\GNULL|\\G0x[0-9A-F]+|\\G-?[0-9]+(\\.[0-9]+)?(E[-+]?[0-9]+)?|\\G'[^'\\\\]*'/";
        while ($position < $length) {
            if (preg_match($valuePattern, $text, $match, 0, $position) !== 1) {
                return null;
            }
            $values[] = self::valueOf($match[0]);
            $position += strlen($match[0]);
            if ($position < $length) {
                if (substr($text, $position, 2) !== ', ') {
                    return null;
                }
                $position += 2;
            }
        }

        return $values;
    }

    /** One written value back as PHP: null, a number or text. */
    private static function valueOf(string $literal): string|int|float|null
    {
        if ($literal === 'NULL') {
            return null;
        }
        if ($literal[0] === "'") {
            return substr($literal, 1, -1);
        }
        if (str_starts_with($literal, '0x')) {
            return (string) hex2bin(substr($literal, 2));
        }
        if (preg_match('/^-?[0-9]+$/', $literal) === 1) {
            return (int) $literal;
        }

        return (float) $literal;
    }
}
