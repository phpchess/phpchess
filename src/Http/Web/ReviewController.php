<?php

/*********************************
 * THE ANALYSIS AND REVIEW PAGES *
 *********************************/

declare(strict_types=1);

namespace PhpChess\Http\Web;

use PhpChess\Domain\ActionRefused;
use PhpChess\Domain\Identity\User;
use PhpChess\Domain\Play\Game;
use PhpChess\Domain\Review\AnalysisFacts;
use PhpChess\Domain\Review\AnalysisWriter;
use PhpChess\Domain\Review\Commentary;
use PhpChess\Domain\Review\GameLine;
use PhpChess\Domain\Review\GameReviews;
use PhpChess\Domain\Review\ReviewMoments;
use PhpChess\Domain\Review\Tutor;
use PhpChess\Domain\Study\StudyBoards;
use PhpChess\Http\Request;
use PhpChess\Http\Response;
use PhpChess\Kernel\Services;

/**
 * Called by the router. Game analysis and review of an own finished game.
 *
 * Addresses, members only:
 *   POST /games/{id}/review/start   mode=analysis|review: opens the stored board,
 *                                   or starts a new analysis (daily limit)
 *   GET  /games/{id}/review         the progress page; review-page.js runs the
 *                                   engine worker in the browser
 *   GET  /games/{id}/review/screen  the review on the shared replay, with the tutor
 *   POST /games/{id}/review/facts   the next plies' facts (JSON in "facts"); the answer is
 *                                   {pliesDone, notes, boardUrl} (boardUrl once finished)
 *
 * The server only checks facts, picks the moments and writes the boards;
 * all engine work runs in the player's browser.
 *
 * For the PHPStan strict code check, PlyFacts is one ply's facts (see AnalysisFacts):
 * @phpstan-import-type PlyFacts from AnalysisFacts
 */
final class ReviewController
{
    public function __construct(
        private readonly Services $services, // every service of the site, built on first use
        private readonly MemberPages $pages, // the logged-in member, texts, notices and the error pages
    ) {
    }

    /*******************************
     * REVIEW PAGES: START OR OPEN *
     *******************************/

    /**
     * POST /games/{id}/review/start: opens the stored board, or starts a new
     * analysis within the daily limit.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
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
                // A new analysis: the daily limit counts these only.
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
            } elseif (GameReviews::isFromBeforeLines($analysis['facts'])) {
                // Made by an older version without engine lines: redone once, free of the daily limit. The old boards go.
                foreach ([$analysis['analysis_board_id'], $analysis['review_board_id']] as $oldBoard) {
                    if ($oldBoard !== null) {
                        $this->services->studyBoards()->remove($oldBoard);
                    }
                }
                $analyses->restart($analysis['id']);
                $analysis = $analyses->find($user->id, $gameId);
            }
            // A finished analysis: the review needs no engine run, only the choice.
            if ($analysis !== null && $analysis['analysis_board_id'] !== null && $game !== null) {
                if ($mode === GameReviews::MODE_REVIEW) {
                    // The review has its own screen; its board is written once.
                    if ($analysis['review_board_id'] === null) {
                        $this->writeReview($user, $game, $analysis);
                    }

                    return Response::redirect($request->basePath . $gamePath . '/review/screen');
                }

                return Response::redirect($request->basePath . '/learn/boards/' . $analysis['analysis_board_id']);
            }
        } catch (ActionRefused $refusal) {
            return $this->pages->refused($request, $gamePath, $refusal);
        }

        return Response::redirect($request->basePath . $gamePath . '/review?mode=' . $mode);
    }

    /***********************************
     * REVIEW PAGES: THE PROGRESS PAGE *
     ***********************************/

    /**
     * GET /games/{id}/review: the progress page; the browser runs the engine
     * and sends its facts.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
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

        $mode = self::modeFrom($request->queryValue('mode'));

        return $this->pages->render($request, 'review/progress', $mode === 'review' ? 'review.title' : 'review.analysis_heading', [
            'game' => $game,
            'mode' => $mode,
            'pageIcon' => $mode,
            'startFen' => $line->startFen,
            'moves' => array_map(fn ($move): string => $move->toUci(), $line->moves),
            'sans' => $line->sans,
            'fens' => array_map(fn ($position): string => $position->toFen(), $line->positions),
            'pliesDone' => $analysis['plies_done'],
            'depth' => GameReviews::depthOf($analysis['facts']),
            'batchPlies' => GameReviews::BATCH_PLIES,
        ]);
    }

    /***********************************
     * REVIEW PAGES: THE REVIEW SCREEN *
     ***********************************/

    /**
     * The review on the shared replay: every position of the game, the
     * review's comments (as written once into the review board), the moments
     * as stops with the tutor's mood, the lines a comment can play out
     *, and the score after each move for the bar.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function screen(Request $request, array $parts): Response
    {
        $user = $this->pages->user();
        $gameId = MemberPages::idFrom($parts);
        $game = $this->services->play()->gameRepository()->find($gameId);
        $analysis = $this->services->gameAnalyses()->find($user->id, $gameId);
        if ($game === null || $analysis === null || !$game->isPlayer($user->id) || $analysis['review_board_id'] === null) {
            return $this->pages->notFound($request);
        }
        $line = $this->lineOf($game);
        $colour = $game->colourOf($user->id) ?? 'w';
        /** @var list<PlyFacts> $facts (PHPStan strict code check) */
        $facts = $analysis['facts'];

        // The comments and drawings as written into the review board, by position.
        $tree = $this->services->studyBoards()->tree($analysis['review_board_id']);
        $comments = [0 => $tree->node(0)->comment ?? ''];
        $drawings = [];
        foreach ($tree->mainLine() as $ply => $nodeNumber) {
            $node = $tree->node($nodeNumber);
            $comments[$ply + 1] = $node->comment ?? '';
            $drawings[$ply + 1] = $node->drawings ?? [];
        }

        // The moments' moods, so the tutor's face matches.
        $moods = [];
        foreach (ReviewMoments::pick($line, $facts, $colour, $this->services->openingBookLines()) as $moment) {
            $moods[$moment['ply'] + 1] = Tutor::moodOf($moment['verdict']);
        }
        $closingKey = Commentary::closingKeyFor($line, $colour, $game->id);
        if ($closingKey !== '') {
            $moods[$line->plyCount()] = str_contains($closingKey, 'mate_win') ? 'win' : 'loss';
        }

        // One entry per position: the start, then one per move.
        $positions = [['fen' => $line->positions[0]->toFen(), 'san' => '', 'from' => '', 'to' => '', 'comment' => $comments[0], 'drawings' => [], 'score' => ['cp' => 0, 'mate' => null], 'mood' => 'neutral', 'lines' => []]];
        $score = ['cp' => 0, 'mate' => null];
        foreach ($line->moves as $ply => $move) {
            $before = $line->positions[$ply];
            $fact = $facts[$ply] ?? null;
            if ($fact !== null && !$fact['book'] && $fact['best'] !== '') {
                $score = AnalysisWriter::scoreAfter($fact, $before->sideToMove);
            }
            $index = $ply + 1;
            $lines = [];
            if (isset($moods[$index]) && $fact !== null && !$fact['book']) {
                // The lines a comment can play out, from the position before this move.
                if ($fact['playedLine'] !== []) {
                    $lines[] = ['kind' => 'played', 'moves' => $fact['playedLine']];
                }
                if ($fact['bestLine'] !== [] && $fact['best'] !== $move->toUci()) {
                    $lines[] = ['kind' => 'best', 'moves' => $fact['bestLine']];
                }
            }
            $positions[] = [
                'fen' => $line->after($ply)->toFen(),
                'san' => $line->sans[$ply],
                'from' => substr($move->toUci(), 0, 2),
                'to' => substr($move->toUci(), 2, 2),
                'comment' => $comments[$index] ?? '',
                'drawings' => $drawings[$index] ?? [],
                'score' => $score,
                'mood' => $moods[$index] ?? '',
                'lines' => $lines,
            ];
        }

        $tutor = new Tutor($this->services->settings());
        $names = $this->services->users()->usernamesOf([$game->whiteId, $game->blackId]);

        return $this->pages->render($request, 'review/screen', 'review.screen_title', [
            'game' => $game,
            'positions' => $positions,
            'tutor' => $tutor->tutorFor($user->id),
            'orientation' => $colour,
            'white' => $names[$game->whiteId] ?? '?',
            'black' => $names[$game->blackId] ?? '?',
            'depth' => max(4, GameReviews::depthOf($facts)),
            'boardTheme' => $this->services->preferenceRepository()->findForUser($user->id)->boardTheme,
            'pageIcon' => 'review',
        ]);
    }

    /*************************************
     * REVIEW PAGES: TAKE THE NEXT FACTS *
     *************************************/

    /**
     * POST /games/{id}/review/facts: checks and stores the next plies' facts;
     * answers {pliesDone, notes, boardUrl}.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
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

        // Each ply's facts in order, from where the stored ones end; anything else is dropped.
        $line = $this->lineOf($game);
        $facts = $analysis['facts'];
        $writer = $this->analysisWriter($user);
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
            $note = $writer->note($line, $ply, $clean);
            $notes[] = ['ply' => $ply, 'san' => $line->sans[$ply], 'symbols' => $note['symbols'], 'comment' => $note['comment']];
        }
        // The second pass: deeper facts for plies already stored replace them.
        $refined = json_decode($request->formValue('refined', '[]'), true);
        foreach (is_array($refined) ? array_slice($refined, 0, GameReviews::MAX_REFINE) : [] as $raw) {
            if (!is_array($raw) || !is_int($raw['ply'] ?? null) || !isset($facts[$raw['ply']])) {
                continue;
            }
            $ply = $raw['ply'];
            $clean = AnalysisFacts::clean($raw, $ply, $line->positions[$ply], $line->moves[$ply]);
            if ($clean !== null && $clean['depth'] > ($facts[$ply]['depth'] ?? 0)) {
                $facts[$ply] = $clean;
            }
        }
        $analyses->saveFacts($analysis['id'], $facts);

        $boardUrl = null;
        $refinePlies = [];
        if (count($facts) >= $line->plyCount() && $analysis['analysis_board_id'] === null) {
            /** @var list<PlyFacts> $facts (PHPStan strict code check) */
            if ($request->formValue('final') === '1') {
                $boardUrl = $this->finish($request, $user, $game, $analysis['id'], $facts, self::modeFrom($request->formValue('mode')));
            } else {
                $refinePlies = GameReviews::pliesToRefine($facts);
            }
        }

        return Response::json([
            'pliesDone' => count($facts), 'notes' => $notes, 'boardUrl' => $boardUrl,
            'refinePlies' => $refinePlies, 'refineDepth' => GameReviews::refineDepth(GameReviews::depthOf($facts)),
        ]);
    }

    /************************************
     * REVIEW PAGES: WRITING THE BOARDS *
     ************************************/

    /**
     * Writes the analysis board, and the review board when that was asked for.
     *
     * @param list<array<mixed>> $facts (PHPStan strict code check)
     */
    private function finish(Request $request, User $user, Game $game, int $analysisId, array $facts, string $mode): string
    {
        $line = $this->lineOf($game);
        $boards = $this->services->studyBoards();
        [$title, $tags] = $this->titleAndTags($game);
        /** @var list<PlyFacts> $facts (PHPStan strict code check) */
        $analysisBoard = $boards->create(
            $user->id, $this->pages->text('review.analysis_title', ['game' => $title]), 'review', 'analysis', $game->id,
            $this->analysisWriter($user)->tree($line, $facts), $game->pgnResult(), $tags,
        );
        $analyses = $this->services->gameAnalyses();
        $analyses->setAnalysisBoard($analysisId, $analysisBoard);

        if ($mode === GameReviews::MODE_REVIEW) {
            $analysis = $analyses->find($user->id, $game->id);
            if ($analysis !== null) {
                $this->writeReview($user, $game, $analysis);

                return $request->basePath . '/games/' . $game->id . '/review/screen';
            }
        }

        return $request->basePath . '/learn/boards/' . $analysisBoard;
    }

    /**
     * Picks the moments and writes the review board; returns its id.
     *
     * @param array{id: int, facts: list<array<mixed>>} $analysis (PHPStan strict code check)
     */
    private function writeReview(User $user, Game $game, array $analysis): int
    {
        $line = $this->lineOf($game);
        $colour = $game->colourOf($user->id) ?? 'w';
        /** @var list<PlyFacts> $facts (PHPStan strict code check) */
        $facts = $analysis['facts'];
        $moments = ReviewMoments::pick($line, $facts, $colour, $this->services->openingBookLines());
        [$title, $tags] = $this->titleAndTags($game);
        $boardId = $this->services->studyBoards()->create(
            $user->id, $this->pages->text('review.review_title', ['game' => $title]), 'review', 'review', $game->id,
            (new Commentary($this->services->translator()))->reviewTree($line, $moments, $facts, Commentary::closingKeyFor($line, $colour, $game->id)),
            $game->pgnResult(),
            $tags,
        );
        $this->services->gameAnalyses()->setReviewBoard($analysis['id'], $boardId);

        return $boardId;
    }

    /*************************
     * REVIEW PAGES: HELPERS *
     *************************/

    /** The analysis writer; pieces under pressure are named from the 1400 band. */
    private function analysisWriter(User $user): AnalysisWriter
    {
        $best = 0;
        foreach (['blitz', 'rapid', 'classical', 'correspondence'] as $speed) {
            $best = max($best, $this->services->play()->ratingRepository()->find($user->id, $speed)['rating'] ?? 0);
        }

        return new AnalysisWriter($this->services->translator(), $best >= GameReviews::FULL_PRESSURE_FROM);
    }

    private function lineOf(Game $game): GameLine
    {
        $moves = array_map(fn (array $move): string => $move['uci'], $this->services->play()->gameRepository()->moves($game->id));

        return new GameLine($game->startFen, $moves);
    }

    /** @return array{0: string, 1: array<string, string>} (PHPStan strict code check) */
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
