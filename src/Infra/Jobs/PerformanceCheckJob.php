<?php

/*******************************
 * THE DAILY PERFORMANCE CHECK *
 *******************************/

declare(strict_types=1);

namespace PhpChess\Infra\Jobs;

use PhpChess\Domain\System\SiteAddress;
use PhpChess\Domain\Language\Translator;
use PhpChess\Domain\System\Archive;
use PhpChess\Infra\Identity\UserRepository;
use PhpChess\Infra\Mail\Email;
use PhpChess\Infra\Mail\MailFailed;
use PhpChess\Infra\Mail\Mailer;
use PhpChess\Infra\System\SettingsRepository;

/**
 * The daily performance check.
 *
 * Times the typical reads (Archive::check). When they are slower than the
 * admin's cut-off, the admin dashboard shows the suggestion, and the active
 * admins get an email about it, at most once a week, so nobody is flooded.
 * The email's words are in lang/en.php (email.slow.*).
 *
 * Used by Kernel.
 */
final class PerformanceCheckJob implements Job
{
    private const int EMAIL_EVERY_SECONDS = 7 * 86400;

    public function __construct(
        private readonly Archive $archive, // moves old games out of the live tables
        private readonly UserRepository $users, // finds and changes accounts (users table)
        private readonly Mailer $mailer, // sends emails
        private readonly SettingsRepository $settings, // reads and writes the site settings (settings table)
        private readonly Translator $texts, // texts in the reader's language
        private readonly ?int $fixedNow = null,
    ) {
    }

    /*******************************
     * PERFORMANCE CHECK JOB: NAME *
     *******************************/

    /** The job's fixed name in the jobs table. */
    public function name(): string
    {
        return 'performance_check';
    }

    /*******************************************
     * PERFORMANCE CHECK JOB: INTERVAL SECONDS *
     *******************************************/

    /** The least number of seconds between two runs. */
    public function intervalSeconds(): int
    {
        return 86400;
    }

    /******************************
     * PERFORMANCE CHECK JOB: RUN *
     ******************************/

    /** Does one batch of the work and returns a short result text. */
    public function run(): string
    {
        $now = $this->fixedNow ?? time();
        $result = $this->archive->check($now);
        if (!$result['too_slow']) {
            return "slowest read {$result['slowest_ms']} ms, fine";
        }
        if ($now - $this->settings->getInt('archive.emailed_at') >= self::EMAIL_EVERY_SECONDS) {
            $this->settings->set('archive.emailed_at', $now);
            $this->emailAdmins($result['slowest_ms'], $result['cutoff_ms']);
        }

        return "slowest read {$result['slowest_ms']} ms, archive suggested";
    }

    /**********************************
     * PERFORMANCE CHECK JOB: HELPERS *
     **********************************/

    private function emailAdmins(int $slowestMs, int $cutoffMs): void
    {
        $siteName = $this->settings->getString('site.name', 'phpChess');
        $link = (new SiteAddress($this->settings))->url() . '/admin/archive';
        foreach ($this->users->activeAdminIds() as $adminId) {
            $admin = $this->users->findById($adminId);
            if ($admin === null || $admin->email === '') {
                continue;
            }
            try {
                $this->mailer->send(new Email(
                    $admin->email,
                    $admin->username,
                    $this->texts->text('email.slow.subject', ['site' => $siteName]),
                    $this->texts->text('email.slow.text', [
                        'name' => $admin->username, 'slowest' => $slowestMs, 'cutoff' => $cutoffMs, 'link' => $link,
                    ]),
                ));
            } catch (MailFailed) {
                continue;
            }
        }
    }
}
