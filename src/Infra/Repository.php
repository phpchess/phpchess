<?php

/**************************************
 * THE BASE CLASS OF EVERY REPOSITORY *
 **************************************/

declare(strict_types=1);

namespace PhpChess\Infra;

/**
 * The base class of every repository.
 *
 * A repository is the one place where a module's tables are read and written.
 * Services call repository methods with plain values ("find the setting
 * called X"); the SQL stays here, always as prepared statements with
 * parameters. Each repository names the tables it owns.
 *
 * Used in many places, among them BuddyRepository, GameChatRepository and
 * MessageRepository.
 */
abstract class Repository
{
    public function __construct(
        protected readonly Database $database // the database connection
    ) {
    }

    /***********************
     * REPOSITORY: HELPERS *
     ***********************/

    /** The full name of one of this module's tables, with the install's prefix. */
    protected function table(string $name): string
    {
        return $this->database->table($name);
    }

    /** The current time in UTC with milliseconds, as the database stores it. */
    protected function now(): string
    {
        return gmdate('Y-m-d H:i:s') . sprintf('.%03d', (int) (microtime(true) * 1000) % 1000);
    }

    /** A Unix time (seconds, UTC) as the database stores it, for times the service decides. */
    protected static function dateTime(int $timestamp): string
    {
        return gmdate('Y-m-d H:i:s.000', $timestamp);
    }

    /** A database time back as Unix seconds (UTC), or null for NULL. */
    protected static function timestampOrNull(mixed $value): ?int
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        $timestamp = strtotime($value . ' UTC');

        return $timestamp === false ? null : $timestamp;
    }

    /** A scalar database value as text ('' for NULL). */
    protected static function textOf(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /** A scalar database value as a whole number (0 for NULL). */
    protected static function intOf(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /** A database value as a whole number, or null for NULL. */
    protected static function intOrNull(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
