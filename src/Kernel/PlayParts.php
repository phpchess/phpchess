<?php

/*******************************************************
 * BUILDS THE PLAY SERVICES FROM A DATABASE CONNECTION *
 *******************************************************/

declare(strict_types=1);

namespace PhpChess\Kernel;

use PhpChess\Domain\Computer\ComputerGames;
use PhpChess\Domain\Computer\ComputerPlayers;
use PhpChess\Domain\Notify\Notices;
use PhpChess\Domain\Play\Challenges;
use PhpChess\Domain\Play\GameEndings;
use PhpChess\Domain\Play\GamePace;
use PhpChess\Domain\Play\Games;
use PhpChess\Domain\Play\LockedGames;
use PhpChess\Domain\Play\PlayLimits;
use PhpChess\Domain\Play\Vacations;
use PhpChess\Domain\Rating\Ratings;
use PhpChess\Domain\School\ClassRules;
use PhpChess\Domain\Tournament\TournamentResults;
use PhpChess\Domain\System\FeatureSwitches;
use PhpChess\Infra\Computer\ComputerAccountRepository;
use PhpChess\Infra\Computer\HeldMoveRepository;
use PhpChess\Infra\Identity\UserRepository;
use PhpChess\Infra\School\SchoolRepository;
use PhpChess\Infra\Database;
use PhpChess\Infra\Notify\NoticeRepository;
use PhpChess\Infra\Play\ChallengeRepository;
use PhpChess\Infra\Play\GameRepository;
use PhpChess\Infra\Play\VacationRepository;
use PhpChess\Infra\Rating\RatingRepository;
use PhpChess\Infra\System\SettingsRepository;
use PhpChess\Infra\Tournament\TournamentRepository;

/**
 * Builds the play services from a database connection.
 *
 * Both a web request (Services) and the background jobs (Kernel::jobRunner)
 * need the same Games, Challenges and Ratings; this class puts them
 * together by hand in one place, so the two can't drift apart.
 *
 * Used by Kernel, Services and TournamentParts.
 */
final class PlayParts
{
    private ?Games $games = null;
    private ?GameEndings $gameEndings = null;

    public function __construct(
        private readonly Database $database, // the database connection
        private readonly SettingsRepository $settings, // reads and writes the site settings (settings table)
    ) {
    }

    /*******************************
     * PLAY PARTS: GAME REPOSITORY *
     *******************************/

    /** Built when asked: the games and their moves (games and moves tables). */
    public function gameRepository(): GameRepository
    {
        return new GameRepository($this->database);
    }

    /************************************
     * PLAY PARTS: CHALLENGE REPOSITORY *
     ************************************/

    /** Built when asked: the challenges table. */
    public function challengeRepository(): ChallengeRepository
    {
        return new ChallengeRepository($this->database);
    }

    /*********************************
     * PLAY PARTS: NOTICE REPOSITORY *
     *********************************/

    /** Built when asked: notices to members (notices table). */
    public function noticeRepository(): NoticeRepository
    {
        return new NoticeRepository($this->database);
    }

    /*********************************
     * PLAY PARTS: RATING REPOSITORY *
     *********************************/

    /**
     * Built when asked: ratings and their history (ratings and
     * rating_history tables).
     */
    public function ratingRepository(): RatingRepository
    {
        return new RatingRepository($this->database);
    }

    /***********************
     * PLAY PARTS: RATINGS *
     ***********************/

    /** Built when asked: the ratings. */
    public function ratings(): Ratings
    {
        return new Ratings($this->ratingRepository(), $this->settings);
    }

    /***********************
     * PLAY PARTS: NOTICES *
     ***********************/

    /** Built when asked: the notices. */
    public function notices(): Notices
    {
        return new Notices($this->noticeRepository());
    }

    /*********************
     * PLAY PARTS: GAMES *
     *********************/

    /** Starts games and plays moves. */
    public function games(): Games
    {
        return $this->games ??= new Games(
            $this->database,
            $this->gameRepository(),
            $this->lockedGames(),
            new VacationRepository($this->database),
            $this->gameEndings(),
            $this->playLimits(),
            $this->notices(),
            $this->classRules(),
        );
    }

    /****************************
     * PLAY PARTS: GAME ENDINGS *
     ****************************/

    /** Ends games: resign, draws, abort, time, an admin's or organiser's decision. */
    public function gameEndings(): GameEndings
    {
        return $this->gameEndings ??= new GameEndings(
            $this->database,
            $this->gameRepository(),
            $this->lockedGames(),
            new VacationRepository($this->database),
            new ComputerAccountRepository($this->database),
            $this->ratings(),
            $this->notices(),
            $this->settings,
            new TournamentResults(new TournamentRepository($this->database)),
        );
    }

    /*************************
     * PLAY PARTS: GAME PACE *
     *************************/

    /** Changes the pace of running games and works out deadlines again. */
    public function gamePace(): GamePace
    {
        return new GamePace($this->database, $this->gameRepository(), $this->lockedGames(), new VacationRepository($this->database), $this->playLimits());
    }

    /***************************
     * PLAY PARTS: PLAY LIMITS *
     ***************************/

    /** The admin's limits on playing: time controls, days per move, live games. */
    public function playLimits(): PlayLimits
    {
        return new PlayLimits($this->gameRepository(), $this->settings);
    }

    /****************************
     * PLAY PARTS: LOCKED GAMES *
     ****************************/

    /** Locks a game for one of its players. */
    public function lockedGames(): LockedGames
    {
        return new LockedGames($this->gameRepository());
    }

    /***************************
     * PLAY PARTS: CLASS RULES *
     ***************************/

    /** Who may play and write to whom in school mode. */
    public function classRules(): ClassRules
    {
        return new ClassRules(new SchoolRepository($this->database), new UserRepository($this->database), new FeatureSwitches($this->settings));
    }

    /**************************
     * PLAY PARTS: CHALLENGES *
     **************************/

    /** Built when asked: the challenges. */
    public function challenges(): Challenges
    {
        return new Challenges($this->database, $this->challengeRepository(), $this->games(), $this->playLimits(), $this->notices(), $this->settings);
    }

    /*************************
     * PLAY PARTS: VACATIONS *
     *************************/

    /** Built when asked: the vacations. */
    public function vacations(): Vacations
    {
        return new Vacations(new VacationRepository($this->database), $this->gamePace());
    }

    /******************************
     * PLAY PARTS: COMPUTER GAMES *
     ******************************/

    /** Games against the computer players. */
    public function computerGames(): ComputerGames
    {
        return new ComputerGames(new ComputerPlayers(), new ComputerAccountRepository($this->database), $this->gameRepository(), $this->games(), $this->playLimits(), new HeldMoveRepository($this->database));
    }
}
