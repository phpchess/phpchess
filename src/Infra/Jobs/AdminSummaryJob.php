<?php

/***********************************
 * THE REMINDER AND SUMMARY EMAILS *
 ***********************************/

declare(strict_types=1);

namespace PhpChess\Infra\Jobs;

use PhpChess\Domain\System\SiteAddress;
use PDOException;
use PhpChess\Domain\Admin\ReminderSource;
use PhpChess\Domain\Admin\ReminderSwitches;
use PhpChess\Domain\Admin\WorkItem;
use PhpChess\Domain\Admin\WorkList;
use PhpChess\Domain\Language\Translator;
use PhpChess\Infra\Identity\UserRepository;
use PhpChess\Infra\Mail\Email;
use PhpChess\Infra\Mail\MailFailed;
use PhpChess\Infra\Mail\Mailer;
use PhpChess\Infra\System\AdminMessageRepository;
use PhpChess\Infra\System\AdminTaskRepository;
use PhpChess\Infra\System\ReminderRepository;
use PhpChess\Infra\System\SettingsRepository;

/**
 * The reminder and summary emails. Runs every hour.
 *
 *   1. Reminders: each reminder (a tournament starting tomorrow, a round
 *      overdue; sessions later) is emailed once to its recipients.
 *   2. Messages to the admins: at most one email a day saying how many new
 *      messages wait; the messages themselves stay in the site.
 *   3. Waiting too long: when work-list items wait longer than the summary
 *      days (14 by default), the admins get a summary, at most once a week.
 *      Teachers get one for their own overdue tasks, unless they switched
 *      it off.
 *
 * Every part follows the reminder panel (ReminderSwitches).
 *
 * Used by Kernel.
 */
final class AdminSummaryJob implements Job
{
    private const int DAY = 86400;

    /**
     * @param list<ReminderSource> $reminderSources (PHPStan strict code check)
     * @param \Closure(): WorkList $buildWorkList  made only when needed
     */
    public function __construct(
        private readonly array $reminderSources,
        private readonly \Closure $buildWorkList,
        private readonly ReminderSwitches $switches, // which reminders are switched on (settings table)
        private readonly ReminderRepository $sentReminders, // which reminders were already sent (reminders_sent table)
        private readonly AdminMessageRepository $messages, // messages to the admins (admin_messages table)
        private readonly AdminTaskRepository $tasks, // the admins' tasks (admin_tasks table)
        private readonly UserRepository $users, // finds and changes accounts (users table)
        private readonly Mailer $mailer, // sends emails
        private readonly Translator $translator, // texts in the reader's language
        private readonly SettingsRepository $settings, // reads and writes the site settings (settings table)
        private readonly ?int $fixedNow = null,
    ) {
    }

    /***************************
     * ADMIN SUMMARY JOB: NAME *
     ***************************/

    /** The job's fixed name in the jobs table. */
    public function name(): string
    {
        return 'admin_summary';
    }

    /***************************************
     * ADMIN SUMMARY JOB: INTERVAL SECONDS *
     ***************************************/

    /** The least number of seconds between two runs. */
    public function intervalSeconds(): int
    {
        return 3600;
    }

    /**************************
     * ADMIN SUMMARY JOB: RUN *
     **************************/

    /** Does one batch of the work and returns a short result text. */
    public function run(): string
    {
        $now = $this->fixedNow ?? time();
        try {
            $reminders = $this->sendReminders($now);
            $messageMail = $this->sendMessageSummary($now);
            $summaries = $this->sendWaitingSummaries($now);
        } catch (PDOException) {
            // A new version is uploaded, but its database updates have not run yet.
            return 'waiting for the database updates';
        }

        return "{$reminders} reminders, " . ($messageMail ? 'message summary sent' : 'no message summary') . ", {$summaries} waiting summaries";
    }

    /***********************************
     * ADMIN SUMMARY JOB: 1. REMINDERS *
     ***********************************/

    private function sendReminders(int $now): int
    {
        $sent = 0;
        foreach ($this->reminderSources as $source) {
            if (!$this->switches->isOn($source->switchName())) {
                continue;
            }
            foreach ($source->remindersAt($now) as $reminder) {
                foreach ($reminder->recipientIds as $userId) {
                    if ($this->sentReminders->wasSent($reminder->code, $reminder->refId, $userId)) {
                        continue;
                    }
                    $text = $this->translator->text($reminder->languageKey, $reminder->values);
                    if ($this->emailUser($userId, $text, $text . "\n\n" . $this->link($reminder->link))) {
                        $sent++;
                    }
                    // Noted even when the mail failed, so a broken mail setup doesn't retry every hour.
                    $this->sentReminders->markSent($reminder->code, $reminder->refId, $userId);
                }
            }
        }

        return $sent;
    }

    /********************************************************************
     * ADMIN SUMMARY JOB: 2. MESSAGES TO THE ADMINS, AT MOST ONCE A DAY *
     ********************************************************************/

    private function sendMessageSummary(int $now): bool
    {
        if (!$this->switches->isOn('messages') || $now - $this->settings->getInt('reminders.messages_emailed_at') < self::DAY) {
            return false;
        }
        $count = $this->messages->countNotSummarised();
        if ($count === 0) {
            return false;
        }
        $this->settings->set('reminders.messages_emailed_at', $now);
        $this->messages->markAllSummarised($now);
        $subject = $this->translator->text('summary.messages_subject', ['count' => $count]);
        $this->emailAdmins($subject, $subject . "\n\n" . $this->link('/admin/messages'));

        return true;
    }

    /************************************************
     * ADMIN SUMMARY JOB: 3. ITEMS WAITING TOO LONG *
     ************************************************/

    private function sendWaitingSummaries(int $now): int
    {
        if (!$this->switches->isSummaryOn() || $now - $this->settings->getInt('reminders.summary_sent_at') < 7 * self::DAY) {
            return 0;
        }
        $this->settings->set('reminders.summary_sent_at', $now);
        $cutoff = $now - $this->switches->summaryDays() * self::DAY;
        $sent = 0;

        // The admins: the work list's waiting lines that wait longer than the cutoff.
        $adminIds = $this->users->activeAdminIds();
        $firstAdmin = $adminIds === [] ? null : $this->users->findById($adminIds[0]);
        if ($firstAdmin !== null) {
            $lines = [];
            foreach (WorkList::waitingItems(($this->buildWorkList)()->build($firstAdmin, $now, [])) as $item) {
                if ($item->waitingSince !== null && $item->waitingSince < $cutoff) {
                    $lines[] = '- ' . $this->itemText($item);
                }
            }
            if ($lines !== []) {
                $subject = $this->translator->text('summary.waiting_subject', ['days' => $this->switches->summaryDays()]);
                $sent += $this->emailAdmins($subject, $subject . "\n\n" . implode("\n", $lines) . "\n\n" . $this->link('/admin'));
            }
        }

        // The teachers: their own tasks overdue longer than the cutoff.
        $linesByTeacher = [];
        foreach ($this->tasks->teacherTasksDueBefore($cutoff) as $task) {
            $linesByTeacher[$task['owner_id']][] = '- ' . $task['title'] . ' (' . gmdate('Y-m-d', $task['due_at']) . ')';
        }
        foreach ($linesByTeacher as $teacherId => $lines) {
            if ($this->switches->isSummaryOffFor($teacherId)) {
                continue;
            }
            $subject = $this->translator->text('summary.waiting_subject', ['days' => $this->switches->summaryDays()]);
            if ($this->emailUser($teacherId, $subject, $subject . "\n\n" . implode("\n", $lines) . "\n\n" . $this->link('/tasks'))) {
                $sent++;
            }
        }

        return $sent;
    }

    /******************************
     * ADMIN SUMMARY JOB: HELPERS *
     ******************************/

    /** A work-list line as plain text for an email. */
    private function itemText(WorkItem $item): string
    {
        $values = $item->values;
        if (isset($values['task']) && is_string($values['task'])) {
            $values['task'] = str_starts_with($values['task'], '=') ? substr($values['task'], 1) : $this->translator->text($values['task']);
        }

        return $this->translator->text($item->languageKey, $values);
    }

    /** Emails every active admin. Returns how many mails went out. */
    private function emailAdmins(string $subject, string $text): int
    {
        $sent = 0;
        foreach ($this->users->activeAdminIds() as $adminId) {
            if ($this->emailUser($adminId, $subject, $text)) {
                $sent++;
            }
        }

        return $sent;
    }

    private function emailUser(int $userId, string $subject, string $text): bool
    {
        $user = $this->users->findById($userId);
        if ($user === null || $user->email === '' || !$user->isActive()) {
            return false;
        }
        $siteName = $this->settings->getString('site.name', 'phpChess');
        try {
            $this->mailer->send(new Email($user->email, $user->username, "{$siteName}: {$subject}", "Hello {$user->username},\n\n{$text}\n"));
        } catch (MailFailed) {
            return false;
        }

        return true;
    }

    private function link(string $path): string
    {
        return (new SiteAddress($this->settings))->url() . $path;
    }
}
