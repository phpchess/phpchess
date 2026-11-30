<?php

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
use PhpChess\Http\Request;
use PhpChess\Http\Response;
use PhpChess\Kernel\Services;

/**
 * The ladder for players (Tutor-9, TU-05, A123, A185-A190).
 *
 * Addresses (Routes.php), members only, behind the "ladder" switch:
 *   GET  /learn/ladder?chapter=N                    the map: chapters on the right, one chapter's dots (A190, A191)
 *   GET  /learn/ladder/{chapter}                    one chapter: lessons, puzzles, tutor games, final game
 *   GET  /learn/ladder/{chapter}/lessons/{n}        opens lesson n (study board or piece trainer, A194) and counts it as done
 *   GET  /learn/ladder/{chapter}/puzzles/{n}        puzzle n on the puzzle board
 *   POST /learn/ladder/{chapter}/puzzles/{n}/solved the browser says it was solved (JSON answer)
 *   POST /learn/ladder/{chapter}/final              starts the final game (A189)
 *
 * Only chapters up to the player's highest open one can be opened
 * (Ladder::highestOpen). Progress is the player's own; nothing here
 * compares players (A128).
 */
final class LadderController
{
    public function __construct(
        private readonly Services $services,
        private readonly MemberPages $pages,
    ) {
    }

    // ===== The map (A190) =====

    public function map(Request $request): Response
    {
        $user = $this->pages->user();
        $this->services->ladderBook()->fillIfEmpty();
        $progress = $this->progressWithFinalResults($user);
        $highestOpen = Ladder::highestOpen($this->startChapter($user), $progress);

        // The chapter shown: the one asked for, or the highest open one. Passing a
        // final game opens the next chapter, so the map moves on by itself (A191).
        $chapter = (int) $request->queryValue('chapter', '0');
        if (!Ladder::isChapter($chapter)) {
            $chapter = $highestOpen;
        }
        $chapterProgress = $progress[$chapter] ?? new ChapterProgress($chapter);
        $lessons = $this->services->ladder()->lessons($chapter);

        return $this->pages->render($request, 'learn/ladder', 'ladder.title', [
            'chapter' => $chapter,
            'highestOpen' => $highestOpen,
            'progress' => $progress,
            'map' => LadderMap::build($chapter <= $highestOpen, $chapterProgress, array_keys($lessons), count($this->services->ladder()->puzzles($chapter))),
            'tutorFace' => $request->basePath . Tutor::facePath((new Tutor($this->services->settings()))->tutorFor($user->id), 'neutral'),
        ]);
    }

    // ===== One chapter =====

    /** @param array<string, string> $parts */
    public function chapter(Request $request, array $parts): Response
    {
        $user = $this->pages->user();
        $chapter = $this->openChapter($user, $parts);
        if ($chapter === 0) {
            return $this->pages->notFound($request);
        }
        $progress = $this->progressWithFinalResults($user)[$chapter] ?? new ChapterProgress($chapter);
        $opponent = LadderBook::finalOpponent($chapter, $this->services->play()->computerGames()->allPlayers());

        return $this->pages->render($request, 'learn/ladder_chapter', 'ladder.title', [
            'chapter' => $chapter,
            'progress' => $progress,
            'lessons' => $this->services->ladder()->lessons($chapter),
            'puzzleCount' => count($this->services->ladder()->puzzles($chapter)),
            'opponentName' => $opponent === null ? '' : $opponent->name,
            'opponentRating' => $opponent === null ? 0 : $opponent->elo,
        ]);
    }

    // ===== Lessons =====

    /**
     * Counts the lesson as done and opens it: a study board, or the piece
     * trainer (A194). Opening is counted, as the lessons are read, not
     * marked (Tutor-12 may ask more).
     *
     * @param array<string, string> $parts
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
            return $this->pages->render($request, 'learn/ladder_trainer', 'ladder.title', [
                'chapter' => $chapter,
                'slot' => $slot,
                'piece' => $lesson['trainer'],
                'tasks' => PieceTrainer::tasksFor($lesson['trainer']),
                'boardTheme' => $this->services->preferenceRepository()->findForUser($user->id)->boardTheme,
            ]);
        }

        return Response::redirect($request->basePath . '/learn/boards/' . $lesson['board_id']);
    }

    // ===== Puzzles =====

    /** @param array<string, string> $parts */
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
        // the tenth, back to the map (A193).
        $progress = $this->services->ladder()->chapterProgress($user->id, $chapter);
        $nextPosition = 0;
        foreach ($this->services->ladder()->puzzles($chapter) as $other) {
            if ($other['position'] > $position) {
                $nextPosition = LadderMap::puzzleDotOf($other['position']) === LadderMap::puzzleDotOf($position) ? $other['position'] : 0;
                break;
            }
        }

        return $this->pages->render($request, 'learn/ladder_puzzle', 'ladder.title', [
            'chapter' => $chapter,
            'position' => $position,
            'puzzle' => ['id' => (string) $puzzle['position'], 'fen' => $puzzle['fen'], 'moves' => $puzzle['moves'], 'rating' => $puzzle['rating']],
            'isSolved' => in_array($position, $progress->puzzles, true),
            'solvedCount' => count($progress->puzzles),
            'nextPosition' => $nextPosition,
            'boardTheme' => $this->services->preferenceRepository()->findForUser($user->id)->boardTheme,
        ]);
    }

    /**
     * The browser solved the puzzle without "Show me". It checks the moves
     * itself: a ladder puzzle is practice, there is nothing to win by cheating.
     *
     * @param array<string, string> $parts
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

    // ===== The final game (A189) =====

    /** @param array<string, string> $parts */
    public function startFinal(Request $request, array $parts): Response
    {
        $user = $this->pages->user();
        $chapter = $this->openChapter($user, $parts);
        if ($chapter === 0) {
            return $this->pages->notFound($request);
        }
        $chapterPath = '/learn/ladder/' . $chapter;
        $progress = $this->progressWithFinalResults($user)[$chapter] ?? new ChapterProgress($chapter);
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

    // ===== Helpers =====

    /**
     * The chapter from the address when the player may open it, else 0.
     *
     * @param array<string, string> $parts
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

    /** Where this player starts: from their rating, if it says something yet (A189). */
    private function startChapter(User $user): int
    {
        $row = $this->services->play()->ratingRepository()->find($user->id, Game::SPEED_CORRESPONDENCE);

        return Ladder::startChapter($row, $this->services->play()->ratings()->startValue());
    }

    /**
     * The player's progress, with the result of any final game that ended
     * since the last look written down (a win or draw passes the chapter).
     *
     * @return array<int, ChapterProgress>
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
