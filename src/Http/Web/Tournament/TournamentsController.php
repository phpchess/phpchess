<?php

/************************************
 * THE TOURNAMENT PAGES FOR PLAYERS *
 ************************************/

declare(strict_types=1);

namespace PhpChess\Http\Web\Tournament;

use PhpChess\Domain\ActionRefused;
use PhpChess\Domain\Chess\Pgn;
use PhpChess\Domain\Tournament\IcsCalendar;
use PhpChess\Domain\Tournament\Tournament;
use PhpChess\Http\Request;
use PhpChess\Http\Response;
use PhpChess\Http\Web\MemberPages;
use PhpChess\Kernel\Services;

/**
 * Called by the router. The tournament pages for players and watchers.
 *
 *   GET  /tournaments                         the list: my tournaments, open for joining, running, finished
 *   GET  /tournaments/{id}                    one tournament; ?view= overview, standings, rounds, table, calendar, log
 *   GET  /tournaments/{id}/calendar.ics       the calendar for phones and calendar programs
 *   POST /tournaments/{id}/check-in           check in for the next round
 *   GET  /tournaments/{id}/pgn                every finished game as one PGN file
 *   GET  /tournaments/invite/{token}          the invitation page of an invite-only tournament
 *   POST /tournaments/{id}/join               join (open, or with the invitation token)
 *   POST /tournaments/{id}/leave              leave before the start
 *   POST /tournaments/{id}/absence            "I will be away in round N" (or back again)
 *   POST /tournaments/{id}/withdraw           leave a running tournament
 *   POST /tournaments/{id}/boards/{board}/dispute   ask the organiser to look at a game
 *
 * Every page first calls TournamentRounds::tick(), so a round that is due
 * moves on when someone looks, without waiting for the job runner.
 * Closed tournaments answer 404 to members who are not part of them.
 */
final class TournamentsController
{
    public function __construct(
        private readonly Services $services,     // every service of the site, built on first use
        private readonly TournamentPages $pages, // the logged-in member, texts, notices and the access checks for tournament pages
    ) {
    }

    /******************************
     * TOURNAMENT PAGES: THE LIST *
     ******************************/

    /**
     * GET /tournaments: my tournaments, those open for joining, running and
     * finished.
     */
    public function list(Request $request): Response
    {
        $user = $this->pages->user();
        $repository = $this->services->tournaments()->repository();
        $access = $this->services->tournaments()->access();
        $mine = [];
        foreach ($repository->tournamentIdsOf($user->id) as $tournamentId) {
            $tournament = $repository->find($tournamentId);
            if ($tournament !== null) {
                $mine[$tournament->id] = $tournament;
            }
        }
        $visible = fn (Tournament $tournament): bool => !isset($mine[$tournament->id]) && $access->maySee($tournament, $user);

        return $this->pages->render($request, 'tournaments/list', $this->pages->text('tournament.list_title'), [
            'mine' => array_values($mine),
            'open' => array_values(array_filter($repository->listByStatus([Tournament::STATUS_REGISTRATION]), $visible)),
            'running' => array_values(array_filter($repository->listByStatus([Tournament::STATUS_RUNNING]), $visible)),
            'finished' => array_values(array_filter($repository->listByStatus([Tournament::STATUS_FINISHED], 30), $visible)),
            'mayCreate' => $access->mayCreate($user),
        ]);
    }

    /************************************
     * TOURNAMENT PAGES: ONE TOURNAMENT *
     ************************************/

    /**
     * GET /tournaments/{id}: one tournament; ?view= overview, standings,
     * rounds, table, calendar or log. 404 when the member may not see it.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function show(Request $request, array $parts): Response
    {
        $tournament = $this->pages->visibleTournament($parts);
        if ($tournament === null) {
            return $this->pages->notFound($request);
        }
        if ($tournament->isRunning()) {
            $this->services->tournaments()->rounds()->tick($tournament->id, $this->services->now);
            $tournament = $this->services->tournaments()->repository()->find($tournament->id) ?? $tournament;
        }
        $user = $this->pages->user();
        $view = $request->queryValue('view', 'overview');
        if (!in_array($view, ['overview', 'standings', 'rounds', 'table', 'calendar', 'log'], true)) {
            $view = 'overview';
        }
        $data = (new TournamentView($this->services))->of($tournament, $user->id);

        return $this->pages->render($request, 'tournaments/show', $tournament->name, [
            'tournament' => $tournament,
            'view' => $view,
            'data' => $data,
            'viewerId' => $user->id,
            'isManager' => $this->services->tournaments()->access()->mayManage($tournament, $user),
            'inviteToken' => '',
        ] + $this->calendarParts($tournament, count($this->services->tournaments()->repository()->players($tournament->id)), $user->id));
    }

    /*****************************************
     * TOURNAMENT PAGES: THE INVITATION PAGE *
     *****************************************/

    /**
     * The page an invitation link opens: the tournament with a "Join" button.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function invitation(Request $request, array $parts): Response
    {
        $token = $parts['token'] ?? '';
        $tournament = preg_match('/^[a-f0-9]{32}$/', $token) === 1 ? $this->services->tournaments()->repository()->findByInviteToken($token) : null;
        if ($tournament === null) {
            return $this->pages->notFound($request);
        }
        $user = $this->pages->user();
        $data = (new TournamentView($this->services))->of($tournament, $user->id);

        return $this->pages->render($request, 'tournaments/show', $tournament->name, [
            'tournament' => $tournament,
            'view' => 'overview',
            'data' => $data,
            'viewerId' => $user->id,
            'isManager' => $this->services->tournaments()->access()->mayManage($tournament, $user),
            'inviteToken' => $token,
        ] + $this->calendarParts($tournament, count($this->services->tournaments()->repository()->players($tournament->id)), $user->id));
    }

    /**
     * The calendar and the check-in window for the tournament page.
     *
     * @return array{calendarRounds: list<array{round: int, start: int, deadline: int, isActual: bool}>, checkIn: array{round: int, closesAt: int, isCheckedIn: bool}|null} (PHPStan strict code check)
     */
    private function calendarParts(Tournament $tournament, int $playerCount, int $viewerId): array
    {
        $schedule = $this->services->tournaments()->schedule();
        $window = $schedule->checkInWindow($tournament, $this->services->now);
        $checkIn = null;
        if ($window !== null) {
            $checkedIn = $this->services->tournaments()->repository()->checkedIn($tournament->id, $window['round']);
            $checkIn = $window + ['isCheckedIn' => in_array($viewerId, $checkedIn, true)];
        }

        return [
            // Before the start the players so far decide the round count (at least 2).
            'calendarRounds' => $schedule->calendarOf($tournament, max(2, $playerCount)),
            'checkIn' => $checkIn,
        ];
    }

    /***************************************
     * TOURNAMENT PAGES: THE CALENDAR FILE *
     ***************************************/

    /**
     * The calendar as an .ics file for phones and calendar programs.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function calendarFile(Request $request, array $parts): Response
    {
        $tournament = $this->pages->visibleTournament($parts);
        if ($tournament === null) {
            return $this->pages->notFound($request);
        }
        $playerCount = count($this->services->tournaments()->repository()->players($tournament->id));
        $rounds = $this->services->tournaments()->schedule()->calendarOf($tournament, $playerCount);
        $url = $this->services->siteAddress()->url() . '/tournaments/' . $tournament->id;
        $body = IcsCalendar::of($tournament->name, $tournament->id, $rounds, $url, $this->services->siteAddress()->host(), $this->services->now);

        return new Response(200, $body, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="tournament-' . $tournament->id . '.ics"',
        ]);
    }

    /******************************
     * TOURNAMENT PAGES: CHECK IN *
     ******************************/

    /**
     * A player checks in for the next round.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function checkIn(Request $request, array $parts): Response
    {
        $tournament = $this->pages->visibleTournament($parts);
        if ($tournament === null) {
            return $this->pages->notFound($request);
        }
        $round = (int) $request->formValue('round');

        return $this->pages->run($request, '/tournaments/' . $tournament->id, 'tournament.checked_in_done', function () use ($tournament, $round): void {
            $window = $this->services->tournaments()->schedule()->checkInWindow($tournament, $this->services->now);
            if ($window === null || $window['round'] !== $round) {
                throw new ActionRefused('tournament.check_in_closed');
            }
            $this->services->tournaments()->tournaments()->checkIn($tournament, $this->pages->user(), $round, $this->services->now);
        });
    }

    /**************************************
     * TOURNAMENT PAGES: ALL GAMES AS PGN *
     **************************************/

    /**
     * Every finished game of the tournament as one PGN file.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function pgn(Request $request, array $parts): Response
    {
        $tournament = $this->pages->visibleTournament($parts);
        if ($tournament === null) {
            return $this->pages->notFound($request);
        }
        $pairings = $this->services->tournaments()->repository()->pairings($tournament->id);
        $playerIds = [];
        $gameIds = [];
        foreach ($pairings as $pairing) {
            if ($pairing->gameId !== null && $pairing->counts()) {
                $gameIds[] = $pairing->gameId;
            }
            $playerIds[] = $pairing->whiteId;
            if ($pairing->blackId !== null) {
                $playerIds[] = $pairing->blackId;
            }
        }
        $names = $this->services->users()->usernamesOf(array_values(array_unique($playerIds)));
        // All games and all moves are read at once, not game by game.
        $games = $this->services->play()->gameRepository()->findMany($gameIds);
        $sanMoves = $this->services->play()->gameRepository()->sanMovesOf($gameIds);
        $texts = [];
        foreach ($pairings as $pairing) {
            $game = $pairing->gameId !== null && $pairing->counts() ? ($games[$pairing->gameId] ?? null) : null;
            if ($game === null || $game->isRunning()) {
                continue;
            }
            $texts[] = Pgn::write([
                'Event' => $tournament->name,
                'Site' => $this->services->siteAddress()->url() . '/tournaments/' . $tournament->id,
                'Date' => gmdate('Y.m.d', $game->startedAt),
                'Round' => $pairing->round . '.' . $pairing->board . ($pairing->gameNumber > 1 ? '.' . $pairing->gameNumber : ''),
                'White' => $names[$game->whiteId] ?? '?',
                'Black' => $names[$game->blackId] ?? '?',
                'Result' => $game->pgnResult(),
            ], $game->startFen, $sanMoves[$game->id] ?? []);
        }

        return new Response(200, implode("\n", $texts), [
            'Content-Type' => 'application/x-chess-pgn; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="tournament-' . $tournament->id . '.pgn"',
        ]);
    }

    /**************************
     * TOURNAMENT PAGES: JOIN *
     **************************/

    /**
     * POST /tournaments/{id}/join: joins an open tournament, or an invite-only
     * one with the invitation token.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function join(Request $request, array $parts): Response
    {
        $tournament = $this->services->tournaments()->repository()->find(MemberPages::idFrom($parts));
        if ($tournament === null) {
            return $this->pages->notFound($request);
        }
        $token = $request->formValue('token');
        if ($tournament->isClosed() && $token === '' && !$this->services->tournaments()->access()->maySee($tournament, $this->pages->user())) {
            return $this->pages->notFound($request);
        }

        return $this->pages->run($request, '/tournaments/' . $tournament->id, 'tournament.joined', function () use ($tournament, $token): void {
            $this->services->tournaments()->tournaments()->join($tournament, $this->pages->user(), $this->services->now, $token);
        });
    }

    /***************************
     * TOURNAMENT PAGES: LEAVE *
     ***************************/

    /**
     * POST /tournaments/{id}/leave: leaves before the start.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function leave(Request $request, array $parts): Response
    {
        $tournament = $this->pages->visibleTournament($parts);
        if ($tournament === null) {
            return $this->pages->notFound($request);
        }

        return $this->pages->run($request, '/tournaments/' . $tournament->id, 'tournament.left', function () use ($tournament): void {
            $this->services->tournaments()->tournaments()->leave($tournament, $this->pages->user(), $this->services->now);
        });
    }

    /**************************************
     * TOURNAMENT PAGES: AWAY FOR A ROUND *
     **************************************/

    /**
     * POST /tournaments/{id}/absence: "I will be away in round N", or back
     * again.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function absence(Request $request, array $parts): Response
    {
        $tournament = $this->pages->visibleTournament($parts);
        if ($tournament === null) {
            return $this->pages->notFound($request);
        }
        $user = $this->pages->user();
        $userId = (int) $request->formValue('user_id', (string) $user->id);
        $round = (int) $request->formValue('round');
        $isAway = $request->formValue('away') === 'yes';
        $back = $request->formValue('back') === 'manage' ? '/tournaments/' . $tournament->id . '/manage' : '/tournaments/' . $tournament->id;

        return $this->pages->run($request, $back, $isAway ? 'tournament.absence_saved' : 'tournament.absence_removed', function () use ($tournament, $user, $userId, $round, $isAway): void {
            $this->services->tournaments()->desk()->setAbsent($tournament, $user, $userId, $round, $isAway, $this->services->now);
        });
    }

    /******************************
     * TOURNAMENT PAGES: WITHDRAW *
     ******************************/

    /**
     * POST /tournaments/{id}/withdraw: leaves a running tournament.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function withdraw(Request $request, array $parts): Response
    {
        $tournament = $this->pages->visibleTournament($parts);
        if ($tournament === null) {
            return $this->pages->notFound($request);
        }
        $user = $this->pages->user();

        return $this->pages->run($request, '/tournaments/' . $tournament->id, 'tournament.withdrawn', function () use ($tournament, $user): void {
            $this->services->tournaments()->desk()->withdraw($tournament, $user, $user->id, $this->services->now);
        });
    }

    /***************************************
     * TOURNAMENT PAGES: ASK THE ORGANISER *
     ***************************************/

    /**
     * POST /tournaments/{id}/boards/{board}/dispute: asks the organiser to
     * look at a game.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function dispute(Request $request, array $parts): Response
    {
        $tournament = $this->pages->visibleTournament($parts);
        if ($tournament === null) {
            return $this->pages->notFound($request);
        }
        $pairingId = MemberPages::idFrom($parts, 'board');

        return $this->pages->run($request, '/tournaments/' . $tournament->id . '?view=rounds', 'tournament.dispute_sent', function () use ($tournament, $pairingId, $request): void {
            $this->services->tournaments()->desk()->raiseDispute($tournament, $this->pages->user(), $pairingId, $request->formValue('reason'), $this->services->now);
        });
    }
}
