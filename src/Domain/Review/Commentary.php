<?php

declare(strict_types=1);

namespace PhpChess\Domain\Review;

use PhpChess\Domain\Chess\Move;
use PhpChess\Domain\Chess\MoveGenerator;
use PhpChess\Domain\Language\Translator;
use PhpChess\Domain\Study\MoveTree;

/**
 * Writes the review into a study tree (Tutor-3, A128, A137); the analysis is
 * written by AnalysisWriter (Tutor-4).
 *
 * Review: only the moments ReviewMoments picked, each in the positive
 * pattern of A128: what was found first, then what else was possible.
 * Facts, never grades. Every text comes from the language file
 * (review.* keys), and none of them uses a grading word.
 *
 * @phpstan-import-type PlyFacts from AnalysisFacts
 */
final class Commentary
{
    /** The STOP letter for each kind of moment (A128). */
    private const array STOP_LETTERS = ['found' => 'O', 'missed' => 'O', 'answered' => 'T', 'threat' => 'T', 'safety' => 'S', 'plan' => 'P', 'swing' => 'S', 'turned' => 'P'];

    public function __construct(private readonly Translator $translator)
    {
    }

    // ===== Review =====

    /**
     * The review as a study tree: the game with only the chosen moments.
     *
     * @param list<array{ply: int, phase: string, verdict: string, pattern: string, move: string, squares: list<int>, loss: int, value: int}> $moments
     * @param list<PlyFacts> $facts  the analysis, for the turning points' lines (A157)
     */
    public function reviewTree(GameLine $line, array $moments, array $facts = [], string $closingKey = ''): MoveTree
    {
        [$tree, $nodes] = $line->toTree();
        $tree->setComment(0, $this->translator->text($moments === [] ? 'review.intro_none' : 'review.intro', ['count' => count($moments)]));
        foreach ($moments as $moment) {
            $ply = $moment['ply'];
            if (!isset($nodes[$ply])) {
                continue;
            }
            $tree->setComment($nodes[$ply], $this->momentText($line, $moment, $facts[$ply] ?? null));
            $tree->setDrawings($nodes[$ply], $this->momentDrawings($moment));
        }
        // A game that ended in mate gets a warm last word (A146, A180); it is
        // written into the board once, so it never changes afterwards.
        $lastNode = $nodes[$line->plyCount() - 1] ?? null;
        if ($closingKey !== '' && $lastNode !== null) {
            $existing = $tree->node($lastNode)->comment ?? '';
            $tree->setComment($lastNode, trim($existing . ' ' . $this->translator->text($closingKey)));
        }

        return $tree;
    }

    /**
     * One moment's comment: the STOP letter, then the text.
     *
     * @param array{ply: int, phase: string, verdict: string, pattern: string, move: string, squares: list<int>, loss: int, value: int} $moment
     * @param PlyFacts|null $fact  the analysis of that move, for a turning point
     */
    public function momentText(GameLine $line, array $moment, ?array $fact = null): string
    {
        if ($moment['verdict'] === 'swing' && $fact !== null) {
            return $this->translator->text('review.stop.S') . ': ' . $this->swingText($line, $moment['ply'], $fact);
        }
        $values = [
            'pattern' => $this->patternName($moment['pattern']),
            'move' => $moment['move'] === '' ? '' : $line->sanIn($moment['ply'], $moment['move']),
            'square' => $moment['squares'] === [] ? '' : Move::squareName($moment['squares'][0]),
            'phase' => $this->translator->text('review.phase.' . $moment['phase']),
        ];
        $key = match ($moment['verdict']) {
            'plan' => 'review.plan.' . $moment['pattern'],
            'turned' => 'review.turned',
            'answered', 'threat' => 'review.' . $moment['verdict'] . '.' . $moment['pattern'],
            default => 'review.' . $moment['verdict'],
        };
        $letter = self::STOP_LETTERS[$moment['verdict']] ?? 'O';

        return $this->translator->text('review.stop.' . $letter) . ': ' . $this->translator->text($key, $values);
    }

    /**
     * Green for what was found, yellow for what else was possible, red for a threat (A129).
     *
     * @param array{verdict: string, move: string, squares: list<int>} $moment
     * @return list<string>
     */
    public function momentDrawings(array $moment): array
    {
        $colour = match ($moment['verdict']) {
            'missed', 'swing' => 'Y',
            'threat', 'safety' => 'R',
            default => 'G',
        };
        $drawings = [];
        if (strlen($moment['move']) >= 4 && $moment['verdict'] !== 'safety') {
            $drawings[] = $colour . substr($moment['move'], 0, 4);
        }
        foreach ($moment['squares'] as $square) {
            $drawings[] = $colour . Move::squareName($square);
        }

        return $drawings;
    }

    /**
     * The language key of the warm last word after a mate (A146, A180), or ''
     * when the game did not end in mate. Five texts for a win, five for a
     * loss; the game's id picks one, so the same game always gets the same.
     */
    public static function closingKeyFor(GameLine $line, string $colour, int $gameId): string
    {
        if ($line->plyCount() === 0) {
            return '';
        }
        $last = $line->after($line->plyCount() - 1);
        if (MoveGenerator::legalMoves($last) !== []|| !MoveGenerator::isInCheck($last, $last->sideToMove)) {
            return '';
        }
        // The side that is mated is the side to move; the other one won.
        $playerWon = $last->sideToMove !== $colour;

        return 'review.mate_' . ($playerWon ? 'win' : 'loss') . '.' . ($gameId % 5 + 1);
    }

    // ===== Helpers =====

    /**
     * A turning point against the player (A157): what the move cost, read from the
     * engine's line, then what else was possible.
     *
     * @param PlyFacts $fact
     */
    private function swingText(GameLine $line, int $ply, array $fact): string
    {
        $better = $line->sanIn($ply, $fact['best']);
        $reading = LineReading::read($line->positions[$ply], $fact['playedLine']);
        if ($reading['change'] <= -LineReading::NAMED_FROM && $reading['keySan'] !== '') {
            return $this->translator->text('review.swing', [
                'move' => $line->sans[$ply], 'reply' => $reading['keySan'], 'piece' => $this->translator->text('review.piece.' . $reading['piece']),
                'change' => '−' . (-$reading['change']), 'better' => $better,
            ]);
        }

        return $this->translator->text('review.swing_plain', ['better' => $better]);
    }

    private function patternName(string $kind): string
    {
        return $this->translator->text('review.pattern.' . $kind);
    }
}
