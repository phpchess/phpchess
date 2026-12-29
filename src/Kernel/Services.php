<?php

/***************************************
 * BUILDS THE SERVICES FOR ONE REQUEST *
 ***************************************/

declare(strict_types=1);

namespace PhpChess\Kernel;

use Closure;
use PhpChess\Domain\Ladder\LadderBook;
use PhpChess\Infra\Ladder\LadderRepository;
use PhpChess\Domain\Study\StudyScanner;
use PhpChess\Domain\Community\Avatars;
use PhpChess\Domain\Community\GameChat;
use PhpChess\Domain\Community\Messages;
use PhpChess\Domain\Community\WordFilter;
use PhpChess\Domain\Identity\AccountService;
use PhpChess\Domain\Identity\OwnData;
use PhpChess\Domain\Notify\NotificationChoices;
use PhpChess\Domain\School\Classes;
use PhpChess\Domain\System\Archive;
use PhpChess\Domain\Admin\ReminderSource;
use PhpChess\Domain\Admin\ReminderSwitches;
use PhpChess\Domain\Admin\SessionReminderSource;
use PhpChess\Domain\Admin\TournamentReminderSource;
use PhpChess\Domain\Admin\WorkList;
use PhpChess\Domain\System\Backup;
use PhpChess\Domain\System\ErrorReport;
use PhpChess\Infra\System\AdminMessageRepository;
use PhpChess\Infra\System\AdminTaskRepository;
use PhpChess\Infra\System\BackupRepository;
use PhpChess\Infra\System\ErrorGroupRepository;
use PhpChess\Infra\System\ReminderRepository;
use PhpChess\Domain\Lichess\ContentScanner;
use PhpChess\Domain\Lichess\StudyImport;
use PhpChess\Domain\Puzzles\PuzzleSet;
use PhpChess\Infra\Lichess\LichessClient;
use PhpChess\Infra\Lichess\ProxySettings;
use PhpChess\Infra\System\SecretBox;
use PhpChess\Infra\Lichess\StudyRepository;
use PhpChess\Domain\Review\Tutor;
use PhpChess\Infra\Review\GameAnalysisRepository;
use PhpChess\Infra\Study\StudyBoardRepository;
use PhpChess\Infra\Community\BuddyRepository;
use PhpChess\Infra\Community\GameChatRepository;
use PhpChess\Infra\Community\MessageRepository;
use PhpChess\Infra\Community\ProfileRepository;
use PhpChess\Infra\Content\ContentRepository;
use PhpChess\Infra\Content\NewsletterRepository;
use PhpChess\Infra\Identity\ApiTokenRepository;
use PhpChess\Infra\Identity\OwnDataRepository;
use PhpChess\Infra\Notify\PushSubscriptionRepository;
use PhpChess\Infra\School\SchoolRepository;
use PhpChess\Infra\System\ArchiveRepository;
use PhpChess\Domain\Identity\LoginService;
use PhpChess\Domain\Identity\PasswordResetService;
use PhpChess\Domain\Identity\Preferences;
use PhpChess\Domain\Language\Translator;
use PhpChess\Domain\Notify\MoveEmails;
use PhpChess\Domain\Look\Skin;
use PhpChess\Domain\System\FeatureSwitches;
use PhpChess\Domain\System\SiteAddress;
use PhpChess\Domain\System\UnsafeStateCheck;
use PhpChess\Http\PageRenderer;
use PhpChess\Http\Request;
use PhpChess\Http\Template;
use PhpChess\Infra\Database;
use PhpChess\Infra\Identity\LoginAttemptRepository;
use PhpChess\Infra\Identity\PreferenceRepository;
use PhpChess\Infra\Identity\TokenRepository;
use PhpChess\Infra\Identity\UserRepository;
use PhpChess\Infra\Mail\LogFileMailer;
use PhpChess\Infra\Mail\Mailer;
use PhpChess\Infra\Mail\SmtpMailer;
use PhpChess\Infra\Migration\MigrationRunner;
use PhpChess\Infra\System\AuditLogRepository;
use PhpChess\Infra\System\JobRepository;
use PhpChess\Infra\System\RateLimiter;
use PhpChess\Infra\System\SettingsRepository;
use RuntimeException;

/**
 * Builds the services for one request, each once, when first asked for.
 *
 * This is the one place where phpChess's parts are put together, so a reader
 * can see what each part needs. There is no magic: every method creates one
 * object from the others, by hand. Controllers get what they need from here
 * in Routes.php.
 *
 * Used in many places, among them GamesController, MembersController and
 * GamePoll.
 */
final class Services
{
    private ?Database $database = null;
    private ?SettingsRepository $settings = null;
    private ?UserRepository $users = null;
    private ?TokenRepository $tokens = null;
    private ?RateLimiter $rateLimiter = null;
    private ?LoginService $loginService = null;
    private ?Authentication $authentication = null;
    private ?Translator $translator = null;
    private ?Mailer $mailer = null;
    private ?Skin $skin = null;
    private ?PageRenderer $pages = null;
    private ?PlayParts $play = null;

    /**
     * @param Closure(Config): Database $connectDatabase
     */
    public function __construct(
        public readonly string $appRoot,
        public readonly Config $config, // the config file of this install
        public readonly Request $request, // the request being answered
        public readonly Session $session, // the visitor's session
        public readonly Csrf $csrf, // the hidden form token that proves a form came from this site
        public readonly int $now,
        private readonly Closure $connectDatabase,
        private readonly ?Mailer $mailerOverride = null, // sends emails
        private readonly ?int $fixedNowMs = null,
        /** Tests pass a fake Lichess; null: real requests through LichessClient's curl. */
        private readonly ?Closure $lichessTransport = null,
    ) {
    }

    /********************
     * SERVICES: NOW MS *
     ********************/

    /**
     * The time in Unix milliseconds, for the chess clock. Tests that
     * fix $now get $now × 1000.
     */
    public function nowMs(): int
    {
        return $this->fixedNowMs ?? $this->now * 1000;
    }

    /**********************
     * SERVICES: DATABASE *
     **********************/

    /** Built once per request: the database connection. */
    public function database(): Database
    {
        return $this->database ??= ($this->connectDatabase)($this->config);
    }

    /**********************
     * SERVICES: SETTINGS *
     **********************/

    /**
     * Built once per request: reads and writes the site settings (settings
     * table).
     */
    public function settings(): SettingsRepository
    {
        return $this->settings ??= new SettingsRepository($this->database());
    }

    /**************************
     * SERVICES: SITE ADDRESS *
     **************************/

    /**
     * Built when asked: the site's one trusted address for every link that
     * leaves the page (emails, pushes, invitations), never the request's
     * Host header.
     */
    public function siteAddress(): SiteAddress
    {
        return new SiteAddress($this->settings());
    }

    /**********************
     * SERVICES: SWITCHES *
     **********************/

    /** Built when asked: which features are switched on (settings table). */
    public function switches(): FeatureSwitches
    {
        return new FeatureSwitches($this->settings());
    }

    /**************************
     * SERVICES: RATE LIMITER *
     **************************/

    /**
     * Built once per request: counts tries within a time window (rate_limits
     * table).
     */
    public function rateLimiter(): RateLimiter
    {
        return $this->rateLimiter ??= new RateLimiter($this->database());
    }

    /***********************
     * SERVICES: AUDIT LOG *
     ***********************/

    /** Built when asked: the log of admin actions (audit_log table). */
    public function auditLog(): AuditLogRepository
    {
        return new AuditLogRepository($this->database());
    }

    /******************************
     * SERVICES: MIGRATION RUNNER *
     ******************************/

    /** Built when asked: runs the database updates. */
    public function migrationRunner(): MigrationRunner
    {
        return new MigrationRunner($this->database(), MigrationRunner::loadFolder($this->appRoot . '/migrations'));
    }

    /********************************
     * SERVICES: UNSAFE STATE CHECK *
     ********************************/

    /** Built when asked: the unsafe state check. */
    public function unsafeStateCheck(): UnsafeStateCheck
    {
        return new UnsafeStateCheck($this->appRoot, $this->settings(), new JobRepository($this->database()), $this->migrationRunner());
    }

    /*******************
     * SERVICES: USERS *
     *******************/

    /** Built once per request: finds and changes accounts (users table). */
    public function users(): UserRepository
    {
        return $this->users ??= new UserRepository($this->database());
    }

    /********************
     * SERVICES: TOKENS *
     ********************/

    /** Built once per request: one-time links sent by email (user_tokens table). */
    public function tokens(): TokenRepository
    {
        return $this->tokens ??= new TokenRepository($this->database());
    }

    /***********************************
     * SERVICES: PREFERENCE REPOSITORY *
     ***********************************/

    /** Built when asked: each member's preferences (user_preferences table). */
    public function preferenceRepository(): PreferenceRepository
    {
        return new PreferenceRepository($this->database());
    }

    /***************************
     * SERVICES: LOGIN SERVICE *
     ***************************/

    /** Built once per request: logs members in and out. */
    public function loginService(): LoginService
    {
        return $this->loginService ??= new LoginService(
            $this->users(),
            $this->tokens(),
            new LoginAttemptRepository($this->database()),
            $this->rateLimiter(),
        );
    }

    /****************************
     * SERVICES: AUTHENTICATION *
     ****************************/

    /** Built once per request: the authentication. */
    public function authentication(): Authentication
    {
        return $this->authentication ??= new Authentication(
            $this->session,
            $this->users(),
            $this->loginService(),
            $this->request,
            new ApiTokenRepository($this->database()),
        );
    }

    /*****************************
     * SERVICES: ACCOUNT SERVICE *
     *****************************/

    /** Built when asked: the account service. */
    public function accountService(): AccountService
    {
        return new AccountService(
            $this->users(),
            $this->tokens(),
            $this->settings(),
            $this->switches(),
            $this->rateLimiter(),
            $this->mailer(),
            $this->translator(),
        );
    }

    /************************************
     * SERVICES: PASSWORD RESET SERVICE *
     ************************************/

    /** Built when asked: the password reset service. */
    public function passwordResetService(): PasswordResetService
    {
        return new PasswordResetService(
            $this->users(),
            $this->tokens(),
            $this->loginService(),
            $this->rateLimiter(),
            $this->mailer(),
            $this->translator(),
            $this->settings(),
        );
    }

    /*********************************
     * SERVICES: CURRENT PREFERENCES *
     *********************************/

    /** The logged-in user's preferences, or the defaults for a visitor. */
    public function currentPreferences(): Preferences
    {
        $user = $this->authentication()->currentUser();

        return $user === null ? Preferences::defaults() : $this->preferenceRepository()->findForUser($user->id);
    }

    /******************
     * SERVICES: PLAY *
     ******************/

    /** Games, challenges, vacations, ratings and notices, built in PlayParts. */
    public function play(): PlayParts
    {
        return $this->play ??= new PlayParts($this->database(), $this->settings());
    }

    /*************************
     * SERVICES: TOURNAMENTS *
     *************************/

    /** Tournaments: setup, rounds, the organiser's desk and the League, built in TournamentParts. */
    public function tournaments(): TournamentParts
    {
        return new TournamentParts($this->database(), $this->play());
    }

    /*************************
     * SERVICES: MOVE EMAILS *
     *************************/

    /** Built when asked: decides who gets an email about a move. */
    public function moveEmails(): MoveEmails
    {
        return new MoveEmails(
            $this->play()->noticeRepository(),
            $this->users(),
            $this->preferenceRepository(),
            $this->settings(),
            $this->mailer(),
            $this->translator(),
            $this->notificationChoices(),
        );
    }

    /***************************
     * SERVICES: MY MOVE COUNT *
     ***************************/

    /** The badge on the Play link: games waiting for the logged-in user's move; 0 for visitors. */
    public function myMoveCount(): int
    {
        $user = $this->authentication()->currentUser();

        return $user === null ? 0 : $this->play()->gameRepository()->countWaitingFor($user->id);
    }

    /**********************************
     * SERVICES: UNREAD MESSAGE COUNT *
     **********************************/

    /** The badge on the Messages link: unread messages; 0 for visitors or with messages off. */
    public function unreadMessageCount(): int
    {
        $user = $this->authentication()->currentUser();
        if ($user === null || !$this->switches()->isOn(FeatureSwitches::DIRECT_MESSAGES)) {
            return 0;
        }

        return $this->messageRepository()->countUnread($user->id);
    }

    /********************************
     * SERVICES: PUSH SUBSCRIPTIONS *
     ********************************/

    /**
     * Built when asked: the devices that receive push messages
     * (push_subscriptions table).
     */
    public function pushSubscriptions(): PushSubscriptionRepository
    {
        return new PushSubscriptionRepository($this->database());
    }

    /**********************************
     * SERVICES: NOTIFICATION CHOICES *
     **********************************/

    /** Built when asked: what each member wants to be told about. */
    public function notificationChoices(): NotificationChoices
    {
        return new NotificationChoices(
            $this->preferenceRepository(),
            $this->pushSubscriptions(),
            $this->switches()->isOn(FeatureSwitches::PUSH_NOTIFICATIONS),
        );
    }

    /*************************
     * SERVICES: WORD FILTER *
     *************************/

    /** Built when asked: refuses banned words. */
    public function wordFilter(): WordFilter
    {
        return WordFilter::fromSettings($this->settings());
    }

    /**********************
     * SERVICES: PROFILES *
     **********************/

    /** Built when asked: the profiles table. */
    public function profiles(): ProfileRepository
    {
        return new ProfileRepository($this->database());
    }

    /*********************
     * SERVICES: AVATARS *
     *********************/

    /** Built when asked: the profile pictures. */
    public function avatars(): Avatars
    {
        return new Avatars($this->profiles(), $this->appRoot . '/storage/uploads/avatars');
    }

    /*********************
     * SERVICES: BUDDIES *
     *********************/

    /** Built when asked: the buddy repository. */
    public function buddies(): BuddyRepository
    {
        return new BuddyRepository($this->database());
    }

    /********************************
     * SERVICES: MESSAGE REPOSITORY *
     ********************************/

    /** Built when asked: private messages (messages table). */
    public function messageRepository(): MessageRepository
    {
        return new MessageRepository($this->database());
    }

    /**********************
     * SERVICES: MESSAGES *
     **********************/

    /** Built when asked: the messages. */
    public function messages(): Messages
    {
        return new Messages(
            $this->messageRepository(),
            $this->users(),
            $this->play()->noticeRepository(),
            $this->play()->classRules(),
            $this->wordFilter(),
        );
    }

    /***********************
     * SERVICES: GAME CHAT *
     ***********************/

    /** Built when asked: the game chat. */
    public function gameChat(): GameChat
    {
        return new GameChat(new GameChatRepository($this->database()), $this->settings(), $this->wordFilter());
    }

    /*********************
     * SERVICES: CONTENT *
     *********************/

    /** Built when asked: the content repository. */
    public function content(): ContentRepository
    {
        return new ContentRepository($this->database());
    }

    /*************************
     * SERVICES: NEWSLETTERS *
     *************************/

    /**
     * Built when asked: newsletters and who still gets them (newsletters and
     * newsletter_recipients tables).
     */
    public function newsletters(): NewsletterRepository
    {
        return new NewsletterRepository($this->database());
    }

    /********************
     * SERVICES: SCHOOL *
     ********************/

    /**
     * Built when asked: classes and their members (school_classes and
     * school_class_members tables).
     */
    public function school(): SchoolRepository
    {
        return new SchoolRepository($this->database());
    }

    /*********************
     * SERVICES: CLASSES *
     *********************/

    /** Built when asked: the classes. */
    public function classes(): Classes
    {
        return new Classes($this->school(), $this->users(), $this->tokens(), $this->wordFilter());
    }

    /************************
     * SERVICES: API TOKENS *
     ************************/

    /** Built when asked: API tokens (api_tokens table). */
    public function apiTokens(): ApiTokenRepository
    {
        return new ApiTokenRepository($this->database());
    }

    /**********************
     * SERVICES: OWN DATA *
     **********************/

    /** Built when asked: the own data. */
    public function ownData(): OwnData
    {
        return new OwnData(
            new OwnDataRepository($this->database()),
            $this->users(),
            $this->play()->gameRepository(),
            $this->play()->gameEndings(),
            $this->avatars(),
        );
    }

    /*********************
     * SERVICES: ARCHIVE *
     *********************/

    /** Built when asked: moves old games out of the live tables. */
    public function archive(): Archive
    {
        return new Archive(new ArchiveRepository($this->database()), $this->settings(), $this->appRoot . '/storage/archives');
    }

    /********************
     * SERVICES: BACKUP *
     ********************/

    /** Built when asked: writes and restores backups. */
    public function backup(): Backup
    {
        return new Backup(new BackupRepository($this->database()), $this->settings());
    }

    /**************************
     * SERVICES: ERROR GROUPS *
     **************************/

    /** Built when asked: errors, grouped by kind (error_groups table). */
    public function errorGroups(): ErrorGroupRepository
    {
        return new ErrorGroupRepository($this->database());
    }

    /**************************
     * SERVICES: ERROR REPORT *
     **************************/

    /** Built when asked: the error report. */
    public function errorReport(): ErrorReport
    {
        return new ErrorReport($this->errorGroups(), $this->settings(), $this->appRoot . '/storage/logs', $this->appRoot);
    }

    /****************************
     * SERVICES: ADMIN MESSAGES *
     ****************************/

    /** Built when asked: messages to the admins (admin_messages table). */
    public function adminMessages(): AdminMessageRepository
    {
        return new AdminMessageRepository($this->database());
    }

    /*************************
     * SERVICES: ADMIN TASKS *
     *************************/

    /** Built when asked: the admins' tasks (admin_tasks table). */
    public function adminTasks(): AdminTaskRepository
    {
        return new AdminTaskRepository($this->database());
    }

    /*******************************
     * SERVICES: REMINDER SWITCHES *
     *******************************/

    /** Built when asked: which reminders are switched on (settings table). */
    public function reminderSwitches(): ReminderSwitches
    {
        return new ReminderSwitches($this->settings());
    }

    /******************************
     * SERVICES: REMINDER SOURCES *
     ******************************/

    /**
     * Everything that makes reminders. SessionReminderSource is still empty.
     *
     * @return list<ReminderSource> (PHPStan strict code check)
     */
    public function reminderSources(): array
    {
        return self::reminderSourcesFor(new ReminderRepository($this->database()));
    }

    /**********************************
     * SERVICES: REMINDER SOURCES FOR *
     **********************************/

    /**
     * The same list, for the job runner, which has no Services.
     *
     * @return list<ReminderSource> (PHPStan strict code check)
     */
    public static function reminderSourcesFor(ReminderRepository $repository): array
    {
        return [new TournamentReminderSource($repository), new SessionReminderSource()];
    }

    /***********************
     * SERVICES: WORK LIST *
     ***********************/

    /** Built when asked: the work list. */
    public function workList(): WorkList
    {
        return self::workListFor($this->database(), $this->settings(), $this->appRoot);
    }

    /***************************
     * SERVICES: WORK LIST FOR *
     ***************************/

    /** The work list, built from the database alone, for pages and for the summary job. */
    public static function workListFor(Database $database, SettingsRepository $settings, string $appRoot): WorkList
    {
        $errorGroups = new ErrorGroupRepository($database);
        $reminderRepository = new ReminderRepository($database);

        return new WorkList(
            new Backup(new BackupRepository($database), $settings),
            new ErrorReport($errorGroups, $settings, $appRoot . '/storage/logs', $appRoot),
            $errorGroups,
            new AdminMessageRepository($database),
            new AdminTaskRepository($database),
            $reminderRepository,
            self::reminderSourcesFor($reminderRepository),
            new ReminderSwitches($settings),
            new UserRepository($database),
            new Archive(new ArchiveRepository($database), $settings, $appRoot . '/storage/archives'),
            $settings,
        );
    }

    /*********************
     * SERVICES: LICHESS *
     *********************/

    /** The one door to lichess.org; it refuses while "external content" is off. */
    public function lichess(): LichessClient
    {
        $lockFolder = $this->appRoot . '/storage/logs';
        if (!is_dir($lockFolder)) {
            mkdir($lockFolder, 0775, true);
        }

        return new LichessClient(
            $this->switches(),
            $this->settings(),
            $lockFolder . '/lichess.lock',
            $this->now,
            $this->lichessTransport,
            $this->proxySettings(),
        );
    }

    /****************************
     * SERVICES: PROXY SETTINGS *
     ****************************/

    /** The proxy for outside requests. */
    public function proxySettings(): ProxySettings
    {
        return new ProxySettings($this->settings(), $this->secrets());
    }

    /*********************
     * SERVICES: SECRETS *
     *********************/

    /** Small encrypted secrets; the key lives in config/secret.key. */
    public function secrets(): SecretBox
    {
        return new SecretBox($this->appRoot . '/config/secret.key');
    }

    /*********************
     * SERVICES: STUDIES *
     *********************/

    /**
     * Built when asked: study themes and study games (study_themes and
     * study_games tables).
     */
    public function studies(): StudyRepository
    {
        return new StudyRepository($this->database());
    }

    /***************************
     * SERVICES: GAME ANALYSES *
     ***************************/

    /** Game analyses and reviews. */
    public function gameAnalyses(): GameAnalysisRepository
    {
        return new GameAnalysisRepository($this->database());
    }

    /********************************
     * SERVICES: OPENING BOOK LINES *
     ********************************/

    /**
     * The opening book's lines (book.json), for the review's "leaving the book", or [].
     *
     * @return array<string, mixed> (PHPStan strict code check)
     */
    public function openingBookLines(): array
    {
        $path = $this->appRoot . '/public/assets/engine/book/book.json';
        $text = is_file($path) ? file_get_contents($path) : false;
        $book = $text === false ? null : json_decode($text, true);

        $lines = [];
        foreach (is_array($book) && is_array($book['lines'] ?? null) ? $book['lines'] : [] as $moves => $continuations) {
            $lines[(string) $moves] = $continuations;
        }

        return $lines;
    }

    /********************
     * SERVICES: LADDER *
     ********************/

    /** The ladder's tables (migration 17). */
    public function ladder(): LadderRepository
    {
        return new LadderRepository($this->database());
    }

    /*************************
     * SERVICES: LADDER BOOK *
     *************************/

    /** The ladder's work across tables: first fill, lessons, final game. */
    public function ladderBook(): LadderBook
    {
        return new LadderBook($this->ladder(), $this->studyBoards(), $this->puzzleSet(), new StudyScanner($this->wordFilter()));
    }

    /**************************
     * SERVICES: STUDY BOARDS *
     **************************/

    /** Study boards with side lines. */
    public function studyBoards(): StudyBoardRepository
    {
        return new StudyBoardRepository($this->database());
    }

    /**************************
     * SERVICES: STUDY IMPORT *
     **************************/

    /** Built when asked: the study import. */
    public function studyImport(): StudyImport
    {
        return new StudyImport(
            $this->lichess(),
            new ContentScanner($this->wordFilter()),
            $this->studies(),
            $this->auditLog(),
            $this->request->clientIp,
            StudyImport::maxOwnGamesIn($this->settings()),
        );
    }

    /************************
     * SERVICES: PUZZLE SET *
     ************************/

    /** Built when asked: the puzzles that come with phpChess. */
    public function puzzleSet(): PuzzleSet
    {
        return new PuzzleSet();
    }

    /********************
     * SERVICES: MAILER *
     ********************/

    /** The mailer chosen on the mail settings page: the log file (default) or SMTP. */
    public function mailer(): Mailer
    {
        if ($this->mailerOverride !== null) {
            return $this->mailerOverride;
        }
        if ($this->mailer !== null) {
            return $this->mailer;
        }

        return $this->mailer = self::mailerFromSettings($this->settings(), $this->appRoot);
    }

    /**********************************
     * SERVICES: MAILER FROM SETTINGS *
     **********************************/

    /**
     * The mailer the settings choose, for a request and for the background
     * jobs alike: the log file (default) or SMTP. Without a sender address
     * set, it is "noreply@" and the site's stored server name.
     */
    public static function mailerFromSettings(SettingsRepository $settings, string $appRoot): Mailer
    {
        $fromAddress = $settings->getString('mail.from_address', self::defaultFromAddress($settings));

        if ($settings->getString('mail.transport', 'log') === 'smtp') {
            return new SmtpMailer(
                $settings->getString('mail.smtp_host'),
                $settings->getInt('mail.smtp_port', 587),
                $settings->getString('mail.smtp_username'),
                $settings->getString('mail.smtp_password'),
                $settings->getString('mail.smtp_encryption', 'tls'),
                $fromAddress,
                $settings->getString('site.name', 'phpChess'),
            );
        }

        return new LogFileMailer($appRoot . '/storage/logs/mail.log', $fromAddress);
    }

    /**********************************
     * SERVICES: DEFAULT FROM ADDRESS *
     **********************************/

    /**
     * "noreply@" and the server name of the site's stored address, for the
     * mail settings page and the mailer when no sender address is set.
     */
    public static function defaultFromAddress(SettingsRepository $settings): string
    {
        $host = (new SiteAddress($settings))->host();

        return 'noreply@' . ($host === '' ? 'localhost' : $host);
    }

    /************************
     * SERVICES: TRANSLATOR *
     ************************/

    /** The Translator in the user's language, else the site's, else English. */
    public function translator(): Translator
    {
        if ($this->translator !== null) {
            return $this->translator;
        }

        $language = $this->settings()->getString('site.language', Translator::FALLBACK_LANGUAGE);
        $user = $this->authentication()->currentUser();
        if ($user !== null) {
            $language = $this->preferenceRepository()->findForUser($user->id)->language;
        }

        return $this->translator = new Translator($this->appRoot . '/lang', $language);
    }

    /******************
     * SERVICES: SKIN *
     ******************/

    /** The site's skin (setting look.skin); the default skin when that one is broken. */
    public function skin(): Skin
    {
        if ($this->skin !== null) {
            return $this->skin;
        }

        $skinsFolder = $this->appRoot . '/skins';
        try {
            return $this->skin = Skin::load($skinsFolder, $this->settings()->getString('look.skin', 'default'));
        } catch (RuntimeException) {
            return $this->skin = Skin::load($skinsFolder, 'default');
        }
    }

    /**********************
     * SERVICES: TEMPLATE *
     **********************/

    /** Built when asked: renders the templates. */
    public function template(): Template
    {
        return new Template($this->appRoot . '/templates');
    }

    /*******************
     * SERVICES: PAGES *
     *******************/

    /** Built once per request: the page renderer. */
    public function pages(): PageRenderer
    {
        return $this->pages ??= new PageRenderer(
            $this->template(),
            $this->translator(),
            $this->session,
            $this->csrf,
            $this->skin(),
            $this->settings()->getString('site.name', 'phpChess'),
            $this->authentication()->currentUser(),
            $this->currentPreferences(),
            $this->myMoveCount(),
            $this->unreadMessageCount(),
            $this->serverMessage(),
            [
                'messages' => $this->switches()->isOn(FeatureSwitches::DIRECT_MESSAGES),
                'school' => $this->switches()->isOn(FeatureSwitches::SCHOOL_MODE),
                'players' => $this->switches()->isOn(FeatureSwitches::PLAYER_LIST_VISIBILITY),
                'push' => $this->switches()->isOn(FeatureSwitches::PUSH_NOTIFICATIONS),
            ],
            $this->endCardTutor(),
            $this->currentMoveList(),
            $this->currentReviewTutorPlace(),
            $this->currentMoveSpeed(),
        );
    }

    /******************************
     * SERVICES: HELPERS OF PAGES *
     ******************************/

    /** The viewer's move speed in tenths of a second; one second for guests. */
    private function currentMoveSpeed(): int
    {
        $user = $this->authentication()->currentUser();

        return $user === null ? 10 : $this->preferenceRepository()->moveSpeed($user->id);
    }

    /** Where the viewer wants the review's tutor; "above" for guests. */
    private function currentReviewTutorPlace(): string
    {
        $user = $this->authentication()->currentUser();

        return $user === null ? 'above' : $this->preferenceRepository()->reviewTutorPlace($user->id);
    }

    /** The viewer's move list preference; "auto" for guests. */
    private function currentMoveList(): string
    {
        $user = $this->authentication()->currentUser();

        return $user === null ? 'auto' : $this->preferenceRepository()->moveList($user->id);
    }

    /** The tutor whose face ends every activity: the player's own pick, else the site's. */
    private function endCardTutor(): int
    {
        $tutor = new Tutor($this->settings());
        $user = $this->authentication()->currentUser();

        return $user === null ? $tutor->siteTutor() : $tutor->tutorFor($user->id);
    }

    /****************************
     * SERVICES: SERVER MESSAGE *
     ****************************/

    /**
     * The newest published server message, shown on every page; null when there is none.
     *
     * @return array{id: int, title: string, body: string}|null (PHPStan strict code check)
     */
    public function serverMessage(): ?array
    {
        $newest = $this->content()->listKind(ContentRepository::SERVER_MESSAGE, true, 1)[0] ?? null;

        return $newest === null ? null : ['id' => $newest['id'], 'title' => $newest['title'], 'body' => $newest['body']];
    }
}
