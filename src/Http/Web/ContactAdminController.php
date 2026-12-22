<?php

/********************************************
 * THE MEMBERS' SIDE OF THE ADMIN WORK LIST *
 ********************************************/

declare(strict_types=1);

namespace PhpChess\Http\Web;

use LogicException;
use PhpChess\Domain\Identity\User;
use PhpChess\Domain\System\ArchivedGames;
use PhpChess\Http\Request;
use PhpChess\Http\Response;
use PhpChess\Infra\System\AdminTaskRepository;
use PhpChess\Kernel\Services;

/**
 * The members' side of the admin work list.
 *
 * Addresses (Routes.php):
 *   GET  /contact-admin              the form to write to the admins (members)
 *   POST /contact-admin              sends it; at most 5 a day per member
 *   GET  /tasks                      a teacher's own tasks and reminders (teachers)
 *   POST /tasks                      add an own task
 *   POST /tasks/{id}/done            tick one off
 *   POST /tasks/{id}/delete          remove one
 *   POST /tasks/summary              switch the own summary email on or off
 *   GET  /archived-games            my archived games (members, view only)
 *   GET  /archived-games/{id}       one archived game's moves
 *
 * Called by the router.
 */
final class ContactAdminController
{
    private const int MOST_MESSAGES_PER_DAY = 5;

    public function __construct(
        private readonly Services $services // every service of the site, built on first use
    ) {
    }

    /***************************************
     * CONTACT ADMIN CONTROLLER: SHOW FORM *
     ***************************************/

    /** Answers GET /contact-admin. */
    public function showForm(Request $request): Response
    {
        return $this->services->pages()->render($request, 'contact_admin', $this->text('contact_admin.title'), [
            'subject' => '',
            'body' => '',
            'error' => '',
        ]);
    }

    /**********************************
     * CONTACT ADMIN CONTROLLER: SEND *
     **********************************/

    /** Answers POST /contact-admin. */
    public function send(Request $request): Response
    {
        $user = $this->currentUser();
        $subject = trim($request->formValue('subject'));
        $body = trim($request->formValue('body'));
        $error = '';
        if ($subject === '' || $body === '' || mb_strlen($body) > 5000) {
            $error = 'contact_admin.check_input';
        } elseif ($this->services->adminMessages()->countSentSince($user->id, $this->services->now - 86400) >= self::MOST_MESSAGES_PER_DAY) {
            $error = 'contact_admin.too_many';
        }
        if ($error !== '') {
            return $this->services->pages()->render($request, 'contact_admin', $this->text('contact_admin.title'), [
                'subject' => $subject,
                'body' => $body,
                'error' => $this->text($error),
            ], 422);
        }
        $this->services->adminMessages()->create($user->id, $subject, $body);

        return $this->services->pages()->redirectWithMessage($request, '/contact-admin', 'success', $this->text('contact_admin.sent'));
    }

    /***********************************
     * CONTACT ADMIN CONTROLLER: TASKS *
     ***********************************/

    /** Answers GET /tasks. */
    public function tasks(Request $request): Response
    {
        $user = $this->currentUser();
        $tasks = $this->services->adminTasks()->listFor(AdminTaskRepository::ROLE_TEACHER, $user->id);
        $reminders = [];
        foreach ($this->services->reminderSources() as $source) {
            if (!$this->services->reminderSwitches()->isOn($source->switchName())) {
                continue;
            }
            foreach ($source->remindersAt($this->services->now) as $reminder) {
                if (in_array($user->id, $reminder->recipientIds, true)) {
                    $reminders[] = $reminder;
                }
            }
        }

        return $this->services->pages()->render($request, 'teacher_tasks', $this->text('tasks.teacher_title'), [
            'tasks' => $tasks,
            'reminders' => $reminders,
            'summaryOff' => $this->services->reminderSwitches()->isSummaryOffFor($user->id),
        ]);
    }

    /*****************************************
     * CONTACT ADMIN CONTROLLER: CREATE TASK *
     *****************************************/

    /** Answers POST /tasks. */
    public function createTask(Request $request): Response
    {
        $title = trim($request->formValue('title'));
        $intervalDays = (int) $request->formValue('interval_days');
        if ($title === '' || $intervalDays < 1 || $intervalDays > 365) {
            return $this->services->pages()->redirectWithMessage($request, '/tasks', 'error', $this->text('tasks.check_input'));
        }
        $this->services->adminTasks()->create(AdminTaskRepository::ROLE_TEACHER, $this->currentUser()->id, $title, $intervalDays, $this->services->now + $intervalDays * 86400);

        return $this->services->pages()->redirectWithMessage($request, '/tasks', 'success', $this->text('tasks.added'));
    }

    /**************************************
     * CONTACT ADMIN CONTROLLER: TICK OFF *
     **************************************/

    /**
     * Answers POST /tasks/{id}/done.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function tickOff(Request $request, array $parts): Response
    {
        $task = $this->ownTask((int) $parts['id']);
        if ($task !== null) {
            $this->services->adminTasks()->tickOff($task['id'], $this->services->now, $task['interval_days']);
        }

        return $this->services->pages()->redirectWithMessage($request, '/tasks', 'success', $this->text('tasks.ticked_off'));
    }

    /*****************************************
     * CONTACT ADMIN CONTROLLER: DELETE TASK *
     *****************************************/

    /**
     * Answers POST /tasks/{id}/delete.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function deleteTask(Request $request, array $parts): Response
    {
        $task = $this->ownTask((int) $parts['id']);
        if ($task !== null) {
            $this->services->adminTasks()->deleteOwn($task['id']);
        }

        return $this->services->pages()->redirectWithMessage($request, '/tasks', 'success', $this->text('tasks.deleted'));
    }

    /******************************************
     * CONTACT ADMIN CONTROLLER: SAVE SUMMARY *
     ******************************************/

    /** Answers POST /tasks/summary. */
    public function saveSummary(Request $request): Response
    {
        $this->services->reminderSwitches()->setSummaryOffFor($this->currentUser()->id, $request->formValue('summary_off') === '1');

        return $this->services->pages()->redirectWithMessage($request, '/tasks', 'success', $this->text('reminders.saved'));
    }

    /********************************************
     * CONTACT ADMIN CONTROLLER: ARCHIVED GAMES *
     ********************************************/

    /** Answers GET /archived-games. */
    public function archivedGames(Request $request): Response
    {
        $user = $this->currentUser();
        $games = $this->archivedGamesReader()->listFor($user->id);
        $playerIds = [];
        foreach ($games as $game) {
            $playerIds[] = $game['white_id'];
            $playerIds[] = $game['black_id'];
        }

        return $this->services->pages()->render($request, 'archived_games', $this->text('archived_games.title'), [
            'games' => $games,
            'names' => $this->services->users()->usernamesOf($playerIds),
        ]);
    }

    /*******************************************
     * CONTACT ADMIN CONTROLLER: ARCHIVED GAME *
     *******************************************/

    /**
     * Answers GET /archived-games/{id}.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function archivedGame(Request $request, array $parts): Response
    {
        $game = $this->archivedGamesReader()->gameFor($this->currentUser()->id, (int) $parts['id']);
        if ($game === null) {
            return $this->services->pages()->redirectWithMessage($request, '/archived-games', 'error', $this->text('archived_games.not_found'));
        }

        $names = $this->services->users()->usernamesOf([$game['white_id'], $game['black_id']]);

        return $this->services->pages()->render($request, 'archived_game', ($names[$game['white_id']] ?? '?') . ' – ' . ($names[$game['black_id']] ?? '?'), [
            'game' => $game,
            'names' => $names,
        ]);
    }

    /*************************************
     * CONTACT ADMIN CONTROLLER: HELPERS *
     *************************************/

    private function archivedGamesReader(): ArchivedGames
    {
        return new ArchivedGames($this->services->appRoot . '/storage/archives');
    }

    /** @return array{id: int, interval_days: int}|null  the task, when it is this teacher's own (PHPStan strict code check) */
    private function ownTask(int $taskId): ?array
    {
        $task = $this->services->adminTasks()->find($taskId);
        if ($task === null || $task['role'] !== AdminTaskRepository::ROLE_TEACHER || $task['owner_id'] !== $this->currentUser()->id) {
            return null;
        }

        return $task;
    }

    private function currentUser(): User
    {
        $user = $this->services->authentication()->currentUser();
        if ($user === null) {
            throw new LogicException('A members route ran without a logged-in member.');
        }

        return $user;
    }

    private function text(string $key): string
    {
        return $this->services->translator()->text($key);
    }
}
