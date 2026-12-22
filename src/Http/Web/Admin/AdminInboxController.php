<?php

/*****************************
 * THE WORK LIST'S OWN PAGES *
 *****************************/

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
 * The work list's own pages: errors, messages, tasks and reminders.
 *
 * Addresses (Routes.php), admins only:
 *   GET  /admin/errors                  the error groups, with what to do
 *   POST /admin/errors/{id}/handled     hide a group until it happens again
 *   POST /admin/errors/{id}/ignore      never show it as waiting (ignore=1) or undo (ignore=0)
 *   GET  /admin/messages                messages from members
 *   POST /admin/messages/{id}/read      mark one as read
 *   GET  /admin/tasks                   recurring tasks and the reminder panel
 *   POST /admin/tasks                   add an own task
 *   POST /admin/tasks/{id}/done         tick a task off
 *   POST /admin/tasks/{id}/delete       remove an own task
 *   POST /admin/reminders               save the reminder panel
 *
 * Called by the router.
 */
final class AdminInboxController
{
    public function __construct(
        private readonly Services $services, // every service of the site, built on first use
        private readonly AdminPages $pages, // the logged-in admin, texts and the frame of admin pages
    ) {
    }

    /**********************************
     * ADMIN INBOX CONTROLLER: ERRORS *
     **********************************/

    /** Answers GET /admin/errors. */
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

    /****************************************
     * ADMIN INBOX CONTROLLER: MARK HANDLED *
     ****************************************/

    /**
     * Answers POST /admin/errors/{id}/handled.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function markHandled(Request $request, array $parts): Response
    {
        $this->services->errorGroups()->markHandled((int) $parts['id'], $this->services->now);

        return $this->pages->redirect($request, '/admin/errors', 'success', 'errors.marked_handled');
    }

    /**********************************
     * ADMIN INBOX CONTROLLER: IGNORE *
     **********************************/

    /**
     * Answers POST /admin/errors/{id}/ignore.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function ignore(Request $request, array $parts): Response
    {
        $ignore = $request->formValue('ignore') === '1';
        $this->services->errorGroups()->setIgnored((int) $parts['id'], $ignore);
        $this->pages->audit($request, 'errors.ignore', 'Error group ' . (int) $parts['id'] . ($ignore ? ' ignored' : ' shown again'));

        return $this->pages->redirect($request, '/admin/errors', 'success', $ignore ? 'errors.ignored' : 'errors.not_ignored');
    }

    /************************************
     * ADMIN INBOX CONTROLLER: MESSAGES *
     ************************************/

    /** Answers GET /admin/messages. */
    public function messages(Request $request): Response
    {
        return $this->pages->render($request, 'admin/messages', 'admin.messages.title', [
            'messages' => $this->services->adminMessages()->list(),
        ]);
    }

    /*************************************
     * ADMIN INBOX CONTROLLER: MARK READ *
     *************************************/

    /**
     * Answers POST /admin/messages/{id}/read.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function markRead(Request $request, array $parts): Response
    {
        $this->services->adminMessages()->markRead((int) $parts['id'], $this->services->now);

        return Response::redirect($request->basePath . '/admin/messages');
    }

    /*********************************
     * ADMIN INBOX CONTROLLER: TASKS *
     *********************************/

    /** Answers GET /admin/tasks. */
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

    /***************************************
     * ADMIN INBOX CONTROLLER: CREATE TASK *
     ***************************************/

    /** Answers POST /admin/tasks. */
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

    /************************************
     * ADMIN INBOX CONTROLLER: TICK OFF *
     ************************************/

    /**
     * Answers POST /admin/tasks/{id}/done.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function tickOff(Request $request, array $parts): Response
    {
        $task = $this->services->adminTasks()->find((int) $parts['id']);
        if ($task !== null) {
            $this->services->adminTasks()->tickOff($task['id'], $this->services->now, $task['interval_days']);
        }

        return $this->pages->redirect($request, '/admin/tasks', 'success', 'tasks.ticked_off');
    }

    /***************************************
     * ADMIN INBOX CONTROLLER: DELETE TASK *
     ***************************************/

    /**
     * Answers POST /admin/tasks/{id}/delete.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function deleteTask(Request $request, array $parts): Response
    {
        $this->services->adminTasks()->deleteOwn((int) $parts['id']);

        return $this->pages->redirect($request, '/admin/tasks', 'success', 'tasks.deleted');
    }

    /******************************************
     * ADMIN INBOX CONTROLLER: SAVE REMINDERS *
     ******************************************/

    /** Answers POST /admin/reminders. */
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
