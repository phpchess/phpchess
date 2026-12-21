<?php

declare(strict_types=1);

namespace PhpChess\Kernel;

use PhpChess\Domain\Tournament\LeagueDivisions;
use PhpChess\Domain\Tournament\RoundPairing;
use PhpChess\Domain\Tournament\RoundSchedule;
use PhpChess\Domain\Tournament\TournamentAccess;
use PhpChess\Domain\Tournament\TournamentDesk;
use PhpChess\Domain\Tournament\TournamentReminders;
use PhpChess\Domain\Tournament\TournamentRounds;
use PhpChess\Domain\Tournament\Tournaments;
use PhpChess\Infra\Database;
use PhpChess\Infra\Identity\UserRepository;
use PhpChess\Infra\Tournament\TournamentRepository;

/**
 * Builds the tournament services (Tour-1) from the play services.
 *
 * Like PlayParts: a web request (Services) and the job runner
 * (Kernel::jobRunner) need the same tournament services, so they are put
 * together by hand in this one place.
 */
final class TournamentParts
{
    public function __construct(
        private readonly Database $database,
        private readonly PlayParts $play,
    ) {
    }

    public function repository(): TournamentRepository
    {
        return new TournamentRepository($this->database);
    }

    public function access(): TournamentAccess
    {
        return new TournamentAccess($this->repository());
    }

    public function tournaments(): Tournaments
    {
        return new Tournaments($this->repository(), $this->access(), $this->play->playLimits(), $this->play->gameEndings(), new UserRepository($this->database), $this->play->computerGames());
    }

    public function reminders(): TournamentReminders
    {
        return new TournamentReminders($this->repository(), $this->play->noticeRepository());
    }

    public function rounds(): TournamentRounds
    {
        return new TournamentRounds($this->database, $this->repository(), $this->play->games(), $this->play->gameEndings(), $this->play->gameRepository(), $this->play->ratings(), $this->access(), $this->pairing(), $this->schedule());
    }

    /** Works out who plays whom in a round. */
    public function pairing(): RoundPairing
    {
        return new RoundPairing($this->repository());
    }

    /** When the rounds happen: calendar, check-in, planned starts. */
    public function schedule(): RoundSchedule
    {
        return new RoundSchedule($this->repository());
    }

    public function desk(): TournamentDesk
    {
        return new TournamentDesk($this->repository(), $this->access(), $this->rounds(), $this->play->gameEndings(), $this->play->gameRepository(), new UserRepository($this->database));
    }

    public function league(): LeagueDivisions
    {
        return new LeagueDivisions($this->repository(), $this->access(), $this->pairing());
    }
}
