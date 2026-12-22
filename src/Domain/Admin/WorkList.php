<?php

/***********************
 * THE ADMIN WORK LIST *
 ***********************/

declare(strict_types=1);

namespace PhpChess\Domain\Admin;

use PhpChess\Domain\Identity\User;
use PhpChess\Domain\System\Archive;
use PhpChess\Domain\System\Backup;
use PhpChess\Domain\System\ErrorReport;
use PhpChess\Infra\Identity\UserRepository;
use PhpChess\Infra\System\AdminMessageRepository;
use PhpChess\Infra\System\AdminTaskRepository;
use PhpChess\Infra\System\ErrorGroupRepository;
use PhpChess\Infra\System\ReminderRepository;
use PhpChess\Infra\System\SettingsRepository;
use PhpChess\Version;

/**
 * The admin work list: what is waiting, by area, with counts and links
 *.
 *
 * The areas, in the order of the page:
 *   safety       is the server safe: warnings, the restore self-test, the update check
 *   backups      when the last backup was made
 *   errors       errors that wait, with what to do
 *   messages     messages from members, members to approve, tournament disputes
 *   tasks        recurring tasks that are due
 *   reminders    tournaments and, later, sessions
 *   performance  archive or ask for more resources
 *   playing      whether the technical admin may play
 *   guide        FAQ, good practice and the admin manual
 *   bugs         bug reports about phpChess itself
 *
 * Lines whose reminder is switched off in the reminder panel still show,
 * but not as waiting, and never in the summary email.
 *
 * Used by AdminInboxController, DashboardController, AdminSummaryJob, Kernel
 * and Services.
 */
final class WorkList
{
    public const array AREAS = ['safety', 'backups', 'errors', 'messages', 'tasks', 'reminders', 'performance', 'playing', 'guide', 'bugs'];

    /** @param list<ReminderSource> $reminderSources (PHPStan strict code check) */
    public function __construct(
        private readonly Backup $backup, // writes and restores backups
        private readonly ErrorReport $errorReport,
        private readonly ErrorGroupRepository $errorGroups, // errors, grouped by kind (error_groups table)
        private readonly AdminMessageRepository $messages, // messages to the admins (admin_messages table)
        private readonly AdminTaskRepository $tasks, // the admins' tasks (admin_tasks table)
        private readonly ReminderRepository $reminderRepository, // which reminders were already sent (reminders_sent table)
        private readonly array $reminderSources,
        private readonly ReminderSwitches $switches, // which reminders are switched on (settings table)
        private readonly UserRepository $users, // finds and changes accounts (users table)
        private readonly Archive $archive, // moves old games out of the live tables
        private readonly SettingsRepository $settings, // reads and writes the site settings (settings table)
    ) {
    }

    /********************
     * WORK LIST: BUILD *
     ********************/

    /**
     * The whole list for one admin, by area.
     *
     * @param list<string> $warnings  the unsafe-state warnings, as language keys (UnsafeStateCheck) (PHPStan strict code check)
     * @return array<string, list<WorkItem>> (PHPStan strict code check)
     */
    public function build(User $admin, int $now, array $warnings): array
    {
        return [
            'safety' => $this->safety($warnings),
            'backups' => $this->backups($now),
            'errors' => $this->errors(),
            'messages' => $this->messagesAndRequests(),
            'tasks' => $this->dueTasks($admin, $now),
            'reminders' => $this->reminders($now),
            'performance' => $this->performance(),
            'playing' => [new WorkItem(self::mayPlay($this->settings) ? 'worklist.playing.on' : 'worklist.playing.off', [], '/admin#playing', 0, false)],
            'guide' => [
                new WorkItem('worklist.guide.faq', [], '/admin/guide/faq', 0, false),
                new WorkItem('worklist.guide.good_practice', [], '/admin/guide/good-practice', 0, false),
                new WorkItem('worklist.guide.manual', [], '/admin/guide/manual', 0, false),
            ],
            // Bug reports come later (the support place is still open).
            'bugs' => [new WorkItem('worklist.bugs.later', [], '/admin/guide/faq#bugs', 0, false)],
        ];
    }

    /****************************
     * WORK LIST: WAITING ITEMS *
     ****************************/

    /**
     * Only the lines that wait, for counts and the summary email.
     *
     * @param array<string, list<WorkItem>> $list (PHPStan strict code check)
     * @return list<WorkItem> (PHPStan strict code check)
     */
    public static function waitingItems(array $list): array
    {
        $waiting = [];
        foreach ($list as $items) {
            foreach ($items as $item) {
                if ($item->isWaiting) {
                    $waiting[] = $item;
                }
            }
        }

        return $waiting;
    }

    /***********************
     * WORK LIST: MAY PLAY *
     ***********************/

    /** True when the technical admin may play; off unless switched on. */
    public static function mayPlay(SettingsRepository $settings): bool
    {
        return $settings->getBool('admin.may_play', false);
    }

    /************************
     * WORK LIST: THE AREAS *
     ************************/

    /**
     * @param list<string> $warnings (PHPStan strict code check)
     * @return list<WorkItem> (PHPStan strict code check)
     */
    private function safety(array $warnings): array
    {
        $items = [];
        foreach ($warnings as $warning) {
            // A warning is a language key itself (admin.warning.*).
            $items[] = new WorkItem($warning, [], '/admin', 1, true);
        }
        $selfTest = $this->backup->selfTestResult();
        if (str_starts_with($selfTest, 'failed')) {
            $items[] = new WorkItem('worklist.safety.selftest_failed', ['result' => $selfTest], '/admin/backup', 1, true, null, 'worklist.safety.selftest_advice');
        }
        // The update check comes later; this line is its place.
        $items[] = new WorkItem('worklist.safety.version', ['version' => Version::CURRENT], '/admin/guide/manual#updates', 0, false);

        return $items;
    }

    /** @return list<WorkItem> (PHPStan strict code check) */
    private function backups(int $now): array
    {
        $lastAt = $this->backup->lastBackupAt();
        $text = $lastAt === 0 ? 'worklist.backups.never' : 'worklist.backups.last';
        $values = ['date' => $lastAt === 0 ? '' : gmdate('Y-m-d', $lastAt), 'days' => $this->backup->remindDays()];
        $isWaiting = $this->switches->isOn('backup') && $this->backup->isDue($now);
        $waitingSince = $isWaiting && $lastAt > 0 ? $lastAt : null;

        return [new WorkItem($text, $values, '/admin/backup', $isWaiting ? 1 : 0, $isWaiting, $waitingSince)];
    }

    /** @return list<WorkItem> (PHPStan strict code check) */
    private function errors(): array
    {
        $this->errorReport->readNewLines();
        $count = $this->errorGroups->countWaiting();
        $isWaiting = $count > 0 && $this->switches->isOn('errors');

        return [new WorkItem(
            $count > 0 ? 'worklist.errors.waiting' : 'worklist.errors.none',
            ['count' => $count],
            '/admin/errors',
            $count,
            $isWaiting,
            $isWaiting ? $this->errorGroups->oldestWaitingAt() : null,
        )];
    }

    /** @return list<WorkItem> (PHPStan strict code check) */
    private function messagesAndRequests(): array
    {
        $items = [];
        $unread = $this->messages->countUnread();
        $isWaiting = $unread > 0 && $this->switches->isOn('messages');
        $items[] = new WorkItem(
            $unread > 0 ? 'worklist.messages.unread' : 'worklist.messages.none',
            ['count' => $unread],
            '/admin/messages',
            $unread,
            $isWaiting,
            $isWaiting ? $this->messages->oldestUnreadAt() : null,
        );
        $pending = count($this->users->listForAdmin('', User::STATE_PENDING, 500));
        if ($pending > 0) {
            $items[] = new WorkItem('worklist.messages.pending_members', ['count' => $pending], '/admin/users?state=pending', $pending, true);
        }
        $disputes = $this->reminderRepository->countOpenDisputes();
        if ($disputes > 0) {
            $items[] = new WorkItem('worklist.messages.disputes', ['count' => $disputes], '/admin/tournaments', $disputes, true);
        }

        return $items;
    }

    /** @return list<WorkItem> (PHPStan strict code check) */
    private function dueTasks(User $admin, int $now): array
    {
        $items = [];
        $isOn = $this->switches->isOn('tasks');
        // An admin may also do the teacher's work (Access::TEACHERS), so both lists show.
        foreach ([AdminTaskRepository::ROLE_ADMIN, AdminTaskRepository::ROLE_TEACHER] as $role) {
            foreach ($this->tasks->listFor($role, $admin->id) as $task) {
                if ($task['due_at'] > $now) {
                    continue;
                }
                $items[] = new WorkItem(
                    'worklist.tasks.due',
                    ['task' => self::taskTitleKey($task), 'date' => gmdate('Y-m-d', $task['due_at'])],
                    '/admin/tasks',
                    1,
                    $isOn,
                    $isOn ? $task['due_at'] : null,
                );
            }
        }

        return $items;
    }

    /** @return list<WorkItem> (PHPStan strict code check) */
    private function reminders(int $now): array
    {
        $items = [];
        foreach ($this->reminderSources as $source) {
            if (!$this->switches->isOn($source->switchName())) {
                continue;
            }
            foreach ($source->remindersAt($now) as $reminder) {
                $items[] = new WorkItem($reminder->languageKey, $reminder->values, $reminder->link, 1, true, $reminder->dueAt);
            }
        }

        return $items;
    }

    /** @return list<WorkItem> (PHPStan strict code check) */
    private function performance(): array
    {
        if ($this->archive->isSuggested()) {
            return [new WorkItem('worklist.performance.slow', [], '/admin/archive', 1, true, null, 'worklist.performance.advice')];
        }

        return [new WorkItem('worklist.performance.fine', [], '/admin/archive', 0, false)];
    }

    /*****************************
     * WORK LIST: TASK TITLE KEY *
     *****************************/

    /**
     * The text of a task: a built-in task's language key, or the own title
     * marked with "=" in front, so the template shows it as it is.
     *
     * @param array{code: string, title: string} $task (PHPStan strict code check)
     */
    public static function taskTitleKey(array $task): string
    {
        return $task['code'] !== '' ? 'tasks.builtin.' . $task['code'] : '=' . $task['title'];
    }
}
