<?php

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
 * Builds the play services (Play-1) from a database connection.
 *
 * Both a web request (Services) and the background jobs (Kernel::jobRunner)
 * need the same Games, Challenges and Ratings; this class puts them
 * together by hand in one place, so the two can't drift apart.
 */
final class PlayParts
{
    private ?Games $games = null;
    private ?GameEndings $gameEndings = null;

    public function __construct(
        private readonly Database $database,
        private readonly SettingsRepository $settings,
    ) {
    }

    public function gameRepository(): GameRepository
    {
        return new GameRepository($this->database);
    }

    public function challengeRepository(): ChallengeRepository
    {
        return new ChallengeRepository($this->database);
    }

    public function noticeRepository(): NoticeRepository
    {
        return new NoticeRepository($this->database);
    }

    public function ratingRepository(): RatingRepository
    {
        return new RatingRepository($this->database);
    }

    public function ratings(): Ratings
    {
        return new Ratings($this->ratingRepository(), $this->settings);
    }

    public function notices(): Notices
    {
        return new Notices($this->noticeRepository());
    }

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

    /** Changes the pace of running games and works out deadlines again. */
    public function gamePace(): GamePace
    {
        return new GamePace($this->database, $this->gameRepository(), $this->lockedGames(), new VacationRepository($this->database), $this->playLimits());
    }

    /** The admin's limits on playing: time controls, days per move, live games. */
    public function playLimits(): PlayLimits
    {
        return new PlayLimits($this->gameRepository(), $this->settings);
    }

    /** Locks a game for one of its players. */
    public function lockedGames(): LockedGames
    {
        return new LockedGames($this->gameRepository());
    }

    /** Who may play and write to whom in school mode (SCH-05). */
    public function classRules(): ClassRules
    {
        return new ClassRules(new SchoolRepository($this->database), new UserRepository($this->database), new FeatureSwitches($this->settings));
    }

    public function challenges(): Challenges
    {
        return new Challenges($this->database, $this->challengeRepository(), $this->games(), $this->playLimits(), $this->notices(), $this->settings);
    }

    public function vacations(): Vacations
    {
        return new Vacations(new VacationRepository($this->database), $this->gamePace());
    }

    /** Games against the computer players (Engine-1, CP-06). */
    public function computerGames(): ComputerGames
    {
        return new ComputerGames(new ComputerPlayers(), new ComputerAccountRepository($this->database), $this->gameRepository(), $this->games(), $this->playLimits(), new HeldMoveRepository($this->database));
    }
}
