<?php

/********************************************************************
 * THE BACKUP FILE'S LINES AND THE ERROR ADVICE, WITHOUT A DATABASE *
 ********************************************************************/

declare(strict_types=1);

namespace PhpChess\Tests\Admin;

use PhpChess\Domain\System\BackupFormat;
use PhpChess\Domain\System\ErrorAdvice;
use PhpChess\Domain\System\ErrorReport;
use PHPUnit\Framework\TestCase;

/**
 * The backup file's lines and the error advice, without
 * a database: every value written comes back the same, and lines that are
 * not in phpChess's own shape are refused.
 */
final class BackupFormatTest extends TestCase
{
    public function testEveryKindOfValueComesBackTheSame(): void
    {
        $row = [
            'id' => 7,
            'plain' => 'anna',
            'empty' => '',
            'nothing' => null,
            'quote' => "it's",
            'backslash' => 'a\\b',
            'lines' => "one\ntwo\r\n",
            'unicode' => 'Ümlaut ♞ 象棋',
            'negative' => -3,
            'decimal' => '12.50',
            'sql' => "'); DROP TABLE users; --",
        ];
        $line = BackupFormat::insertLine('phpc_test', $row);

        self::assertStringNotContainsString("\n", $line, 'One row is one line.');
        $read = BackupFormat::readInsertLine($line);
        self::assertNotNull($read);
        self::assertSame('phpc_test', $read['table']);
        foreach ($row as $column => $value) {
            self::assertSame($value === null ? null : (string) $value, $read['row'][$column] === null ? null : (string) $read['row'][$column], $column);
        }
    }

    public function testLinesNotInOurShapeAreRefused(): void
    {
        self::assertNull(BackupFormat::readInsertLine("INSERT INTO `t` (`a`) VALUES ('x'); DROP TABLE `t`;"));
        self::assertNull(BackupFormat::readInsertLine("INSERT INTO `t` (`a`) VALUES ('it''s');"));
        self::assertNull(BackupFormat::readInsertLine('INSERT INTO `t` (`a`, `b`) VALUES (1);'));
        self::assertNull(BackupFormat::readInsertLine('INSERT INTO `t` (`a`) VALUES (SLEEP(5));'));
        self::assertNull(BackupFormat::readInsertLine('DELETE FROM `t`;'));
        self::assertSame('phpc_users', BackupFormat::readTableStart('DROP TABLE IF EXISTS `phpc_users`;'));
        self::assertNull(BackupFormat::readTableStart('DROP TABLE `phpc_users`;'));
    }

    public function testTheCreateStatementBecomesOneLine(): void
    {
        $lines = BackupFormat::tableLines('phpc_t', "CREATE TABLE `phpc_t` (\n  `id` int NOT NULL\n)");

        self::assertSame(['DROP TABLE IF EXISTS `phpc_t`;', 'CREATE TABLE `phpc_t` ( `id` int NOT NULL );'], $lines);
    }

    public function testErrorsGetPlainAdviceAndRepeatsShareAGroup(): void
    {
        self::assertSame('database_down', ErrorAdvice::nameFor('PDOException', 'SQLSTATE[HY000] [2002] Connection refused'));
        self::assertSame('folder_rights', ErrorAdvice::nameFor('ErrorException', 'file_put_contents(x): Failed to open stream: Permission denied'));
        self::assertSame('unknown', ErrorAdvice::nameFor('LogicException', 'Something odd'));
        self::assertSame(ErrorReport::fingerprint('E', 'game 12 not found'), ErrorReport::fingerprint('E', 'game 13 not found'));
        self::assertNotSame(ErrorReport::fingerprint('E', 'game 12 not found'), ErrorReport::fingerprint('E', 'user 12 not found'));
    }
}
