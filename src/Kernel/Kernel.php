<?php

/**************
 * THE KERNEL *
 **************/

declare(strict_types=1);

namespace PhpChess\Kernel;

use Closure;
use PhpChess\Domain\Identity\User;
use PhpChess\Http\ApiError;
use PhpChess\Http\Request;
use PhpChess\Http\Response;
use PhpChess\Http\Template;
use PhpChess\Infra\Database;
use PhpChess\Infra\Identity\LoginAttemptRepository;
use PhpChess\Infra\Identity\TokenRepository;
use PhpChess\Domain\Notify\MoveEmails;
use PhpChess\Domain\Notify\NotificationChoices;
use PhpChess\Domain\Notify\PushNotifications;
use PhpChess\Domain\System\Archive;
use PhpChess\Infra\Content\NewsletterRepository;
use PhpChess\Infra\Jobs\NewsletterJob;
use PhpChess\Infra\Jobs\PerformanceCheckJob;
use PhpChess\Infra\Jobs\PushJob;
use PhpChess\Infra\Jobs\AdminSummaryJob;
use PhpChess\Domain\Admin\ReminderSwitches;
use PhpChess\Domain\Admin\WorkList;
use PhpChess\Infra\System\AdminMessageRepository;
use PhpChess\Infra\System\AdminTaskRepository;
use PhpChess\Infra\System\ReminderRepository;
use PhpChess\Infra\Notify\PushSender;
use PhpChess\Infra\Notify\PushSubscriptionRepository;
use PhpChess\Infra\Notify\WebPushSender;
use PhpChess\Infra\System\ArchiveRepository;
use PhpChess\Domain\System\FeatureSwitches;
use PhpChess\Infra\Identity\PreferenceRepository;
use PhpChess\Infra\Identity\UserRepository;
use PhpChess\Infra\Jobs\CleanupJob;
use PhpChess\Infra\Jobs\StudyGamesCleanupJob;
use PhpChess\Infra\Lichess\StudyRepository;
use PhpChess\Infra\Jobs\ComputerMoveJob;
use PhpChess\Infra\Jobs\GameClockJob;
use PhpChess\Infra\Jobs\TournamentRoundJob;
use PhpChess\Infra\Tournament\TournamentRepository;
use PhpChess\Infra\Jobs\MoveEmailJob;
use PhpChess\Infra\Jobs\JobRunner;
use PhpChess\Infra\Mail\Mailer;
use PhpChess\Infra\System\JobRepository;
use PhpChess\Infra\System\RateLimiter;
use PhpChess\Infra\System\SettingsRepository;
use PhpChess\Domain\Language\Translator;
use PhpChess\Install\InstallerController;
use RuntimeException;
use Throwable;

/**
 * The kernel: turns one request into one response.
 *
 * Called by public/index.php. In the order it runs:
 *   1. load the config; without a finished install, only the installer answers;
 *   2. find the route (404 / 405 otherwise);
 *   3. a switched-off feature answers 404;
 *   4. check who may open the route (Access): login page, 403, or the
 *      admin's password confirmation;
 *   5. on POST, check the CSRF token (419 otherwise);
 *   6. on the API, count the request against the rate limit (429);
 *   7. run the controller, which returns a Response;
 *   8. add the cookies, the security headers and write one log line.
 * Any error on the way is logged and answered with a plain 500 page.
 *
 * After the response has been sent, afterResponse() runs the pseudo-cron (§8).
 */
final class Kernel
{
    /** API requests allowed per client address per minute. */
    private const int API_REQUESTS_PER_MINUTE = 300;

    private readonly Closure $connectDatabase;
    private readonly ?Closure $fetchUrl;
    private readonly Template $template;
    private readonly ErrorHandler $errorHandler;
    private ?Config $config = null;
    private ?Database $database = null;
    /** Made on first use by errorTexts(). */
    private ?Translator $errorTexts = null;

    /**
     * @param string                           $appRoot          the install folder (above public/)
     * @param (Closure(Config): Database)|null $connectDatabase  tests pass their own; default Database::connect (PHPStan strict code check)
     * @param (Closure(string): ?string)|null  $fetchUrl         for the installer self-test; tests fake it; null = real HTTP (PHPStan strict code check)
     * @param int|null                         $now              the time to use; tests fix it (PHPStan strict code check)
     * @param Mailer|null                      $mailer           tests pass one that keeps the emails; null = the settings' choice (PHPStan strict code check)
     * @param PushSender|null                  $pushSender       tests pass one that only records; null = real Web Push (PHPStan strict code check)
     * @param Closure|null                     $lichessTransport tests pass a fake Lichess; null = real requests (PHPStan strict code check)
     */
    public function __construct(
        private readonly string $appRoot,
        ?Closure $connectDatabase = null,
        ?Closure $fetchUrl = null,
        private readonly ?int $now = null,
        private readonly ?Mailer $mailer = null, // sends emails
        private readonly ?PushSender $pushSender = null, // sends push messages
        private readonly ?Closure $lichessTransport = null,
    ) {
        $this->connectDatabase = $connectDatabase ?? Database::connect(...);
        $this->fetchUrl = $fetchUrl;
        $this->template = new Template($appRoot . '/templates');
        $this->errorHandler = new ErrorHandler($appRoot . '/storage/logs');
    }

    /******************
     * KERNEL: HANDLE *
     ******************/

    /** Answers one request. Never throws: errors become a 500 response. */
    public function handle(Request $request, Session $session): Response
    {
        $startedAt = microtime(true);

        try {
            $response = $this->route($request, $session);
        } catch (Throwable $error) {
            $this->errorHandler->log($error);
            $response = $this->errorResponse($request, 500, 'server_error', 'error.server_error');
        }

        $response = SecurityHeaders::addTo($response, $request->isHttps);
        $this->writeRequestLog($request, $response, microtime(true) - $startedAt);

        return $response;
    }

    /*****************************
     * KERNEL: HELPERS OF HANDLE *
     *****************************/

    private function route(Request $request, Session $session): Response
    {
        $this->config = Config::load($this->appRoot);
        $isInstalled = $this->config !== null && $this->config->installed;
        $csrf = new Csrf($session);
        $services = null;

        // 1. Build the list of addresses for this state of the install.
        $router = new Router();
        // The installer deletes itself at the end; its addresses exist only while its files do.
        if ($this->installerIsPresent()) {
            $installer = new InstallerController(
                $this->appRoot,
                $this->template,
                $session,
                $csrf,
                $this->connectDatabase,
                $this->fetchUrl,
                $this->currentTime(),
                $this->lichessTransport,
            );
            Routes::addInstaller($router, $installer);
        }
        if ($this->config !== null && $this->config->installed) {
            $services = new Services(
                $this->appRoot,
                $this->config,
                $request,
                $session,
                $csrf,
                $this->currentTime(),
                $this->connectDatabase,
                $this->mailer,
                $this->now === null ? (int) floor(microtime(true) * 1000) : null,
                $this->lichessTransport,
            );
            Routes::addApplication($router, $services);
        }

        // 2. Find the route.
        $match = $router->match($request);
        if ($match->result === RouteMatch::NOT_FOUND) {
            if (!$isInstalled && !$request->isApi()) {
                if (!$this->installerIsPresent()) {
                    return $this->errorResponse($request, 503, 'not_installed', 'error.not_installed');
                }

                return Response::redirect($request->basePath . '/install');
            }

            return $this->errorResponse($request, 404, 'not_found', 'error.not_found');
        }
        if ($match->result === RouteMatch::METHOD_NOT_ALLOWED || $match->route === null) {
            return $this->errorResponse($request, 405, 'method_not_allowed', 'error.method_not_allowed')
                ->withHeader('Allow', implode(', ', $match->allowedMethods));
        }
        $route = $match->route;

        // 3. A switched-off feature does not exist.
        if ($route->featureSwitch !== null && $services !== null && !$services->switches()->isOn($route->featureSwitch)) {
            return $this->errorResponse($request, 404, 'not_found', 'error.not_found');
        }

        // 4. Who may open it.
        if ($services !== null) {
            $refusal = $this->refuseWithoutAccess($route, $request, $services);
            if ($refusal !== null) {
                return $this->withAuthenticationCookies($refusal, $services);
            }
        }

        // 5. Every change needs this session's CSRF token.
        //    An app with an API token sends no cookies, so it needs none.
        $usesApiToken = $services !== null && $request->isApi() && $services->authentication()->usedApiToken();
        if ($route->method === 'POST' && !$usesApiToken && !$csrf->isValidRequest($request)) {
            return $this->errorResponse($request, 419, 'csrf_failed', 'error.csrf_failed');
        }

        // 6. API rate limit.
        if ($services !== null && $request->isApi()) {
            $now = $this->currentTime();
            if (!$services->rateLimiter()->hit('api:ip:' . $request->clientIp, self::API_REQUESTS_PER_MINUTE, 60, $now)) {
                return ApiError::response(429, 'rate_limited', $this->errorTexts()->text('error.rate_limited'))
                    ->withHeader('Retry-After', (string) RateLimiter::secondsUntilNextWindow(60, $now));
            }
        }

        // 7. Presence; an older install learns its address from an admin's visit.
        if ($services !== null) {
            $this->notePresenceAndAddress($request, $services);
        }

        // 8. The controller answers (its Response is the end of the request).
        $response = ($route->handler)($request, $match->pathParts);

        // 9. Cookies the login set or rotated (remember-me).
        return $services === null ? $response : $this->withAuthenticationCookies($response, $services);
    }

    /**
     * Checks the route's Access rule. Returns the refusal, or null when the
     * visitor may go on:
     * - not logged in, on a members or admin page: to the login page (401 on the API);
     * - logged in without the admin role, on an admin page: 403;
     * - an admin whose password confirmation is older than 30 minutes: to the confirmation page.
     */
    private function refuseWithoutAccess(Route $route, Request $request, Services $services): ?Response
    {
        if ($route->access === Access::EVERYONE) {
            return null;
        }

        $user = $services->authentication()->currentUser();
        if ($user === null) {
            if ($request->isApi()) {
                return ApiError::response(401, 'login_required', $this->errorTexts()->text('error.login_required'));
            }

            return Response::redirect($request->basePath . '/login?next=' . rawurlencode($request->path));
        }

        if ($route->access === Access::MEMBERS) {
            return null;
        }

        if ($route->access === Access::PLAYERS) {
            // The technical admin runs the site and does not play, unless switched on.
            if ($user->role !== User::ROLE_ADMIN || WorkList::mayPlay($services->settings())) {
                return null;
            }

            return $this->errorResponse($request, 403, 'admin_does_not_play', 'error.admin_does_not_play');
        }

        if ($route->access === Access::TEACHERS) {
            if ($user->role === User::ROLE_TEACHER || $user->role === User::ROLE_ADMIN) {
                return null;
            }

            return $this->errorResponse($request, 403, 'forbidden', 'error.teachers_only');
        }

        if ($user->role !== User::ROLE_ADMIN) {
            return $this->errorResponse($request, 403, 'forbidden', 'error.admins_only');
        }

        if ($route->access === Access::ADMINS && !$services->authentication()->isAdminConfirmed($this->currentTime())) {
            $next = $route->method === 'GET' ? $request->path : '/admin';

            return Response::redirect($request->basePath . '/admin/confirm?next=' . rawurlencode($next));
        }

        return null;
    }

    /**
     * Notes that the logged-in user is here (presence; written at most
     * once a minute). On an older install whose site address was never
     * confirmed, the address a logged-in admin used becomes the site's
     * address (SiteAddress). A visitor's request never changes it: anyone
     * can send any Host header.
     */
    private function notePresenceAndAddress(Request $request, Services $services): void
    {
        $user = $services->authentication()->currentUser();
        if ($user !== null) {
            $services->users()->markSeen($user->id, $this->currentTime());
        }
        if ($user !== null && $user->role === User::ROLE_ADMIN && !$request->isApi()) {
            $services->siteAddress()->fillFromAdminVisit($request->baseUrl());
        }
    }

    private function withAuthenticationCookies(Response $response, Services $services): Response
    {
        foreach ($services->authentication()->cookiesToSet() as $cookie) {
            $response = $response->withCookie($cookie);
        }

        return $response;
    }

    /**************************
     * KERNEL: AFTER RESPONSE *
     **************************/

    /**
     * Runs the due background jobs when pseudo-cron is on. Called by
     * public/index.php after the response was sent, so the visitor never waits.
     */
    public function afterResponse(): void
    {
        if ($this->config === null || !$this->config->installed) {
            return;
        }

        try {
            $this->jobRunner()->tickAfterRequest($this->currentTime());
        } catch (Throwable $error) {
            $this->errorHandler->log($error);
        }
    }

    /**********************
     * KERNEL: JOB RUNNER *
     **********************/

    /** The job runner with every job, for pseudo-cron and for public/cron.php. */
    public function jobRunner(): JobRunner
    {
        $database = $this->database();
        $settings = new SettingsRepository($database);
        $play = new PlayParts($database, $settings);
        $mailer = $this->mailer ?? Services::mailerFromSettings($settings, $this->appRoot);
        $translator = new Translator($this->appRoot . '/lang', $settings->getString('site.language', Translator::FALLBACK_LANGUAGE));
        $moveEmails = new MoveEmails(
            $play->noticeRepository(),
            new UserRepository($database),
            new PreferenceRepository($database),
            $settings,
            $mailer,
            $translator,
            $this->notificationChoices($database, $settings),
        );
        $users = new UserRepository($database);
        $buildPushNotifications = fn (): PushNotifications => new PushNotifications(
            $play->noticeRepository(),
            new PushSubscriptionRepository($database),
            $this->notificationChoices($database, $settings),
            $play->gameRepository(),
            $this->pushSender ?? new WebPushSender($settings),
            $translator,
            $settings->getString('site.name', 'phpChess'),
        );
        $archive = new Archive(new ArchiveRepository($database), $settings, $this->appRoot . '/storage/archives');

        return new JobRunner(
            $database,
            $settings,
            new JobRepository($database),
            [
                new CleanupJob(
                    $database,
                    $this->appRoot . '/storage/logs',
                    new TokenRepository($database),
                    new LoginAttemptRepository($database),
                ),
                new GameClockJob($play->gameEndings(), $play->gameRepository(), $play->challengeRepository(), $this->now),
                new ComputerMoveJob($play->computerGames(), $this->now),
                new TournamentRoundJob((new TournamentParts($database, $play))->rounds(), new TournamentRepository($database), $this->now, (new TournamentParts($database, $play))->reminders()),
                new MoveEmailJob($moveEmails, new FeatureSwitches($settings), $settings, $this->now),
                new PushJob($buildPushNotifications, new FeatureSwitches($settings), $settings, $this->now),
                new NewsletterJob(new NewsletterRepository($database), $mailer, new FeatureSwitches($settings), $settings, $this->now),
                new PerformanceCheckJob($archive, $users, $mailer, $settings, $translator, $this->now),
                new StudyGamesCleanupJob(new StudyRepository($database), $settings, $this->now),
                new AdminSummaryJob(
                    Services::reminderSourcesFor(new ReminderRepository($database)),
                    fn (): WorkList => Services::workListFor($database, $settings, $this->appRoot),
                    new ReminderSwitches($settings),
                    new ReminderRepository($database),
                    new AdminMessageRepository($database),
                    new AdminTaskRepository($database),
                    $users,
                    $mailer,
                    $translator,
                    $settings,
                    $this->now,
                ),
            ],
        );
    }

    /*********************************
     * KERNEL: HELPERS OF JOB RUNNER *
     *********************************/

    /** The members' notification choices, for the email and push jobs. */
    private function notificationChoices(Database $database, SettingsRepository $settings): NotificationChoices
    {
        return new NotificationChoices(
            new PreferenceRepository($database),
            new PushSubscriptionRepository($database),
            (new FeatureSwitches($settings))->isOn(FeatureSwitches::PUSH_NOTIFICATIONS),
        );
    }

    /**********************************
     * KERNEL: REGISTER ERROR HANDLER *
     **********************************/

    /** Switches error display off and logs instead (called by the entry points). */
    public function registerErrorHandler(): void
    {
        $this->errorHandler->register();
    }

    /*******************
     * KERNEL: HELPERS *
     *******************/

    /**
     * True while the installer's files are still there. It deletes them when it
     * finishes, and from then on /install does not exist at all.
     * class_exists() is safe here: the release's autoloader checks that a
     * class file exists before loading it (built without a class map).
     */
    private function installerIsPresent(): bool
    {
        return is_file($this->appRoot . '/templates/install/layout.php')
            && class_exists(InstallerController::class);
    }

    private function database(): Database
    {
        if ($this->database === null) {
            $this->config ??= Config::load($this->appRoot);
            if ($this->config === null) {
                throw new RuntimeException('phpChess is not installed yet.');
            }
            $this->database = ($this->connectDatabase)($this->config);
        }

        return $this->database;
    }

    private function currentTime(): int
    {
        return $this->now ?? time();
    }

    /**
     * An error answer: the API error format for the API, a plain page otherwise.
     *
     * $messageKey names the message in lang/en.php (error.*).
     */
    private function errorResponse(Request $request, int $status, string $code, string $messageKey): Response
    {
        $message = $this->errorTexts()->text($messageKey);
        if ($request->isApi()) {
            return ApiError::response($status, $code, $message);
        }

        $html = $this->template->render('error', [
            'status' => $status,
            'message' => $message,
            'basePath' => $request->basePath,
            't' => $this->errorTexts(),
        ]);

        return Response::html($html, $status);
    }

    /**
     * The texts of error answers: English, straight from lang/en.php. An error
     * may come from a broken database, so the site's language setting is not read.
     */
    private function errorTexts(): Translator
    {
        return $this->errorTexts ??= new Translator($this->appRoot . '/lang', Translator::FALLBACK_LANGUAGE);
    }

    /** One line per request: time, method, path, status, milliseconds (§5). */
    private function writeRequestLog(Request $request, Response $response, float $seconds): void
    {
        $logFolder = $this->appRoot . '/storage/logs';
        if (!is_dir($logFolder) || !is_writable($logFolder)) {
            return;
        }

        $line = sprintf(
            "%s %s %s %d %dms\n",
            gmdate('Y-m-d\TH:i:s\Z'),
            $request->method,
            $request->path,
            $response->status,
            (int) round($seconds * 1000),
        );
        @file_put_contents($logFolder . '/requests-' . gmdate('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
    }
}
