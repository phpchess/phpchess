<?php

/******************
 * THE GAME PAGES *
 ******************/

declare(strict_types=1);

namespace PhpChess\Http\Web\Play;

use PhpChess\Domain\ActionRefused;
use PhpChess\Domain\Chess\Pgn;
use PhpChess\Domain\Community\GameChat;
use PhpChess\Domain\Ladder\Ladder;
use PhpChess\Domain\Ladder\LadderBook;
use PhpChess\Domain\Play\GameEndings;
use PhpChess\Domain\Play\GamePace;
use PhpChess\Domain\System\FeatureSwitches;
use PhpChess\Domain\Play\Game;
use PhpChess\Domain\Play\Games;
use PhpChess\Domain\Play\PlayRefused;
use PhpChess\Domain\Rating\Ratings;
use PhpChess\Domain\Review\Tutor;
use PhpChess\Http\GamePoll;
use PhpChess\Http\GameStateJson;
use PhpChess\Http\Request;
use PhpChess\Http\Response;
use PhpChess\Http\Web\MemberPages;
use PhpChess\Kernel\Services;

/**
 * Called by the router for members: the board, its live updates, moves and
 * the game buttons, the archive, watching, the game chat and PGN export.
 * Games keeps the rules and checks again that the game is the player's;
 * this controller only reads the form and chooses the answer. A POST from
 * the board script asks for JSON (header Accept: application/json) and
 * gets the new state; a plain form (no script, or the keyboard field) is
 * sent back to the board page.
 *   GET  /games                        my running and finished games (the archive)
 *   GET  /games/watch                  running games of everyone (switch "player list visibility")
 *   GET  /games/{id}                   the board, move list, clock and buttons
 *   GET  /games/{id}/parts             the status line, buttons and offers as HTML
 *   GET  /games/{id}/state?since=N&v=V the game as JSON for the board's polling
 *   GET  /games/{id}/pgn               the game as a PGN file
 *   POST /games/{id}/move              one move: fields ply and move (UCI or SAN)
 *   POST /games/{id}/computer-move     the computer's move, from the engine in the browser
 *   POST /games/{id}/resign | draw/offer | draw/accept | draw/decline | abort | abort/request | rematch
 *   POST /games/{id}/premove           a premove while the opponent thinks: fields ply and move
 *   POST /games/{id}/premove/clear     takes the premove back
 *   POST /games/{id}/pace/offer        proposes a new pace: field pace, "10+5" or "3d"
 *   POST /games/{id}/pace/accept | pace/decline
 *   POST /games/{id}/chat              a line in the game chat
 */
final class GameController
{
    public function __construct(
        private readonly Services $services, // every service of the site, built on first use
        private readonly PlayPages $pages,   // the logged-in player, texts and notices for play pages
    ) {
    }

    /***********************
     * GAME PAGE: MY GAMES *
     ***********************/

    /** GET /games: my games, running first, then the archive of finished ones. */
    public function myGames(Request $request): Response
    {
        $user = $this->pages->user();
        $games = $this->services->play()->gameRepository();
        $running = $games->listForPlayer($user->id, Game::STATE_RUNNING);
        $finished = $games->listForPlayer($user->id, Game::STATE_FINISHED);

        return $this->services->pages()->render($request, 'play/games', $this->pages->text('games.title'), [
            'runningGames' => $running,
            'finishedGames' => $finished,
            'usernames' => $this->usernamesFor([...$running, ...$finished]),
            'viewerId' => $user->id,
        ]);
    }

    /*****************************
     * GAME PAGE: GAMES TO WATCH *
     *****************************/

    /** GET /games/watch: running games of everyone, to watch. */
    public function watchList(Request $request): Response
    {
        $games = $this->services->play()->gameRepository()->listAll(Game::STATE_RUNNING);

        return $this->services->pages()->render($request, 'play/watch', $this->pages->text('watch.title'), [
            'games' => $games,
            'usernames' => $this->usernamesFor($games),
        ]);
    }

    /************************
     * GAME PAGE: THE BOARD *
     ************************/

    /**
     * GET /games/{id}: the board, move list, clock and buttons, with the
     * chat, the computer or tutor side and the tournament line when they
     * apply. Opening it marks the game seen and its notices read for a
     * player; a game the user may not watch is not found.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function show(Request $request, array $parts): Response
    {
        $user = $this->pages->user();
        $game = $this->services->play()->gameRepository()->find(MemberPages::idFrom($parts));
        if ($game === null || !$this->pages->mayWatch($game, $user)) {
            return $this->pages->notFound($request);
        }
        $now = $this->services->now;
        if ($game->isPlayer($user->id)) {
            $this->services->play()->games()->markSeen($game, $user->id, $now);
            $this->services->play()->noticeRepository()->markGameRead($user->id, $game->id, $now);
        }

        $moves = $this->services->play()->gameRepository()->moves($game->id);
        $usernames = $this->usernamesFor([$game]);
        $ratings = $this->services->play()->ratings();
        $state = GameStateJson::of($game, $moves, $usernames, $user->id, $this->services->nowMs());

        return $this->services->pages()->render($request, 'play/game', $this->pages->text('game.title', [
            'white' => $usernames[$game->whiteId] ?? '?',
            'black' => $usernames[$game->blackId] ?? '?',
        ]), [
            'game' => $game,
            'moves' => $moves,
            'usernames' => $usernames,
            'viewerId' => $user->id,
            'stateJson' => json_encode($state, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'canAbort' => $game->isPlayer($user->id) && GameEndings::canStillAbort($game),
            'abortRule' => $this->services->play()->gameEndings()->abortRule(),
            'whiteRating' => $ratings->shownRating($game->whiteId, $game->speed),
            'blackRating' => $ratings->shownRating($game->blackId, $game->speed),
            'boardTheme' => $this->services->currentPreferences()->boardTheme,
            'planningBoardTheme' => $this->services->settings()->getString('play.planning_board_theme', 'blue'),
            'chat' => $this->chatFor($game),
            'paceChoices' => $this->paceChoices(),
            'currentPace' => GamePace::paceOf($game),
            'computer' => $this->computerFor($game, $user->id),
            'tutor' => $this->tutorFor($game, $user->id, $request->basePath),
            'tournamentLine' => $this->tournamentLineFor($game),
        ]);
    }

    /*********************************************
     * GAME PAGE: HELPER FOR THE TOURNAMENT LINE *
     *********************************************/

    /**
     * For a tournament game: the tournament's id, name and the round, for the
     * line back to the tournament; null for any other game.
     *
     * @return array{id: int, name: string, round: int}|null (PHPStan strict code check)
     */
    private function tournamentLineFor(Game $game): ?array
    {
        $repository = $this->services->tournaments()->repository();
        $tournamentId = $repository->tournamentIdOfGame($game->id);
        $tournament = $tournamentId === null ? null : $repository->find($tournamentId);
        $pairing = $tournament === null ? null : $repository->findPairingByGame($game->id);
        if ($tournament === null || $pairing === null) {
            return null;
        }

        return ['id' => $tournament->id, 'name' => $tournament->name, 'round' => $pairing->round];
    }

    /*****************************************
     * GAME PAGE: STATUS, BUTTONS AND OFFERS *
     *****************************************/

    /**
     * GET /games/{id}/parts, JSON: the status line, game buttons and offers
     * as HTML; the game page swaps them when offers change or the game
     * ends, instead of reloading.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function parts(Request $request, array $parts): Response
    {
        $user = $this->pages->user();
        $game = $this->services->play()->gameRepository()->find(MemberPages::idFrom($parts));
        if ($game === null || !$this->pages->mayWatch($game, $user)) {
            return $this->pages->notFound($request);
        }
        $variables = [
            'game' => $game,
            'viewerId' => $user->id,
            'computer' => $this->computerFor($game, $user->id),
            'canAbort' => $game->isPlayer($user->id) && GameEndings::canStillAbort($game),
            'abortRule' => $this->services->play()->gameEndings()->abortRule(),
            'paceChoices' => $this->paceChoices(),
            'currentPace' => GamePace::paceOf($game),
            'basePath' => $request->basePath,
            'csrfToken' => $this->services->csrf->token(),
            't' => $this->services->translator(),
            'template' => $this->services->template(),
        ];
        $template = $this->services->template();

        return Response::json([
            'status_html' => $template->render('play/game_parts', ['part' => 'status'] + $variables),
            'buttons_html' => $template->render('play/game_parts', ['part' => 'buttons'] + $variables),
            'offers_html' => $template->render('play/game_parts', ['part' => 'offers'] + $variables),
        ])->withHeader('Cache-Control', 'no-store');
    }

    /***********************************************
     * GAME PAGE: HELPERS FOR WHAT THE BOARD SHOWS *
     ***********************************************/

    /**
     * The paces a player may propose: the allowed time controls and some days per move.
     *
     * @return list<string> (PHPStan strict code check)
     */
    private function paceChoices(): array
    {
        $days = array_map(fn (int $days): string => $days . Game::PACE_DAYS_SUFFIX, [1, 2, 3, 5, 7, 14]);

        return [...$this->services->play()->playLimits()->allowedTimeControls(), ...$days];
    }

    /**
     * The computer side of the game, for the viewer who plays against it:
     * its colour, name and engine settings, and the admin's depth cap. Null
     * when two people play, or for someone watching.
     *
     * @return array{colour: string, name: string, engineJson: string, depthCap: int, delay: string, replyText: string}|null (PHPStan strict code check)
     */
    private function computerFor(Game $game, int $viewerId): ?array
    {
        $computerGames = $this->services->play()->computerGames();
        $side = $computerGames->computerSideOf($game);
        if ($side === null || !$game->isPlayer($viewerId) || $game->colourOf($viewerId) === $side['colour']) {
            return null;
        }

        return [
            'colour' => $side['colour'],
            'name' => $side['player']->name,
            'engineJson' => json_encode($side['player']->engine, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'depthCap' => $computerGames->depthCap($this->services->settings()),
            'delay' => $this->services->preferenceRepository()->computerDelay($viewerId),
            'replyText' => $this->computerReplyText($game->id),
        ];
    }

    /** The texts the tutor's panel uses (lang/en.php), sent to the page once. */
    private const array TUTOR_TEXT_KEYS = [
        'tutor.prompt.offer', 'tutor.prompt.offer_explain', 'tutor.prompt.threat', 'tutor.prompt.safety',
        'tutor.prompt.plan_1', 'tutor.prompt.plan_2', 'tutor.prompt.plan_3',
        'tutor.found', 'tutor.blunder', 'tutor.try_again', 'tutor.play_on', 'tutor.my_side',
        'tutor.resigns', 'tutor.draw_offer', 'tutor.game_over', 'tutor.connection', 'tutor.engine_failed',
        'tutor.theme.fork', 'tutor.theme.pin', 'tutor.theme.skewer', 'tutor.theme.wins_hanging', 'tutor.theme.mate',
        'tutor.prompt.principle', 'tutor.to_review', 'tutor.show_me', 'tutor.show_line',
        'tutor.question', 'tutor.question_skip', 'tutor.question_right', 'tutor.question_again',
    ];

    /** The principles the tutor asks about (as in principles.js): each has a name, a hint and a why. */
    private const array TUTOR_PRINCIPLES = [
        'protect', 'threat', 'tactic', 'king_centre', 'king_supports', 'square_rule', 'race', 'make_passer',
        'opposition', 'activate', 'develop', 'castle', 'queen_early', 'trade_ahead', 'open_file', 'rook_behind',
    ];

    /**
     * For the student of a ladder tutor game: what the tutor's panel needs,
     * else null. The page then runs tutor-opponent.js instead of
     * computer-opponent.js.
     *
     * @return array{json: string, announce: string, faceUrl: string, chapter: int}|null (PHPStan strict code check)
     */
    private function tutorFor(Game $game, int $viewerId, string $basePath): ?array
    {
        $tutorGame = $this->services->ladder()->tutorGame($game->id);
        if ($tutorGame === null || $tutorGame['user_id'] !== $viewerId) {
            return null;
        }
        $chapter = $tutorGame['chapter'];
        $tutorNumber = (new Tutor($this->services->settings()))->tutorFor($viewerId);
        $faces = [];
        foreach (array_keys(Tutor::FACES) as $mood) {
            $faces[$mood] = $basePath . Tutor::facePath($tutorNumber, $mood);
        }
        $texts = [];
        foreach (self::TUTOR_TEXT_KEYS as $key) {
            $texts[$key] = $this->pages->text($key);
        }
        foreach (self::TUTOR_PRINCIPLES as $principle) {
            foreach (['', '.hint', '.why'] as $part) {
                $texts['principle.' . $principle . $part] = $this->pages->text('principle.' . $principle . $part);
            }
        }
        $themes = Ladder::tutorThemes($chapter);
        $data = [
            'chapter' => $chapter,
            'slot' => $tutorGame['slot'],
            'themes' => $themes,
            'gentle' => Ladder::isSafeTutorGame($chapter, $tutorGame['slot']),
            // Played when the tutor is behind, so a lead the student earns is kept.
            'chapterEngine' => LadderBook::chapterPlayer($chapter, $this->services->play()->computerGames()->allPlayers())?->engine,
            // Early chapters nudge first and explain after a miss.
            'explainAtOnce' => $chapter > Ladder::GENTLE_CHAPTERS,
            'faces' => $faces,
            'texts' => $texts,
        ];
        $themeNames = array_map(fn (string $theme): string => $this->pages->text('tutor.theme.' . $theme), $themes);

        return [
            'json' => json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            // The tutor names the theme at the start.
            'announce' => $this->pages->text('tutor.announce', ['chapter' => $chapter, 'themes' => implode(', ', $themeNames)]),
            'faceUrl' => $faces['neutral'],
            'chapter' => $chapter,
        ];
    }

    /**
     * The game chat for the page, or null when the switch "game chat" is
     * off or the game is against the computer.
     *
     * @return array{lines: list<array{id: int, user_id: int, username: string, body: string, created_at: string}>, mode: string, phrases: list<string>, maxLength: int}|null (PHPStan strict code check)
     */
    private function chatFor(Game $game): ?array
    {
        if (!$this->services->switches()->isOn(FeatureSwitches::GAME_CHAT) || $this->isComputerGame($game)) {
            return null;
        }
        $chat = $this->services->gameChat();

        return [
            'lines' => $chat->lines($game->id),
            'mode' => $chat->mode(),
            'phrases' => GameChat::PHRASES,
            'maxLength' => GameChat::MAX_LENGTH,
        ];
    }

    /** True when one side of the game is a computer player. */
    private function isComputerGame(Game $game): bool
    {
        return $this->services->play()->computerGames()->computerSideOf($game) !== null;
    }

    /****************************************
     * GAME PAGE: SAY SOMETHING IN THE CHAT *
     ****************************************/

    /**
     * POST /games/{id}/chat: adds a chat line, as phrases or free text as
     * the admin chose; a refusal comes back as an error notice. Not found
     * when the chat is off for this game.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function chat(Request $request, array $parts): Response
    {
        $user = $this->pages->user();
        $game = $this->services->play()->gameRepository()->find(MemberPages::idFrom($parts));
        if ($game === null || !$this->pages->mayWatch($game, $user) || $this->chatFor($game) === null) {
            return $this->pages->notFound($request);
        }
        try {
            $this->services->gameChat()->say($game, $user->id, $request->formValue('text'), $this->services->now);
        } catch (ActionRefused $refusal) {
            return $this->services->pages()->redirectWithMessage($request, '/games/' . $game->id, 'error', $this->pages->text($refusal->languageKey, $refusal->values));
        }

        return Response::redirect($request->basePath . '/games/' . $game->id . '#game-chat-title');
    }

    /*******************************
     * GAME PAGE: THE GAME AS JSON *
     *******************************/

    /**
     * GET /games/{id}/state, JSON: the game with the moves after "since",
     * for the board's polling. A player's request also tells the server
     * they are watching live.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function state(Request $request, array $parts): Response
    {
        $user = $this->pages->user();
        $gameRepository = $this->services->play()->gameRepository();
        $game = $gameRepository->find(MemberPages::idFrom($parts));
        if ($game === null || !$this->pages->mayWatch($game, $user)) {
            return Response::json(['error' => ['code' => 'not_found', 'message' => $this->pages->text('play.game_not_found')]], 404);
        }
        $since = max(0, (int) $request->queryValue('since', '0'));
        $answer = (new GamePoll($this->services))->answer($game, $user->id, $since, $request->queryValue('v', ''));

        return Response::json($answer)->withHeader('Cache-Control', 'no-store');
    }

    /**************************
     * GAME PAGE: PLAY A MOVE *
     **************************/

    /**
     * POST /games/{id}/move: plays one move (fields ply and move, UCI or
     * SAN) and answers with the new state or the refusal.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function move(Request $request, array $parts): Response
    {
        $gameId = MemberPages::idFrom($parts);
        $user = $this->pages->user();
        try {
            $this->services->play()->games()->move(
                $gameId,
                $user->id,
                (int) $request->formValue('ply', '-1'),
                $request->formValue('move'),
                $this->services->now,
                $this->services->nowMs(),
            );
        } catch (PlayRefused $refusal) {
            return $this->answer($request, $gameId, $refusal);
        }

        return $this->answer($request, $gameId, null);
    }

    /***************************************
     * GAME PAGE: PLAY THE COMPUTER'S MOVE *
     ***************************************/

    /**
     * POST /games/{id}/computer-move: the computer's move, decided by the
     * engine in the member's browser. It goes through the same move
     * function as every other move; only the computer's human opponent may
     * send it.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function computerMove(Request $request, array $parts): Response
    {
        $gameId = MemberPages::idFrom($parts);
        $computerGames = $this->services->play()->computerGames();
        try {
            $computerGames->playComputerMove(
                $gameId,
                $this->pages->user()->id,
                (int) $request->formValue('ply', '-1'),
                $request->formValue('move'),
                $this->services->now,
                $this->services->nowMs(),
                $this->services->ladder()->tutorGame($gameId) !== null,
            );
        } catch (PlayRefused $refusal) {
            return $this->answer($request, $gameId, $refusal);
        }

        // In a correspondence game the reply waits for its time: the page says when.
        return $this->answer($request, $gameId, null, ['computer_reply_text' => $this->computerReplyText($gameId)]);
    }

    /**********************************************
     * GAME PAGE: HELPER FOR THE COMPUTER'S REPLY *
     **********************************************/

    /** "The computer answers by ..." for a held reply, or '' when none waits. */
    private function computerReplyText(int $gameId): string
    {
        $replyAt = $this->services->play()->computerGames()->heldReplyAt($gameId);

        return $replyAt === null ? '' : $this->pages->text('computer.reply_waiting', ['time' => gmdate('Y-m-d H:i', $replyAt) . ' UTC']);
    }

    /*********************
     * GAME PAGE: RESIGN *
     *********************/

    /**
     * POST /games/{id}/resign: the player gives up.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function resign(Request $request, array $parts): Response
    {
        return $this->runAction($request, $parts, fn (int $gameId, int $userId, int $now) => $this->services->play()->gameEndings()->resign($gameId, $userId, $now));
    }

    /***************************
     * GAME PAGE: OFFER A DRAW *
     ***************************/

    /**
     * POST /games/{id}/draw/offer: offers a draw, or agrees to the opponent's.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function offerDraw(Request $request, array $parts): Response
    {
        return $this->runAction($request, $parts, fn (int $gameId, int $userId, int $now) => $this->services->play()->gameEndings()->offerDraw($gameId, $userId, $now));
    }

    /****************************
     * GAME PAGE: ACCEPT A DRAW *
     ****************************/

    /**
     * POST /games/{id}/draw/accept: accepts the opponent's draw offer.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function acceptDraw(Request $request, array $parts): Response
    {
        return $this->runAction($request, $parts, fn (int $gameId, int $userId, int $now) => $this->services->play()->gameEndings()->acceptDraw($gameId, $userId, $now));
    }

    /*****************************
     * GAME PAGE: DECLINE A DRAW *
     *****************************/

    /**
     * POST /games/{id}/draw/decline: declines the opponent's draw offer.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function declineDraw(Request $request, array $parts): Response
    {
        return $this->runAction($request, $parts, fn (int $gameId, int $userId, int $now) => $this->services->play()->gameEndings()->declineDraw($gameId, $userId));
    }

    /********************
     * GAME PAGE: ABORT *
     ********************/

    /**
     * POST /games/{id}/abort: aborts before the first move, as the admin's rule says.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function abort(Request $request, array $parts): Response
    {
        return $this->runAction($request, $parts, fn (int $gameId, int $userId, int $now) => $this->services->play()->gameEndings()->abort($gameId, $userId, $now));
    }

    /******************************
     * GAME PAGE: LEAVE A PREMOVE *
     ******************************/

    /**
     * POST /games/{id}/premove: leaves a premove while the opponent thinks (fields ply and move).
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function premove(Request $request, array $parts): Response
    {
        $ply = (int) $request->formValue('ply', '-1');
        $move = $request->formValue('move');

        return $this->runAction($request, $parts, fn (int $gameId, int $userId, int $now) => $this->services->play()->games()->premove($gameId, $userId, $ply, $move));
    }

    /**********************************
     * GAME PAGE: TAKE A PREMOVE BACK *
     **********************************/

    /**
     * POST /games/{id}/premove/clear: takes the premove back.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function clearPremove(Request $request, array $parts): Response
    {
        return $this->runAction($request, $parts, fn (int $gameId, int $userId, int $now) => $this->services->play()->games()->clearPremove($gameId, $userId));
    }

    /*********************************
     * GAME PAGE: PROPOSE A NEW PACE *
     *********************************/

    /**
     * POST /games/{id}/pace/offer: proposes a new pace (field pace, "10+5" or "3d").
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function offerPace(Request $request, array $parts): Response
    {
        $pace = $request->formValue('pace');

        return $this->runAction($request, $parts, fn (int $gameId, int $userId, int $now) => $this->services->play()->gamePace()->proposePace($gameId, $userId, $pace, $now, $this->services->nowMs()));
    }

    /********************************
     * GAME PAGE: ACCEPT A NEW PACE *
     ********************************/

    /**
     * POST /games/{id}/pace/accept: accepts the opponent's pace proposal.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function acceptPace(Request $request, array $parts): Response
    {
        return $this->runAction($request, $parts, fn (int $gameId, int $userId, int $now) => $this->services->play()->gamePace()->acceptPace($gameId, $userId, $now, $this->services->nowMs()));
    }

    /*********************************
     * GAME PAGE: DECLINE A NEW PACE *
     *********************************/

    /**
     * POST /games/{id}/pace/decline: declines the opponent's pace proposal, or takes back one's own.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function declinePace(Request $request, array $parts): Response
    {
        return $this->runAction($request, $parts, fn (int $gameId, int $userId, int $now) => $this->services->play()->gamePace()->declinePace($gameId, $userId));
    }

    /************************************
     * GAME PAGE: ASK AN ADMIN TO ABORT *
     ************************************/

    /**
     * POST /games/{id}/abort/request: asks the admins to abort the game,
     * with a reason (the admin's rule "ask an admin"). The reason goes to
     * the audit log; the admins get a notice. Refuses an empty reason.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function requestAbort(Request $request, array $parts): Response
    {
        $user = $this->pages->user();
        $game = $this->services->play()->gameRepository()->find(MemberPages::idFrom($parts));
        if ($game === null || !$game->isPlayer($user->id) || !GameEndings::canStillAbort($game)) {
            return $this->pages->notFound($request);
        }
        $reason = mb_substr(trim($request->formValue('reason')), 0, 300);
        if ($reason === '') {
            return $this->pages->refused($request, '/games/' . $game->id, new PlayRefused('play.abort_reason_needed'));
        }
        $this->services->auditLog()->record($user->id, 'game.abort_request', "Game {$game->id}: {$reason}", $request->clientIp);
        $this->services->play()->notices()->tellAdmins($this->services->users()->activeAdminIds(), $game, $user->id, $this->services->now);

        return $this->pages->done($request, '/games/' . $game->id, 'play.abort_requested');
    }

    /**********************
     * GAME PAGE: REMATCH *
     **********************/

    /**
     * POST /games/{id}/rematch: offers a rematch, or accepts the opponent's
     * offer and goes to the new game.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function rematch(Request $request, array $parts): Response
    {
        $gameId = MemberPages::idFrom($parts);
        try {
            $newGameId = $this->services->play()->games()->rematch($gameId, $this->pages->user()->id, $this->services->now);
        } catch (PlayRefused $refusal) {
            return $this->answer($request, $gameId, $refusal);
        }
        if ($newGameId !== null) {
            return Response::redirect($request->basePath . '/games/' . $newGameId);
        }

        return $this->pages->done($request, '/games/' . $gameId, 'play.rematch_offered');
    }

    /******************************
     * GAME PAGE: DOWNLOAD AS PGN *
     ******************************/

    /**
     * GET /games/{id}/pgn: the game as a PGN file to download.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function pgn(Request $request, array $parts): Response
    {
        $user = $this->pages->user();
        $game = $this->services->play()->gameRepository()->find(MemberPages::idFrom($parts));
        if ($game === null || !$this->pages->mayWatch($game, $user)) {
            return $this->pages->notFound($request);
        }
        $usernames = $this->usernamesFor([$game]);
        $sanMoves = array_map(fn (array $move): string => $move['san'], $this->services->play()->gameRepository()->moves($game->id));
        $pgn = Pgn::write([
            'Event' => $this->services->settings()->getString('site.name', 'phpChess') . ' game ' . $game->id,
            'Site' => $this->services->siteAddress()->url() . '/games/' . $game->id,
            'Date' => gmdate('Y.m.d', $game->startedAt),
            'Round' => '-',
            'White' => $usernames[$game->whiteId] ?? '?',
            'Black' => $usernames[$game->blackId] ?? '?',
            'Result' => $game->pgnResult(),
        ], $game->startFen, $sanMoves);

        return new Response(200, $pgn, [
            'Content-Type' => 'application/x-chess-pgn; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="game-' . $game->id . '.pgn"',
        ]);
    }

    /**************************************
     * GAME PAGE: HELPERS FOR THE ANSWERS *
     **************************************/

    /**
     * Runs one game button for the logged-in player; $action gets the game
     * id, the user id and the time now.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     * @param callable(int, int, int): mixed $action (PHPStan strict code check)
     */
    private function runAction(Request $request, array $parts, callable $action): Response
    {
        $gameId = MemberPages::idFrom($parts);
        try {
            $action($gameId, $this->pages->user()->id, $this->services->now);
        } catch (PlayRefused $refusal) {
            return $this->answer($request, $gameId, $refusal);
        }

        return $this->answer($request, $gameId, null);
    }

    /**
     * The answer after a move or a button: JSON for the board script (with
     * $extra fields added), else back to the board.
     *
     * @param array<string, string> $extra (PHPStan strict code check)
     */
    private function answer(Request $request, int $gameId, ?PlayRefused $refusal, array $extra = []): Response
    {
        $wantsJson = str_contains($request->header('Accept'), 'application/json');
        if (!$wantsJson) {
            return $refusal === null
                ? Response::redirect($request->basePath . '/games/' . $gameId)
                : $this->pages->refused($request, '/games/' . $gameId, $refusal);
        }
        if ($refusal !== null) {
            return Response::json(['error' => [
                'code' => $refusal->languageKey,
                'message' => $this->pages->text($refusal->languageKey, $refusal->values),
            ]], 409);
        }
        $game = $this->services->play()->gameRepository()->find($gameId);
        if ($game === null) {
            return Response::json(['error' => ['code' => 'not_found', 'message' => $this->pages->text('play.game_not_found')]], 404);
        }
        $since = max(0, (int) $request->formValue('ply', '0'));

        return Response::json((new GamePoll($this->services))->answer($game, $this->pages->user()->id, $since, '') + $extra);
    }

    /**
     * The names of the players of some games, by user id.
     *
     * @param list<Game> $games (PHPStan strict code check)
     * @return array<int, string> (PHPStan strict code check)
     */
    private function usernamesFor(array $games): array
    {
        $ids = [];
        foreach ($games as $game) {
            $ids[] = $game->whiteId;
            $ids[] = $game->blackId;
        }

        return $this->services->users()->usernamesOf($ids);
    }
}
