<?php

/******************************
 * THE ADMIN WORK LIST (TEST) *
 ******************************/

declare(strict_types=1);

namespace PhpChess\Tests\Admin;

use PhpChess\Domain\Admin\ReminderSwitches;
use PhpChess\Domain\Admin\TournamentReminderSource;
use PhpChess\Domain\Admin\WorkList;
use PhpChess\Domain\Identity\User;
use PhpChess\Domain\Language\Translator;
use PhpChess\Domain\ActionRefused;
use PhpChess\Domain\System\Archive;
use PhpChess\Domain\System\Backup;
use PhpChess\Http\Response;
use PhpChess\Http\UploadedFile;
use PhpChess\Infra\Jobs\AdminSummaryJob;
use PhpChess\Infra\System\AdminMessageRepository;
use PhpChess\Infra\System\AdminTaskRepository;
use PhpChess\Infra\System\ArchiveRepository;
use PhpChess\Infra\System\BackupRepository;
use PhpChess\Infra\System\ErrorGroupRepository;
use PhpChess\Infra\System\ReminderRepository;
use PhpChess\Kernel\PlayParts;
use PhpChess\Kernel\Services;
use PhpChess\Tests\Support\InstalledSite;
use PHPUnit\Framework\TestCase;

/**
 * The admin work list: backup and restore, the restore
 * self-test, the "technical admin may play" switch, messages to the admins
 * and their daily summary, errors grouped with handled / ignore, a
 * teacher's own tasks, tournament reminders and archived games (view only).
 */
final class WorkListTest extends TestCase
{
    private InstalledSite $site;

    protected function setUp(): void
    {
        $this->site = new InstalledSite($this);
        $this->site->createUser('anna');
        $this->site->createUser('ben');
    }

    protected function tearDown(): void
    {
        if (isset($this->site)) {
            $this->site->remove();
        }
    }

    // --- Backups ---

    public function testABackupIsDownloadedAndReadBackIn(): void
    {
        $admin = $this->site->loggedInBrowser(InstalledSite::ADMIN_NAME, true);
        $admin->get('/admin/backup');

        // A wrong password gets no backup.
        $refused = $admin->post('/admin/backup/download', ['password' => 'wrong']);
        self::assertNull($refused->streamer);

        $admin->get('/admin/backup');
        $download = $admin->post('/admin/backup/download', ['password' => InstalledSite::PASSWORD]);
        self::assertSame('application/gzip', $download->header('Content-Type'));
        $file = $this->site->folder->path . '/backup.sql.gz';
        file_put_contents($file, self::streamed($download));
        $sql = (string) gzdecode((string) file_get_contents($file));
        self::assertStringStartsWith('-- phpChess database backup', $sql);
        self::assertStringEndsWith("-- end of backup\n", $sql);
        self::assertGreaterThan(0, $this->site->settings()->getInt('backup.last_at'), 'The work list knows when the last backup was made.');

        // Change something, then read the backup back in: the change is gone.
        $annaId = $this->userId('anna');
        $this->site->users()->rename($annaId, 'changed');
        $admin->get('/admin/backup');
        $admin->postWithFiles('/admin/backup/restore', ['password' => InstalledSite::PASSWORD], ['backup' => new UploadedFile($file, (int) filesize($file))]);
        self::assertSame('changed', $this->site->users()->findById($annaId)?->username, 'Without the tick nothing is replaced.');

        $admin->get('/admin/backup');
        $admin->postWithFiles('/admin/backup/restore', ['password' => InstalledSite::PASSWORD, 'replace_everything' => 'yes'], ['backup' => new UploadedFile($file, (int) filesize($file))]);
        self::assertSame('anna', $this->site->users()->findById($annaId)->username);
    }

    public function testACutOffBackupChangesNothing(): void
    {
        $backup = $this->backup();
        $lines = iterator_to_array($backup->writeLines(time()), false);
        array_pop($lines); // The "-- end of backup" line is missing.
        $annaId = $this->userId('anna');
        $this->site->users()->rename($annaId, 'changed');

        try {
            $backup->restoreLines(fn (): array => $lines);
            self::fail('A cut-off backup must be refused.');
        } catch (ActionRefused $refusal) {
            self::assertSame('backup.incomplete', $refusal->languageKey);
        }
        self::assertSame('changed', $this->site->users()->findById($annaId)?->username);
    }

    public function testTheRestoreSelfTestPassesAndLeavesNoTable(): void
    {
        $backup = $this->backup();

        self::assertSame('', $backup->selfTest(time()));
        self::assertSame('passed', $this->site->settings()->getString('backup.selftest_result'));
        self::assertNull($this->site->database->fetchValue('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$this->site->database->table('backup_selftest')]));
    }

    // --- Playing ---

    public function testTheTechnicalAdminPlaysOnlyWhenSwitchedOn(): void
    {
        $admin = $this->site->loggedInBrowser(InstalledSite::ADMIN_NAME, true);
        $admin->get('/play');
        self::assertSame(403, $admin->post('/challenges', ['colour' => 'random', 'days_per_move' => '3'])->status);

        $admin->get('/admin');
        $admin->post('/admin/playing', ['may_play' => '1']);
        $admin->get('/play');
        self::assertNotSame(403, $admin->post('/challenges', ['colour' => 'random', 'days_per_move' => '3'])->status);

        // Players are never stopped.
        $anna = $this->site->loggedInBrowser('anna');
        $anna->get('/play');
        self::assertNotSame(403, $anna->post('/challenges', ['colour' => 'random', 'days_per_move' => '3'])->status);
    }

    // --- Messages to the admins ---

    public function testAMemberWritesAndTheAdminsGetOneSummaryADay(): void
    {
        $anna = $this->site->loggedInBrowser('anna');
        $anna->submit('/contact-admin', '/contact-admin', ['subject' => 'Hello', 'body' => 'A question']);

        $admin = $this->site->loggedInBrowser(InstalledSite::ADMIN_NAME, true);
        self::assertStringContainsString('1 unread messages from members', $admin->get('/admin')->body);
        self::assertStringContainsString('A question', $admin->get('/admin/messages')->body);

        $now = time();
        $this->summaryJob($now)->run();
        $mails = count($this->site->mailer->sent);
        self::assertGreaterThan(0, $mails);
        $anna->submit('/contact-admin', '/contact-admin', ['subject' => 'Again', 'body' => 'Another one']);
        $this->summaryJob($now + 3600)->run();
        self::assertCount($mails, $this->site->mailer->sent, 'At most one summary email a day.');
    }

    // --- Errors ---

    public function testErrorsAreGroupedAndCanBeHandledOrIgnored(): void
    {
        $log = $this->site->folder->path . '/storage/logs/errors.log';
        file_put_contents($log, "[2026-11-30 10:00:00] RuntimeException: game 12 not found in /x/src/A.php:5\n#0 {main}\n"
            . "[2026-11-30 11:00:00] RuntimeException: game 13 not found in /x/src/A.php:5\n#0 {main}\n");
        $groups = new ErrorGroupRepository($this->site->database);

        $admin = $this->site->loggedInBrowser(InstalledSite::ADMIN_NAME, true);
        $page = $admin->get('/admin/errors')->body;
        self::assertStringContainsString('2 times', $page);
        self::assertStringContainsString('What to do:', $page);
        self::assertSame(1, $groups->countWaiting());

        $groupId = $groups->list()[0]['id'];
        $admin->post("/admin/errors/{$groupId}/handled");
        self::assertSame(0, $groups->countWaiting());

        // It happens again (after "handled", so dated from today, not a fixed day): it waits again.
        $later = gmdate('Y-m-d H:i:s', time() + 86_400);
        file_put_contents($log, "[{$later}] RuntimeException: game 14 not found in /x/src/A.php:5\n", FILE_APPEND);
        $admin->get('/admin/errors');
        self::assertSame(1, $groups->countWaiting());

        $admin->post("/admin/errors/{$groupId}/ignore", ['ignore' => '1']);
        self::assertSame(0, $groups->countWaiting());
    }

    // --- Tasks ---

    public function testATeacherTicksOffOnlyTheirOwnTasks(): void
    {
        $tinaId = $this->site->createUser('tina', User::ROLE_TEACHER);
        $this->site->createUser('tom', User::ROLE_TEACHER);
        $tasks = new AdminTaskRepository($this->site->database);

        $tina = $this->site->loggedInBrowser('tina');
        $tina->submit('/tasks', '/tasks', ['title' => 'Plan the club evening', 'interval_days' => '14']);
        $task = $tasks->listFor(AdminTaskRepository::ROLE_TEACHER, $tinaId)[0];

        $tom = $this->site->loggedInBrowser('tom');
        $tom->get('/tasks');
        $tom->post('/tasks/' . $task['id'] . '/done');
        self::assertNull($tasks->listFor(AdminTaskRepository::ROLE_TEACHER, $tinaId)[0]['done_at']);

        $tina->get('/tasks');
        $tina->post('/tasks/' . $task['id'] . '/done');
        self::assertNotNull($tasks->listFor(AdminTaskRepository::ROLE_TEACHER, $tinaId)[0]['done_at']);

        self::assertSame(403, $this->site->loggedInBrowser('anna')->get('/tasks')->status, 'Players have no tasks page.');
    }

    public function testBuiltInTasksAreDueOnTheWorkList(): void
    {
        $admin = $this->site->loggedInBrowser(InstalledSite::ADMIN_NAME, true);

        self::assertStringContainsString('Weekly chat review', $admin->get('/admin')->body);
    }

    // --- Reminders ---

    public function testOrganisersAreRemindedTheDayBeforeATournamentStarts(): void
    {
        $now = time();
        $annaId = $this->userId('anna');
        $this->site->database->run(
            'INSERT INTO ' . $this->site->database->table('tournaments') . " (name, description, format, created_by, created_at, starts_at) VALUES ('Autumn cup', '', 'swiss', ?, ?, ?)",
            [$annaId, gmdate('Y-m-d H:i:s', $now), gmdate('Y-m-d H:i:s', $now + 20 * 3600)],
        );

        $reminders = (new TournamentReminderSource(new ReminderRepository($this->site->database)))->remindersAt($now);
        self::assertCount(1, $reminders);
        self::assertSame([$annaId], $reminders[0]->recipientIds);

        $this->summaryJob($now)->run();
        $toAnna = array_filter($this->site->mailer->sent, fn ($mail): bool => $mail->toName === 'anna');
        self::assertCount(1, $toAnna);
        $this->summaryJob($now + 3600)->run();
        self::assertCount(1, array_filter($this->site->mailer->sent, fn ($mail): bool => $mail->toName === 'anna'), 'Each reminder goes out once.');
    }

    // --- Archived games, view only ---

    public function testPlayersSeeTheirArchivedGamesOthersDoNot(): void
    {
        $play = new PlayParts($this->site->database, $this->site->settings());
        $old = strtotime('2025-03-01 12:00:00 UTC');
        $gameId = $play->games()->start($this->userId('anna'), $this->userId('ben'), 3, true, '', $old);
        $play->games()->move($gameId, $this->userId('anna'), 0, 'e2e4', $old);
        $play->gameEndings()->resign($gameId, $this->userId('ben'), $old);
        $archive = new Archive(new ArchiveRepository($this->site->database), $this->site->settings(), $this->site->folder->path . '/storage/archives');
        $archive->write('2026-01-01', time());
        $archive->remove('2026-01-01');

        $anna = $this->site->loggedInBrowser('anna');
        self::assertStringContainsString('/archived-games/' . $gameId, $anna->get('/archived-games')->body);
        $game = $anna->get('/archived-games/' . $gameId)->body;
        self::assertStringContainsString('1. e4', $game);
        self::assertStringNotContainsString('/games/' . $gameId, $game, 'View only: no link to a playable game.');

        $this->site->createUser('carl');
        self::assertSame(303, $this->site->loggedInBrowser('carl')->get('/archived-games/' . $gameId)->status);
    }

    // --- Helpers ---

    /** What a streamed download prints. */
    private static function streamed(Response $response): string
    {
        self::assertNotNull($response->streamer);
        ob_start();
        ($response->streamer)();

        return (string) ob_get_clean();
    }

    private function summaryJob(int $now): AdminSummaryJob
    {
        $database = $this->site->database;
        $settings = $this->site->settings();

        return new AdminSummaryJob(
            Services::reminderSourcesFor(new ReminderRepository($database)),
            fn (): WorkList => Services::workListFor($database, $settings, $this->site->folder->path),
            new ReminderSwitches($settings),
            new ReminderRepository($database),
            new AdminMessageRepository($database),
            new AdminTaskRepository($database),
            $this->site->users(),
            $this->site->mailer,
            new Translator($this->site->folder->path . '/lang', 'en'),
            $settings,
            $now,
        );
    }

    private function backup(): Backup
    {
        return new Backup(new BackupRepository($this->site->database), $this->site->settings());
    }

    private function userId(string $username): int
    {
        return (int) $this->site->users()->findByUsernameOrEmail($username)?->id;
    }
}
