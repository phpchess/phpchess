<?php

declare(strict_types=1);

namespace PhpChess\Http\Web;

use PhpChess\Domain\ActionRefused;
use PhpChess\Domain\Identity\User;
use PhpChess\Domain\Play\Game;
use PhpChess\Domain\Review\AnalysisFacts;
use PhpChess\Domain\Review\Commentary;
use PhpChess\Domain\Review\GameLine;
use PhpChess\Domain\Review\GameReviews;
use PhpChess\Domain\Review\ReviewMoments;
use PhpChess\Domain\Study\StudyBoards;
use PhpChess\Http\Request;
use PhpChess\Http\Response;
use PhpChess\Kernel\Services;

/**
 * Game analysis and review of an own finished game (Tutor-3, A126, A137-A142).
 *
 * Addresses (Routes.php), members only:
 *   POST /games/{id}/review/start   mode=analysis|review: opens the stored board,
 *                                   or starts a new analysis (daily limit, A142)
 *   GET  /games/{id}/review         the progress page; review-page.js runs the
 *                                   engine worker in the browser (A138, A141)
 *   POST /games/{id}/review/facts   the next plies' facts (JSON in "facts"); the answer is
 *                                   {pliesDone, notes, boardUrl} (boardUrl once finished)
 *
 * The server only checks facts, picks the moments and writes the boards;
 * all engine work runs in the player's browser.
 */
final class ReviewController
{
    public function __construct(
        private readonly Services $services,
        private readonly MemberPages $pages,
    ) {
    }

    // ===== Start or open =====

    /** @param array<string, string> $parts */
    public function start(Request $request, array $parts): Response
    {
        $user = $this->pages->user();
        $gameId = MemberPages::idFrom($parts);
        $mode = self::modeFrom($request->formValue('mode'));
        $gamePath = '/games/' . $gameId;
        try {
            $game = $this->services->play()->gameRepository()->find($gameId);
            GameReviews::checkMayAnalyse($game, $user->id);
            $analyses = $this->services->gameAnalyses();
            $analysis = $analyses->find($user->id, $gameId);
            if ($analysis === null) {
                // A new analysis: the daily limit counts these only (A142).
                GameReviews::checkDailyLimit(
                    $analyses->countStartedSince($user->id, time() - 86400),
                    GameReviews::dailyLimitIn($this->services->settings()),
                );
                // The analysis and the review each become a board in the member's library.
                if ($this->services->studyBoards()->countOwn($user->id) + 2 > StudyBoards::MAX_BOARDS_PER_MEMBER) {
                    throw new ActionRefused('study_board.too_many', ['max' => StudyBoards::MAX_BOARDS_PER_MEMBER]);
                }
                $analyses->create($user->id, $gameId);
                $analysis = $analyses->find($user->id, $gameId);
            }
            // A finished analysis: the review needs no engine run, only the choice (A137).
            if ($analysis !== null && $analysis['analysis_board_id'] !== null && $game !== null) {
                $boardId = $mode === GameReviews::MODE_REVIEW
                    ? ($analysis['review_board_id'] ?? $this->writeReview($user, $game, $analysis))
                    : $analysis['analysis_board_id'];

                return Response::redirect($request->basePath . '/learn/boards/' . $boardId);
            }
        } catch (ActionRefused $refusal) {
            return $this->pages->refused($request, $gamePath, $refusal);
        }

        return Response::redirect($request->basePath . $gamePath . '/review?mode=' . $mode);
    }

    // ===== The progress page =====

    /** @param array<string, string> $parts */
    public function show(Request $request, array $parts): Response
    {
        $user = $this->pages->user();
        $gameId = MemberPages::idFrom($parts);
        $game = $this->services->play()->gameRepository()->find($gameId);
        $analysis = $this->services->gameAnalyses()->find($user->id, $gameId);
        if ($game === null || $analysis === null || !$game->isPlayer($user->id)) {
            return $this->pages->notFound($request);
        }
        $line = $this->lineOf($game);

        return $this->pages->render($request, 'review/progress', 'review.title', [
            'game' => $game,
            'mode' => self::modeFrom($request->queryValue('mode')),
            'startFen' => $line->startFen,
            'moves' => array_map(fn ($move): string => $move->toUci(), $line->moves),
            'sans' => $line->sans,
            'fens' => array_map(fn ($position): string => $position->toFen(), $line->positions),
            'pliesDone' => $analysis['plies_done'],
            'depth' => GameReviews::DEPTH,
            'batchPlies' => GameReviews::BATCH_PLIES,
        ]);
    }

    // ===== Facts from the browser =====

    /** @param array<string, string> $parts */
    public function facts(Request $request, array $parts): Response
    {
        $user = $this->pages->user();
        $gameId = MemberPages::idFrom($parts);
        $game = $this->services->play()->gameRepository()->find($gameId);
        $analyses = $this->services->gameAnalyses();
        $analysis = $analyses->find($user->id, $gameId);
        if ($game === null || $analysis === null || !$game->isPlayer($user->id) || $game->state !== Game::STATE_FINISHED) {
            return Response::json(['error' => $this->pages->text('page.not_found')], 404);
        }
        $sent = json_decode($request->formValue('facts'), true);
        if (!is_array($sent) || !array_is_list($sent)) {
            return Response::json(['error' => $this->pages->text('review.bad_facts')], 400);
        }

        // Each ply's facts in order, from where the stored ones end; anything else is dropped (K1).
        $line = $this->lineOf($game);
        $facts = $analysis['facts'];
        $commentary = new Commentary($this->services->translator());
        $notes = [];
        foreach (array_slice($sent, 0, GameReviews::BATCH_PLIES) as $raw) {
            $ply = count($facts);
            if ($ply >= $line->plyCount() || !is_array($raw)) {
                break;
            }
            $clean = AnalysisFacts::clean($raw, $ply, $line->positions[$ply], $line->moves[$ply]);
            if ($clean === null) {
                break;
            }
            $facts[] = $clean;
            $note = $commentary->analysisNote($line, $ply, $clean);
            $notes[] = ['ply' => $ply, 'san' => $line->sans[$ply], 'symbols' => $note['symbols'], 'comment' => $note['comment']];
        }
        $analyses->saveFacts($analysis['id'], $facts);

        $boardUrl = null;
        if (count($facts) >= $line->plyCount() && $analysis['analysis_board_id'] === null) {
            $boardUrl = $this->finish($request, $user, $game, $analysis['id'], $facts, self::modeFrom($request->formValue('mode')));
        }

        return Response::json(['pliesDone' => count($facts), 'notes' => $notes, 'boardUrl' => $boardUrl]);
    }

    // ===== Writing the boards =====

    /**
     * Writes the analysis board, and the review board when that was asked for.
     *
     * @param list<array<mixed>> $facts
     */
    private function finish(Request $request, User $user, Game $game, int $analysisId, array $facts, string $mode): string
    {
        $line = $this->lineOf($game);
        $commentary = new Commentary($this->services->translator());
        $boards = $this->services->studyBoards();
        [$title, $tags] = $this->titleAndTags($game);
        /** @var list<array{ply: int, book: bool, best: string, bestCp: int, bestMate: int|null, playedCp: int, playedMate: int|null, good: list<string>, tags: list<string>}> $facts */
        $analysisBoard = $boards->create(
            $user->id, $this->pages->text('review.analysis_title', ['game' => $title]), 'review', 'analysis', $game->id,
            $commentary->analysisTree($line, $facts), $game->pgnResult(), $tags,
        );
        $analyses = $this->services->gameAnalyses();
        $analyses->setAnalysisBoard($analysisId, $analysisBoard);

        $boardId = $analysisBoard;
        if ($mode === GameReviews::MODE_REVIEW) {
            $analysis = $analyses->find($user->id, $game->id);
            $boardId = $analysis === null ? $analysisBoard : $this->writeReview($user, $game, $analysis);
        }

        return $request->basePath . '/learn/boards/' . $boardId;
    }

    /**
     * Picks the moments and writes the review board; returns its id.
     *
     * @param array{id: int, facts: list<array<mixed>>} $analysis
     */
    private function writeReview(User $user, Game $game, array $analysis): int
    {
        $line = $this->lineOf($game);
        $colour = $game->colourOf($user->id) ?? 'w';
        /** @var list<array{ply: int, book: bool, best: string, bestCp: int, bestMate: int|null, playedCp: int, playedMate: int|null, good: list<string>, tags: list<string>}> $facts */
        $facts = $analysis['facts'];
        $moments = ReviewMoments::pick($line, $facts, $colour, $this->services->openingBookLines());
        [$title, $tags] = $this->titleAndTags($game);
        $boardId = $this->services->studyBoards()->create(
            $user->id, $this->pages->text('review.review_title', ['game' => $title]), 'review', 'review', $game->id,
            (new Commentary($this->services->translator()))->reviewTree($line, $moments), $game->pgnResult(), $tags,
        );
        $this->services->gameAnalyses()->setReviewBoard($analysis['id'], $boardId);

        return $boardId;
    }

    // ===== Helpers =====

    private function lineOf(Game $game): GameLine
    {
        $moves = array_map(fn (array $move): string => $move['uci'], $this->services->play()->gameRepository()->moves($game->id));

        return new GameLine($game->startFen, $moves);
    }

    /** @return array{0: string, 1: array<string, string>} */
    private function titleAndTags(Game $game): array
    {
        $names = $this->services->users()->usernamesOf([$game->whiteId, $game->blackId]);
        $tags = ['White' => $names[$game->whiteId] ?? '?', 'Black' => $names[$game->blackId] ?? '?', 'Date' => gmdate('Y.m.d', $game->startedAt)];

        return [$tags['White'] . ' – ' . $tags['Black'], $tags];
    }

    private static function modeFrom(string $value): string
    {
        return in_array($value, GameReviews::MODES, true) ? $value : GameReviews::MODE_REVIEW;
    }
}
