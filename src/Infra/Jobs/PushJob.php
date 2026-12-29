<?php

/****************
 * THE PUSH JOB *
 ****************/

declare(strict_types=1);

namespace PhpChess\Infra\Jobs;

use PhpChess\Domain\System\SiteAddress;
use Closure;
use PhpChess\Domain\Notify\PushNotifications;
use PhpChess\Domain\System\FeatureSwitches;
use PhpChess\Infra\System\SettingsRepository;

/**
 * The push job: sends the push messages that are due, every minute.
 *
 * With the "push notifications" switch off it stops at once: the push
 * service is not even built, so the server makes no outgoing connection. That is why it gets a function that builds
 * PushNotifications, rather than the object itself.
 *
 * Used by Kernel.
 */
final class PushJob implements Job
{
    /**
     * @param Closure(): PushNotifications $buildPushNotifications
     */
    public function __construct(
        private readonly Closure $buildPushNotifications,
        private readonly FeatureSwitches $switches, // which features are switched on (settings table)
        private readonly SettingsRepository $settings, // reads and writes the site settings (settings table)
        private readonly ?int $fixedNow = null,
    ) {
    }

    /******************
     * PUSH JOB: NAME *
     ******************/

    /** The job's fixed name in the jobs table. */
    public function name(): string
    {
        return 'push';
    }

    /******************************
     * PUSH JOB: INTERVAL SECONDS *
     ******************************/

    /** The least number of seconds between two runs. */
    public function intervalSeconds(): int
    {
        return 60;
    }

    /*****************
     * PUSH JOB: RUN *
     *****************/

    /** Does one batch of the work and returns a short result text. */
    public function run(): string
    {
        if (!$this->switches->isOn(FeatureSwitches::PUSH_NOTIFICATIONS)) {
            return 'push is switched off';
        }
        $pushNotifications = ($this->buildPushNotifications)();
        $sentCount = $pushNotifications->sendDue($this->fixedNow ?? time(), (new SiteAddress($this->settings))->url());

        return "{$sentCount} pushes sent";
    }
}
