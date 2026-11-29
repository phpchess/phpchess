<?php

declare(strict_types=1);

namespace PhpChess\Domain\Review;

use PhpChess\Domain\Chess\Move;
use PhpChess\Domain\Language\Translator;
use PhpChess\Domain\Study\MoveTree;

/**
 * Writes the analysis and the review into study trees (Tutor-3, A128, A137).
 *
 * Analysis: every move gets a symbol by how much weaker it was than the
 * engine's best move, and a comment where a clearly better move existed
 * ("Nf3 was also possible: a fork"), with a yellow arrow. A pattern the
 * mover found gets a green arrow.
 *
 * Review: only the moments ReviewMoments picked, each in the positive
 * pattern of A128: what was found first, then what else was possible.
 * Facts, never grades. Every text comes from the language file
 * (review.* keys), and none of them uses a grading word.
 *
 * Symbols (A135): $1 !  $2 ?  $4 ??  $6 ?!
 */
final class Commentary
{
    /** Centipawns weaker than the best move for each symbol, strongest first. */
    public const array SYMBOL_LIMITS = [4 => 300, 2 => 150, 6 => 70];

    /** From this loss on, the analysis names the better move. */
    public const int NAME_BETTER_FROM = 150;

    /** The STOP letter for each kind of moment (A128). */
    private const array STOP_LETTERS = ['found' => 'O', 'missed' => 'O', 'answered' => 'T', 'threat' => 'T', 'safety' => 'S', 'plan' => 'P'];

    public function __construct(private readonly Translator $translator)
    {
    }

    // ===== Analysis =====

    /**
     * The analysis note of one ply: symbols, comment and drawings.
     *
     * @param array{ply: int, book: bool, best: string, bestCp: int, bestMate: int|null, playedCp: int, playedMate: int|null, good: list<string>, tags: list<string>} $fact
     * @return array{symbols: list<int>, comment: string, drawings: list<string>}
     */
    public function analysisNote(GameLine $line, int $ply, array $fact): array
    {
        $note = ['symbols' => [], 'comment' => '', 'drawings' => []];
        if ($fact['book'] || $fact['best'] === '') {
            return $note;
        }
        $played = $line->moves[$ply];
        $loss = AnalysisFacts::loss($fact);
        $texts = [];

        // What the mover found, with a green arrow.
        $foundKind = $this->confirmedPattern($line, $ply, $played->toUci(), $fact['tags'], 'played:');
        if ($foundKind !== null) {
            $texts[] = $this->translator->text('review.analysis.found', ['pattern' => $this->patternName($foundKind)]);
            $note['drawings'][] = 'G' . $played->toUci();
            if ($played->toUci() === $fact['best']) {
                $note['symbols'][] = 1;
            }
        }

        // How much weaker than the best move it was.
        foreach (self::SYMBOL_LIMITS as $code => $limit) {
            if ($loss >= $limit) {
                $note['symbols'][] = $code;
                break;
            }
        }

        // A clearly better move, with a yellow arrow.
        if ($loss >= self::NAME_BETTER_FROM) {
            $san = $line->sanIn($ply, $fact['best']);
            $betterKind = $this->confirmedPattern($line, $ply, $fact['best'], $fact['tags'], 'best:');
            $texts[] = $betterKind === null
                ? $this->translator->text('review.analysis.also_possible', ['move' => $san])
                : $this->translator->text('review.analysis.also_possible_pattern', ['move' => $san, 'pattern' => $this->patternName($betterKind)]);
            $note['drawings'][] = 'Y' . substr($fact['best'], 0, 4);
        }
        $note['comment'] = implode(' ', $texts);

        return $note;
    }

    /**
     * The whole game as an analysed study tree.
     *
     * @param list<array{ply: int, book: bool, best: string, bestCp: int, bestMate: int|null, playedCp: int, playedMate: int|null, good: list<string>, tags: list<string>}> $facts
     */
    public function analysisTree(GameLine $line, array $facts): MoveTree
    {
        [$tree, $nodes] = $line->toTree();
        $tree->setComment(0, $this->translator->text('review.analysis.intro'));
        foreach ($facts as $ply => $fact) {
            if (!isset($nodes[$ply])) {
                continue;
            }
            $note = $this->analysisNote($line, $ply, $fact);
            $tree->setSymbols($nodes[$ply], $note['symbols']);
            $tree->setComment($nodes[$ply], $note['comment']);
            $tree->setDrawings($nodes[$ply], $note['drawings']);
        }

        return $tree;
    }

    // ===== Review =====

    /**
     * The review as a study tree: the game with only the chosen moments.
     *
     * @param list<array{ply: int, phase: string, verdict: string, pattern: string, move: string, squares: list<int>, loss: int, value: int}> $moments
     */
    public function reviewTree(GameLine $line, array $moments): MoveTree
    {
        [$tree, $nodes] = $line->toTree();
        $tree->setComment(0, $this->translator->text($moments === [] ? 'review.intro_none' : 'review.intro', ['count' => count($moments)]));
        foreach ($moments as $moment) {
            $ply = $moment['ply'];
            if (!isset($nodes[$ply])) {
                continue;
            }
            $tree->setComment($nodes[$ply], $this->momentText($line, $moment));
            $tree->setDrawings($nodes[$ply], $this->momentDrawings($moment));
        }

        return $tree;
    }

    /**
     * One moment's comment: the STOP letter, then the text.
     *
     * @param array{ply: int, phase: string, verdict: string, pattern: string, move: string, squares: list<int>, loss: int, value: int} $moment
     */
    public function momentText(GameLine $line, array $moment): string
    {
        $values = [
            'pattern' => $this->patternName($moment['pattern']),
            'move' => $moment['move'] === '' ? '' : $line->sanIn($moment['ply'], $moment['move']),
            'square' => $moment['squares'] === [] ? '' : Move::squareName($moment['squares'][0]),
            'phase' => $this->translator->text('review.phase.' . $moment['phase']),
        ];
        $key = match ($moment['verdict']) {
            'plan' => 'review.plan.' . $moment['pattern'],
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
            'missed' => 'Y',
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

    // ===== Helpers =====

    /**
     * The first pattern a tag claims for the move that Detectors confirms.
     *
     * @param list<string> $tags
     */
    private function confirmedPattern(GameLine $line, int $ply, string $uci, array $tags, string $prefix): ?string
    {
        $claimed = [];
        foreach ($tags as $tag) {
            if (str_starts_with($tag, $prefix)) {
                $claimed[] = substr($tag, strlen($prefix));
            }
        }
        $move = Move::fromUci($uci);
        if ($claimed === [] || $move === null) {
            return null;
        }
        foreach (Detectors::patternsOf($line->positions[$ply], $move) as $pattern) {
            if (in_array($pattern['kind'], $claimed, true)) {
                return $pattern['kind'];
            }
        }

        return null;
    }

    private function patternName(string $kind): string
    {
        return $this->translator->text('review.pattern.' . $kind);
    }
}
