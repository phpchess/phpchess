<?php

/**********************
 * THE MOVE-EMAIL JOB *
 **********************/

declare(strict_types=1);

namespace PhpChess\Infra\Jobs;

use PhpChess\Domain\System\SiteAddress;
use PhpChess\Domain\Notify\MoveEmails;
use PhpChess\Domain\System\FeatureSwitches;
use PhpChess\Infra\System\SettingsRepository;

/**
 * The move-email job: sends the move and challenge emails that are due. The rules are in MoveEmails.
 *
 * Runs every minute. Without email (the "email requirement" switch off),
 * nothing is sent and the notices stay in the app. The links in the
 * emails use the site's stored address (SiteAddress),
 * because a cron run has no web request to take it from.
 *
 * Used by Kernel.
 */
final class MoveEmailJob implements Job
{
    public function __construct(
        private readonly MoveEmails $moveEmails, // decides who gets an email about a move
        private readonly FeatureSwitches $switches, // which features are switched on (settings table)
        private readonly SettingsRepository $settings, // reads and writes the site settings (settings table)
        private readonly ?int $fixedNow = null,
    ) {
    }

    /************************
     * MOVE EMAIL JOB: NAME *
     ************************/

    /** The job's fixed name in the jobs table. */
    public function name(): string
    {
        return 'move_emails';
    }

    /************************************
     * MOVE EMAIL JOB: INTERVAL SECONDS *
     ************************************/

    /** The least number of seconds between two runs. */
    public function intervalSeconds(): int
    {
        return 60;
    }

    /***********************
     * MOVE EMAIL JOB: RUN *
     ***********************/

    /** Does one batch of the work and returns a short result text. */
    public function run(): string
    {
        if (!$this->switches->isOn(FeatureSwitches::EMAIL_REQUIREMENT)) {
            return 'email is switched off';
        }
        $sentCount = $this->moveEmails->sendDue($this->fixedNow ?? time(), (new SiteAddress($this->settings))->url());

        return "{$sentCount} emails sent";
    }
}
