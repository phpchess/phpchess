<?php

declare(strict_types=1);

namespace PhpChess\Http\Web\Admin;

use PhpChess\Domain\Admin\ReminderSwitches;
use PhpChess\Domain\Admin\WorkList;
use PhpChess\Domain\System\ErrorAdvice;
use PhpChess\Http\Request;
use PhpChess\Http\Response;
use PhpChess\Infra\System\AdminTaskRepository;
use PhpChess\Kernel\Services;

/**
 * The work list's own pages (Admin-1): errors, messages, tasks and reminders.
 *
 * Addresses (Routes.php), admins only:
 *   GET  /admin/errors                  the error groups, with what to do (A172, Admin-3)
 *   POST /admin/errors/{id}/handled     hide a group until it happens again
 *   POST /admin/errors/{id}/ignore      never show it as waiting (ignore=1) or undo (ignore=0)
 *   GET  /admin/messages                messages from members (A174)
 *   POST /admin/messages/{id}/read      mark one as read
 *   GET  /admin/tasks                   recurring tasks and the reminder panel (A167, A175)
 *   POST /admin/tasks                   add an own task
 *   POST /admin/tasks/{id}/done         tick a task off
 *   POST /admin/tasks/{id}/delete       remove an own task
 *   POST /admin/reminders               save the reminder panel
 */
final class AdminInboxController
{
    public function __construct(
        private readonly Services $services,
        private readonly AdminPages $pages,
    ) {
    }

    // --- Errors (A172) ---

    public function errors(Request $request): Response
    {
        $this->services->errorReport()->readNewLines();
        $groups = [];
        foreach ($this->services->errorGroups()->list() as $group) {
            $group['advice_key'] = ErrorAdvice::languageKeyFor($group['kind'], $group['message']);
            $groups[] = $group;
        }

        return $this->pages->render($request, 'admin/errors', 'admin.errors.title', ['groups' => $groups]);
    }

    /** @param array<string, string> $parts */
    public function markHandled(Request $request, array $parts): Response
    {
        $this->services->errorGroups()->markHandled((int) $parts['id'], $this->services->now);

        return $this->pages->redirect($request, '/admin/errors', 'success', 'errors.marked_handled');
    }

    /** @param array<string, string> $parts */
    public function ignore(Request $request, array $parts): Response
    {
        $ignore = $request->formValue('ignore') === '1';
        $this->services->errorGroups()->setIgnored((int) $parts['id'], $ignore);
        $this->pages->audit($request, 'errors.ignore', 'Error group ' . (int) $parts['id'] . ($ignore ? ' ignored' : ' shown again'));

        return $this->pages->redirect($request, '/admin/errors', 'success', $ignore ? 'errors.ignored' : 'errors.not_ignored');
    }

    // --- Messages from members (A174) ---

    public function messages(Request $request): Response
    {
        return $this->pages->render($request, 'admin/messages', 'admin.messages.title', [
            'messages' => $this->services->adminMessages()->list(),
        ]);
    }

    /** @param array<string, string> $parts */
    public function markRead(Request $request, array $parts): Response
    {
        $this->services->adminMessages()->markRead((int) $parts['id'], $this->services->now);

        return Response::redirect($request->basePath . '/admin/messages');
    }

    // --- Tasks and the reminder panel (A167, A175) ---

    public function tasks(Request $request): Response
    {
        $admin = $this->pages->admin();
        $switches = $this->services->reminderSwitches();
        $tasks = [];
        foreach ([AdminTaskRepository::ROLE_ADMIN, AdminTaskRepository::ROLE_TEACHER] as $role) {
            foreach ($this->services->adminTasks()->listFor($role, $admin->id) as $task) {
                $task['title_key'] = WorkList::taskTitleKey($task);
                $tasks[] = $task;
            }
        }
        $switchStates = [];
        foreach (ReminderSwitches::NAMES as $name) {
            $switchStates[$name] = $switches->isOn($name);
        }

        return $this->pages->render($request, 'admin/tasks', 'admin.tasks.title', [
            'tasks' => $tasks,
            'switchStates' => $switchStates,
            'summaryOn' => $switches->isSummaryOn(),
            'summaryDays' => $switches->summaryDays(),
            'backupRemindDays' => $this->services->backup()->remindDays(),
        ]);
    }

    public function createTask(Request $request): Response
    {
        $title = trim($request->formValue('title'));
        $intervalDays = (int) $request->formValue('interval_days');
        if ($title === '' || $intervalDays < 1 || $intervalDays > 365) {
            return $this->pages->redirect($request, '/admin/tasks', 'error', 'tasks.check_input');
        }
        // An admin's own task: for the whole admin team (owner NULL), as admins share the work.
        $this->services->adminTasks()->create(AdminTaskRepository::ROLE_ADMIN, null, $title, $intervalDays, $this->services->now + $intervalDays * 86400);

        return $this->pages->redirect($request, '/admin/tasks', 'success', 'tasks.added');
    }

    /** @param array<string, string> $parts */
    public function tickOff(Request $request, array $parts): Response
    {
        $task = $this->services->adminTasks()->find((int) $parts['id']);
        if ($task !== null) {
            $this->services->adminTasks()->tickOff($task['id'], $this->services->now, $task['interval_days']);
        }

        return $this->pages->redirect($request, '/admin/tasks', 'success', 'tasks.ticked_off');
    }

    /** @param array<string, string> $parts */
    public function deleteTask(Request $request, array $parts): Response
    {
        $this->services->adminTasks()->deleteOwn((int) $parts['id']);

        return $this->pages->redirect($request, '/admin/tasks', 'success', 'tasks.deleted');
    }

    public function saveReminders(Request $request): Response
    {
        $choices = [];
        foreach (ReminderSwitches::NAMES as $name) {
            $choices[$name] = $request->formValue('reminder_' . $name) === '1';
        }
        $this->services->reminderSwitches()->save(
            $choices,
            $request->formValue('summary_on') === '1',
            (int) $request->formValue('summary_days'),
        );
        $backupDays = (int) $request->formValue('backup_remind_days');
        $this->services->settings()->set('backup.remind_days', max(1, min(365, $backupDays)));
        $this->pages->audit($request, 'reminders.save', 'Reminder panel saved.');

        return $this->pages->redirect($request, '/admin/tasks', 'success', 'reminders.saved');
    }
}
