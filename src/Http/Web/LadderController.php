<?php

/**************************
 * THE LADDER FOR PLAYERS *
 **************************/

declare(strict_types=1);

namespace PhpChess\Http\Web;

use PhpChess\Domain\ActionRefused;
use PhpChess\Domain\Computer\ComputerGames;
use PhpChess\Domain\Identity\User;
use PhpChess\Domain\Ladder\ChapterProgress;
use PhpChess\Domain\Ladder\Ladder;
use PhpChess\Domain\Ladder\LadderBook;
use PhpChess\Domain\Ladder\LadderMap;
use PhpChess\Domain\Ladder\PieceTrainer;
use PhpChess\Domain\Review\Tutor;
use PhpChess\Domain\Play\Game;
use PhpChess\Domain\Play\PlayRefused;
use PhpChess\Http\GamePoll;
use PhpChess\Http\Request;
use PhpChess\Http\Response;
use PhpChess\Kernel\Services;

/**
 * The ladder for players.
 *
 * Addresses (Routes.php), members only, behind the "ladder" switch:
 *   GET  /learn/ladder?chapter=N                    the map: chapters on the right, one chapter's dots
 *   GET  /learn/ladder/{chapter}                    one chapter: lessons, puzzles, tutor games, final game
 *   GET  /learn/ladder/{chapter}/lessons/{n}        opens lesson n (study board or piece trainer) and counts it as done
 *   GET  /learn/ladder/{chapter}/puzzles/{n}        puzzle n on the puzzle board
 *   POST /learn/ladder/{chapter}/puzzles/{n}/solved the browser says it was solved (JSON answer)
 *   POST /learn/ladder/{chapter}/final              starts the final game
 *   POST /learn/ladder/{chapter}/tutor/{n}          starts (or opens) tutor game n
 *   POST /games/{id}/tutor/take-back                "Try that move again" in a tutor game
 *   POST /games/{id}/tutor/end                      the tutor resigns or offers a draw
 *
 * Only chapters up to the player's highest open one can be opened
 * (Ladder::highestOpen). Progress is the player's own; nothing here
 * compares players.
 *
 * Called by the router.
 */
final class LadderController
{
    public function __construct(
        private readonly Services $services, // every service of the site, built on first use
        private readonly MemberPages $pages, // the logged-in member, texts, notices and the error pages
    ) {
    }

    /**************************
     * LADDER CONTROLLER: MAP *
     **************************/

    /** Answers GET /learn/ladder. */
    public function map(Request $request): Response
    {
        $user = $this->pages->user();
        $this->services->ladderBook()->fillIfEmpty();
        $progress = $this->progressWithFinalResults($user);
        $highestOpen = Ladder::highestOpen($this->startChapter($user), $progress);

        // The chapter shown: the one asked for, or the highest open one. Passing a
        // final game opens the next chapter, so the map moves on by itself.
        $chapter = (int) $request->queryValue('chapter', '0');
        if (!Ladder::isChapter($chapter)) {
            $chapter = $highestOpen;
        }
        $chapterProgress = $this->withTutorGamesDone($user, $progress[$chapter] ?? new ChapterProgress($chapter));
        $lessons = $this->services->ladder()->lessons($chapter);

        return $this->pages->render($request, 'learn/ladder', 'ladder.chapter_name', [
            'chapter' => $chapter,
            'highestOpen' => $highestOpen,
            'progress' => $progress,
            'map' => LadderMap::build($chapter <= $highestOpen, $chapterProgress, array_keys($lessons), count($this->services->ladder()->puzzles($chapter))),
            'tutorFace' => $request->basePath . Tutor::facePath((new Tutor($this->services->settings()))->tutorFor($user->id), 'neutral'),
        ], titleValues: ['chapter' => $chapter, 'from' => Ladder::bottomOf($chapter), 'to' => Ladder::topOf($chapter)]);
    }

    /******************************
     * LADDER CONTROLLER: CHAPTER *
     ******************************/

    /**
     * Answers GET /learn/ladder/{chapter}.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function chapter(Request $request, array $parts): Response
    {
        $user = $this->pages->user();
        $chapter = $this->openChapter($user, $parts);
        if ($chapter === 0) {
            return $this->pages->notFound($request);
        }
        $progress = $this->withTutorGamesDone($user, $this->progressWithFinalResults($user)[$chapter] ?? new ChapterProgress($chapter));
        $opponent = LadderBook::finalOpponent($chapter, $this->services->play()->computerGames()->allPlayers());

        return $this->pages->render($request, 'learn/ladder_chapter', 'ladder.chapter_name', [
            'chapter' => $chapter,
            'progress' => $progress,
            'lessons' => $this->services->ladder()->lessons($chapter),
            'puzzleCount' => count($this->services->ladder()->puzzles($chapter)),
            'opponentName' => $opponent === null ? '' : $opponent->name,
            'opponentRating' => $opponent === null ? 0 : $opponent->elo,
        ], titleValues: ['chapter' => $chapter, 'from' => Ladder::bottomOf($chapter), 'to' => Ladder::topOf($chapter)]);
    }

    /*****************************
     * LADDER CONTROLLER: LESSON *
     *****************************/

    /**
     * Counts the lesson as done and opens it: a study board, or the piece
     * trainer. Opening is counted, as the lessons are read, not
     * marked (later versions may ask more).
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function lesson(Request $request, array $parts): Response
    {
        $user = $this->pages->user();
        $chapter = $this->openChapter($user, $parts);
        $slot = MemberPages::idFrom($parts, 'n');
        $lesson = $chapter === 0 ? null : ($this->services->ladder()->lessons($chapter)[$slot] ?? null);
        if ($lesson === null) {
            return $this->pages->notFound($request);
        }
        $progress = $this->services->ladder()->chapterProgress($user->id, $chapter);
        $this->services->ladder()->saveProgress($user->id, $progress->withLesson($slot));

        if ($lesson['trainer'] !== '') {
            return $this->pages->render($request, 'learn/ladder_trainer', 'ladder.trainer.title', [
                'chapter' => $chapter,
                'slot' => $slot,
                'piece' => $lesson['trainer'],
                'tasks' => PieceTrainer::tasksFor($lesson['trainer']),
                'boardTheme' => $this->services->preferenceRepository()->findForUser($user->id)->boardTheme,
            ], titleValues: ['piece' => $this->pages->text('ladder.piece.' . $lesson['trainer'])]);
        }

        return Response::redirect($request->basePath . '/learn/boards/' . $lesson['board_id']);
    }

    /*****************************
     * LADDER CONTROLLER: PUZZLE *
     *****************************/

    /**
     * Answers GET /learn/ladder/{chapter}/puzzles/{n}.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function puzzle(Request $request, array $parts): Response
    {
        $user = $this->pages->user();
        $chapter = $this->openChapter($user, $parts);
        $position = MemberPages::idFrom($parts, 'n');
        $puzzle = $chapter === 0 ? null : $this->services->ladder()->puzzle($chapter, $position);
        if ($puzzle === null) {
            // An admin may have removed this one: go on to the next that is there.
            foreach ($chapter === 0 ? [] : $this->services->ladder()->puzzles($chapter) as $later) {
                if ($later['position'] > $position) {
                    return Response::redirect($request->basePath . '/learn/ladder/' . $chapter . '/puzzles/' . $later['position']);
                }
            }

            return $this->pages->notFound($request);
        }

        // The next puzzle: the next one of the same dot (ten puzzles); after
        // the tenth, back to the map.
        $progress = $this->services->ladder()->chapterProgress($user->id, $chapter);
        $nextPosition = 0;
        foreach ($this->services->ladder()->puzzles($chapter) as $other) {
            if ($other['position'] > $position) {
                $nextPosition = LadderMap::puzzleDotOf($other['position']) === LadderMap::puzzleDotOf($position) ? $other['position'] : 0;
                break;
            }
        }

        return $this->pages->render($request, 'learn/ladder_puzzle', 'ladder.puzzle_title', [
            'chapter' => $chapter,
            'position' => $position,
            'puzzle' => ['id' => (string) $puzzle['position'], 'fen' => $puzzle['fen'], 'moves' => $puzzle['moves'], 'rating' => $puzzle['rating']],
            'isSolved' => in_array($position, $progress->puzzles, true),
            'solvedCount' => count($progress->puzzles),
            'nextPosition' => $nextPosition,
            'boardTheme' => $this->services->preferenceRepository()->findForUser($user->id)->boardTheme,
        ], titleValues: ['chapter' => $chapter, 'number' => $position]);
    }

    /*****************************
     * LADDER CONTROLLER: SOLVED *
     *****************************/

    /**
     * The browser solved the puzzle without "Show me". It checks the moves
     * itself: a ladder puzzle is practice, there is nothing to win by cheating.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function solved(Request $request, array $parts): Response
    {
        $user = $this->pages->user();
        $chapter = $this->openChapter($user, $parts);
        $position = MemberPages::idFrom($parts, 'n');
        if ($chapter === 0 || $this->services->ladder()->puzzle($chapter, $position) === null) {
            return Response::json(['error' => $this->pages->text('page.not_found')], 404);
        }
        $progress = $this->services->ladder()->chapterProgress($user->id, $chapter)->withPuzzle($position);
        $this->services->ladder()->saveProgress($user->id, $progress);

        return Response::json(['solvedCount' => count($progress->puzzles)]);
    }

    /**********************************
     * LADDER CONTROLLER: START FINAL *
     **********************************/

    /**
     * Answers POST /learn/ladder/{chapter}/final.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function startFinal(Request $request, array $parts): Response
    {
        $user = $this->pages->user();
        $chapter = $this->openChapter($user, $parts);
        if ($chapter === 0) {
            return $this->pages->notFound($request);
        }
        $chapterPath = '/learn/ladder/' . $chapter;
        $progress = $this->withTutorGamesDone($user, $this->progressWithFinalResults($user)[$chapter] ?? new ChapterProgress($chapter));
        if (!$progress->isFinalOpen(count($this->services->ladder()->lessons($chapter)), count($this->services->ladder()->puzzles($chapter)))) {
            return $this->pages->refused($request, $chapterPath, new ActionRefused('ladder.final_not_open'));
        }

        // A final game still running is opened, not started again.
        $running = $progress->finalGameId > 0 ? $this->services->play()->gameRepository()->find($progress->finalGameId) : null;
        if ($running !== null && $running->state === Game::STATE_RUNNING) {
            return Response::redirect($request->basePath . '/games/' . $running->id);
        }

        $computerGames = $this->services->play()->computerGames();
        $opponent = LadderBook::finalOpponent($chapter, $computerGames->allPlayers());
        if ($opponent === null) {
            return $this->pages->refused($request, $chapterPath, new ActionRefused('computer.player_not_found'));
        }
        try {
            $gameId = $computerGames->start(
                $user->id, $opponent->id, Ladder::finalColour($chapter), $this->services->now, ComputerGames::DAYS_PER_MOVE,
                Ladder::FINAL_TIME_CONTROL, $this->services->nowMs(), Ladder::finalStartFen($chapter),
            );
        } catch (PlayRefused $refusal) {
            return $this->pages->refused($request, $chapterPath, new ActionRefused($refusal->languageKey));
        }
        $this->services->ladder()->saveProgress($user->id, $progress->withFinalGame($gameId));

        return Response::redirect($request->basePath . '/games/' . $gameId);
    }

    /***************************************
     * LADDER CONTROLLER: START TUTOR GAME *
     ***************************************/

    /**
     * Starts tutor game n of the chapter, or opens the one still running
     * for that dot. A done dot may be played again: a new game.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function startTutorGame(Request $request, array $parts): Response
    {
        $user = $this->pages->user();
        $chapter = $this->openChapter($user, $parts);
        $slot = MemberPages::idFrom($parts, 'n');
        if ($chapter === 0 || $slot < 1 || $slot > Ladder::TUTOR_GAMES_PER_CHAPTER) {
            return $this->pages->notFound($request);
        }
        foreach ($this->services->ladder()->tutorGamesOf($user->id, $chapter) as $tutorGame) {
            $game = $tutorGame['slot'] === $slot ? $this->services->play()->gameRepository()->find($tutorGame['game_id']) : null;
            if ($game !== null && $game->state === Game::STATE_RUNNING) {
                return Response::redirect($request->basePath . '/games/' . $game->id);
            }
        }

        $chapterPath = '/learn/ladder/' . $chapter;
        $computerGames = $this->services->play()->computerGames();
        $tutor = LadderBook::tutorPlayer($computerGames->allPlayers());
        if ($tutor === null) {
            return $this->pages->refused($request, $chapterPath, new ActionRefused('computer.player_not_found'));
        }
        try {
            // No clock: a correspondence game whose replies come at once.
            $gameId = $computerGames->start(
                $user->id, $tutor->id, Ladder::tutorColour($chapter, $slot), $this->services->now, ComputerGames::DAYS_PER_MOVE,
                '', null, Ladder::tutorStartFen($chapter),
            );
        } catch (PlayRefused $refusal) {
            return $this->pages->refused($request, $chapterPath, new ActionRefused($refusal->languageKey));
        }
        $this->services->ladder()->addTutorGame($gameId, $user->id, $chapter, $slot);

        return Response::redirect($request->basePath . '/games/' . $gameId);
    }

    /********************************
     * LADDER CONTROLLER: TAKE BACK *
     ********************************/

    /**
     * "Try that move again": takes the student's last move back, only
     * in a tutor game. Answers with the game's state, like a move.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function takeBack(Request $request, array $parts): Response
    {
        $user = $this->pages->user();
        $gameId = MemberPages::idFrom($parts);
        $tutorGame = $this->services->ladder()->tutorGame($gameId);
        if ($tutorGame === null || $tutorGame['user_id'] !== $user->id) {
            return Response::json(['error' => $this->pages->text('page.not_found')], 404);
        }
        try {
            $this->services->play()->games()->takeBack($gameId, $user->id, (int) $request->formValue('ply', '-1'));
        } catch (PlayRefused $refusal) {
            return Response::json(['error' => $this->pages->text($refusal->languageKey, $refusal->values)], 409);
        }

        return $this->gameState($gameId, $user);
    }

    /********************************
     * LADDER CONTROLLER: TUTOR END *
     ********************************/

    /**
     * The tutor ends the game: "resign" when it is clearly lost, or
     * "draw" to offer a draw the student may accept. The student's browser
     * decides this, as it decides the tutor's moves; a tutor game is never
     * rated, so nothing is won by sending it falsely (as for computer games).
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function tutorEnd(Request $request, array $parts): Response
    {
        $user = $this->pages->user();
        $gameId = MemberPages::idFrom($parts);
        $tutorGame = $this->services->ladder()->tutorGame($gameId);
        $game = $tutorGame === null ? null : $this->services->play()->gameRepository()->find($gameId);
        $computer = $game === null ? null : $this->services->play()->computerGames()->computerSideOf($game);
        if ($tutorGame === null || $game === null || $computer === null || $tutorGame['user_id'] !== $user->id) {
            return Response::json(['error' => $this->pages->text('page.not_found')], 404);
        }
        $tutorId = $game->playerOf($computer['colour']);
        $endings = $this->services->play()->gameEndings();
        try {
            if ($request->formValue('outcome') === 'resign') {
                $endings->resign($gameId, $tutorId, $this->services->now);
            } elseif ($game->drawOfferedBy === null) {
                $endings->offerDraw($gameId, $tutorId, $this->services->now);
            }
        } catch (PlayRefused $refusal) {
            return Response::json(['error' => $this->pages->text($refusal->languageKey, $refusal->values)], 409);
        }

        return $this->gameState($gameId, $user);
    }

    /******************************
     * LADDER CONTROLLER: HELPERS *
     ******************************/

    /** The game's state after a tutor action, in the shape the game page reads (GamePoll). */
    private function gameState(int $gameId, User $user): Response
    {
        $game = $this->services->play()->gameRepository()->find($gameId);
        if ($game === null) {
            return Response::json(['error' => $this->pages->text('page.not_found')], 404);
        }

        return Response::json((new GamePoll($this->services))->answer($game, $user->id, 0, ''));
    }

    /**
     * The chapter's progress with every tutor game that is finished and
     * reviewed counted as done. An aborted game does not count.
     */
    private function withTutorGamesDone(User $user, ChapterProgress $progress): ChapterProgress
    {
        $changed = $progress;
        foreach ($this->services->ladder()->tutorGamesOf($user->id, $progress->chapter) as $tutorGame) {
            if (in_array($tutorGame['slot'], $changed->tutorGames, true)) {
                continue;
            }
            $game = $this->services->play()->gameRepository()->find($tutorGame['game_id']);
            $analysis = $this->services->gameAnalyses()->find($user->id, $tutorGame['game_id']);
            if ($game !== null && LadderBook::finalResultFor($game, $user->id) !== '' && $analysis !== null && $analysis['review_board_id'] !== null) {
                $changed = $changed->withTutorGame($tutorGame['slot']);
            }
        }
        if ($changed !== $progress) {
            $this->services->ladder()->saveProgress($user->id, $changed);
        }

        return $changed;
    }

    /**********************************
     * LADDER CONTROLLER: HELPERS (2) *
     **********************************/

    /**
     * The chapter from the address when the player may open it, else 0.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    private function openChapter(User $user, array $parts): int
    {
        $chapter = MemberPages::idFrom($parts, 'chapter');
        if (!Ladder::isChapter($chapter)) {
            return 0;
        }
        $this->services->ladderBook()->fillIfEmpty();
        $highestOpen = Ladder::highestOpen($this->startChapter($user), $this->progressWithFinalResults($user));

        return $chapter <= $highestOpen ? $chapter : 0;
    }

    /** Where this player starts: from their rating, if it says something yet. */
    private function startChapter(User $user): int
    {
        $row = $this->services->play()->ratingRepository()->find($user->id, Game::SPEED_CORRESPONDENCE);

        return Ladder::startChapter($row, $this->services->play()->ratings()->startValue());
    }

    /**
     * The player's progress, with the result of any final game that ended
     * since the last look written down (a win or draw passes the chapter).
     *
     * @return array<int, ChapterProgress> (PHPStan strict code check)
     */
    private function progressWithFinalResults(User $user): array
    {
        $progress = $this->services->ladder()->progressOf($user->id);
        foreach ($progress as $chapter => $chapterProgress) {
            if ($chapterProgress->finalGameId === 0 || $chapterProgress->finalResult !== '') {
                continue;
            }
            $game = $this->services->play()->gameRepository()->find($chapterProgress->finalGameId);
            $result = $game === null ? '' : LadderBook::finalResultFor($game, $user->id);
            if ($result !== '') {
                $progress[$chapter] = $chapterProgress->withFinalResult($result, $this->services->now);
                $this->services->ladder()->saveProgress($user->id, $progress[$chapter]);
            }
        }

        return $progress;
    }
}
