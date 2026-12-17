<?php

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
 * (A160, A165, BUILD_PLAN.md Admin-1).
 *
 * The areas, in the order of the page:
 *   safety       is the server safe: warnings, the restore self-test, the update check (Core-7)
 *   backups      when the last backup was made (A170, A171)
 *   errors       errors that wait, with what to do (A172, Admin-3)
 *   messages     messages from members, members to approve, tournament disputes (A174, A160)
 *   tasks        recurring tasks that are due (A167, A175)
 *   reminders    tournaments and, from Tutor-11, sessions (A176)
 *   performance  archive or ask for more resources (A42, A43)
 *   playing      whether the technical admin may play (A166)
 *   guide        FAQ, good practice and the admin manual (A173)
 *   bugs         bug reports about phpChess itself (Admin-2)
 *
 * Lines whose reminder is switched off in the reminder panel still show,
 * but not as waiting, and never in the summary email.
 */
final class WorkList
{
    public const array AREAS = ['safety', 'backups', 'errors', 'messages', 'tasks', 'reminders', 'performance', 'playing', 'guide', 'bugs'];

    /** @param list<ReminderSource> $reminderSources */
    public function __construct(
        private readonly Backup $backup,
        private readonly ErrorReport $errorReport,
        private readonly ErrorGroupRepository $errorGroups,
        private readonly AdminMessageRepository $messages,
        private readonly AdminTaskRepository $tasks,
        private readonly ReminderRepository $reminderRepository,
        private readonly array $reminderSources,
        private readonly ReminderSwitches $switches,
        private readonly UserRepository $users,
        private readonly Archive $archive,
        private readonly SettingsRepository $settings,
    ) {
    }

    /**
     * The whole list for one admin, by area.
     *
     * @param list<string> $warnings  the unsafe-state warnings, as language keys (UnsafeStateCheck)
     * @return array<string, list<WorkItem>>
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
            // Bug reports come with Admin-2 (the support place is still open, A159).
            'bugs' => [new WorkItem('worklist.bugs.later', [], '/admin/guide/faq#bugs', 0, false)],
        ];
    }

    /**
     * Only the lines that wait, for counts and the summary email.
     *
     * @param array<string, list<WorkItem>> $list
     * @return list<WorkItem>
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

    /** True when the technical admin may play (A166); off unless switched on. */
    public static function mayPlay(SettingsRepository $settings): bool
    {
        return $settings->getBool('admin.may_play', false);
    }

    // --- The areas ---

    /**
     * @param list<string> $warnings
     * @return list<WorkItem>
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
        // The update check comes with Core-7; this line is its place.
        $items[] = new WorkItem('worklist.safety.version', ['version' => Version::CURRENT], '/admin/guide/manual#updates', 0, false);

        return $items;
    }

    /** @return list<WorkItem> */
    private function backups(int $now): array
    {
        $lastAt = $this->backup->lastBackupAt();
        $text = $lastAt === 0 ? 'worklist.backups.never' : 'worklist.backups.last';
        $values = ['date' => $lastAt === 0 ? '' : gmdate('Y-m-d', $lastAt), 'days' => $this->backup->remindDays()];
        $isWaiting = $this->switches->isOn('backup') && $this->backup->isDue($now);
        $waitingSince = $isWaiting && $lastAt > 0 ? $lastAt : null;

        return [new WorkItem($text, $values, '/admin/backup', $isWaiting ? 1 : 0, $isWaiting, $waitingSince)];
    }

    /** @return list<WorkItem> */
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

    /** @return list<WorkItem> */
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

    /** @return list<WorkItem> */
    private function dueTasks(User $admin, int $now): array
    {
        $items = [];
        $isOn = $this->switches->isOn('tasks');
        // An admin may also do the teacher's work (Access::TEACHERS), so both lists show (A175).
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

    /** @return list<WorkItem> */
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

    /** @return list<WorkItem> */
    private function performance(): array
    {
        if ($this->archive->isSuggested()) {
            return [new WorkItem('worklist.performance.slow', [], '/admin/archive', 1, true, null, 'worklist.performance.advice')];
        }

        return [new WorkItem('worklist.performance.fine', [], '/admin/archive', 0, false)];
    }

    /**
     * The text of a task: a built-in task's language key, or the own title
     * marked with "=" in front, so the template shows it as it is.
     *
     * @param array{code: string, title: string} $task
     */
    public static function taskTitleKey(array $task): string
    {
        return $task['code'] !== '' ? 'tasks.builtin.' . $task['code'] : '=' . $task['title'];
    }
}
