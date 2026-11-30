<?php

declare(strict_types=1);

namespace PhpChess\Domain\Review;

use PhpChess\Domain\Chess\Move;
use PhpChess\Domain\Chess\Position;
use PhpChess\Domain\Language\Translator;
use PhpChess\Domain\Study\MoveTree;

/**
 * Writes the game analysis: a comment on most moves (Tutor-4, A150-A156).
 *
 * For each move, in this order:
 *   1. A move that cost 1 pawn or more (A152): its symbol, what it cost and
 *      why, read from the engine's line ("After Bg4, hxg4 wins the bishop (−3)"),
 *      then the better move and what it would have done. No praise here.
 *   2. Otherwise: a pattern found (fork, pin ...), then up to two plain
 *      facts about the move (develops, castles, attacks, a piece without a
 *      defender and what it does there, a line opened ...), A155.
 *   3. Pressure (A156): pressure on the king building up, an open file
 *      towards the king; from the 1400 band also pieces with more
 *      attackers than defenders.
 *   4. The balance in words, when it changes ("White is now clearly better").
 *
 * Facts, never grades. Arrows (A129): green = what was found, red = the
 * reply that wins material, yellow = the better move.
 *
 * @phpstan-import-type PlyFacts from AnalysisFacts
 */
final class AnalysisWriter
{
    /** A move this much weaker than the best (centipawns) is explained (A152). */
    public const int EXPLAIN_FROM = 100;

    /** Centipawns weaker than the best move for each symbol ($4 ??, $2 ?, $6 ?!), strongest first. */
    public const array SYMBOL_LIMITS = [4 => 300, 2 => 150, 6 => 70];

    /** The most plain facts named for one move. */
    public const int MAX_FACTS = 2;

    /** The plain facts, most telling first (MoveFacts kinds). */
    private const array FACT_ORDER = ['castles', 'leaves', 'unprotected', 'recapture', 'capture', 'check', 'attacks', 'opens_line', 'defends', 'develops', 'open_file'];

    /** The balance in words: White's advantage from these centipawns on. */
    private const array BALANCE_LIMITS = ['winning' => 400, 'clearly_better' => 150, 'better' => 50];

    public function __construct(private readonly Translator $translator, private readonly bool $fullPressure = true)
    {
    }

    /**
     * The whole game as an analysed study tree.
     *
     * @param list<PlyFacts> $facts
     */
    public function tree(GameLine $line, array $facts): MoveTree
    {
        [$tree, $nodes] = $line->toTree();
        $tree->setComment(0, $this->translator->text('review.analysis.intro'));
        $balance = 'level';
        foreach ($facts as $ply => $fact) {
            if (!isset($nodes[$ply])) {
                continue;
            }
            $note = $this->note($line, $ply, $fact, $balance);
            $balance = $note['balance'];
            $tree->setSymbols($nodes[$ply], $note['symbols']);
            $tree->setComment($nodes[$ply], $note['comment']);
            $tree->setDrawings($nodes[$ply], $note['drawings']);
        }

        return $tree;
    }

    /**
     * One move's note.
     *
     * @param PlyFacts $fact
     * @param string $balanceBefore  the balance in words after the previous move
     * @return array{symbols: list<int>, comment: string, drawings: list<string>, balance: string}
     */
    public function note(GameLine $line, int $ply, array $fact, string $balanceBefore = 'level'): array
    {
        $note = ['symbols' => [], 'comment' => '', 'drawings' => [], 'balance' => $balanceBefore];
        if ($fact['book'] || $fact['best'] === '') {
            return $note;
        }
        $before = $line->positions[$ply];
        $played = $line->moves[$ply];
        $san = $line->sans[$ply];
        $loss = AnalysisFacts::loss($fact);
        $texts = [];

        foreach (self::SYMBOL_LIMITS as $code => $limit) {
            if ($loss >= $limit) {
                $note['symbols'][] = $code;
                break;
            }
        }

        if ($loss >= self::EXPLAIN_FROM) {
            // 1. What it cost, and the better move (A151, A152).
            $texts = array_merge($texts, $this->costTexts($before, $san, $fact, $note['drawings']));
        } else {
            // 2. A pattern found, then plain facts (A155).
            $found = $this->confirmedPattern($before, $played, $fact['tags'], 'played:');
            if ($found !== null) {
                $texts[] = $this->translator->text('review.analysis.found', ['pattern' => $this->text('review.pattern.' . $found)]);
                $note['drawings'][] = 'G' . $played->toUci();
                if ($played->toUci() === $fact['best'] && $found !== 'capture') {
                    $note['symbols'][] = 1;
                }
            }
            $previous = $ply > 0 ? $line->moves[$ply - 1]->toUci() : '';
            $texts = array_merge($texts, $this->factTexts($before, $played, $previous, $note['drawings']));
        }

        // 3. Pressure (A156).
        $texts = array_merge($texts, $this->pressureTexts($line, $ply));

        // 4. The balance is no longer said in words: the evaluation bar beside
        // the board shows it, with the move's swing (Tutor-7, A183). It is still
        // kept, so a later comment can compare.
        $note['balance'] = self::balanceOf(self::scoreAfter($fact, $before->sideToMove));
        $note['comment'] = implode(' ', $texts);

        return $note;
    }

    /**
     * The score after the move from White's side: ['cp' => centipawns, 'mate' => moves or null]
     * (positive: good for White). For the evaluation bar (A154).
     *
     * @param array{playedCp: int, playedMate: int|null} $fact
     * @return array{cp: int, mate: int|null}
     */
    public static function scoreAfter(array $fact, string $mover): array
    {
        $sign = $mover === Position::WHITE ? 1 : -1;

        return ['cp' => $sign * $fact['playedCp'], 'mate' => $fact['playedMate'] === null ? null : $sign * $fact['playedMate']];
    }

    /**
     * The balance in words: level, white_better ... black_winning, white_mates, black_mates.
     *
     * @param array{cp: int, mate: int|null} $score
     */
    public static function balanceOf(array $score): string
    {
        if ($score['mate'] !== null) {
            return $score['mate'] > 0 ? 'white_mates' : 'black_mates';
        }
        foreach (self::BALANCE_LIMITS as $words => $limit) {
            if (abs($score['cp']) >= $limit) {
                return ($score['cp'] > 0 ? 'white_' : 'black_') . $words;
            }
        }

        return 'level';
    }

    // ===== 1. What a weaker move cost =====

    /**
     * @param PlyFacts $fact
     * @param list<string> $drawings  red and yellow arrows are added here
     * @return list<string>
     */
    private function costTexts(Position $before, string $san, array $fact, array &$drawings): array
    {
        $texts = [];
        $played = LineReading::read($before, $fact['playedLine']);
        if ($played['mates'] && count($played['sans']) > 1) {
            $texts[] = $this->translator->text('review.why.allows_mate', ['move' => $san, 'line' => implode(' ', array_slice($played['sans'], 1))]);
        } elseif ($played['change'] <= -LineReading::NAMED_FROM && $played['keySan'] !== '') {
            $texts[] = $this->translator->text('review.why.loses', [
                'move' => $san, 'reply' => $played['keySan'], 'piece' => $this->text('review.piece.' . $played['piece']), 'change' => '−' . (-$played['change']),
            ]);
            $drawings[] = 'R' . substr($fact['playedLine'][$played['keyPly']], 0, 4);
        }

        $bestSan = self::sanOf($before, $fact['best']);
        $best = LineReading::read($before, $fact['bestLine']);
        if ($best['mates']) {
            $texts[] = $this->translator->text('review.why.better_mates', ['move' => $bestSan, 'line' => implode(' ', $best['sans'])]);
        } elseif ($best['change'] >= LineReading::NAMED_FROM && $best['keySan'] !== '') {
            $texts[] = $this->translator->text('review.why.better_wins', [
                'move' => $bestSan, 'piece' => $this->text('review.piece.' . $best['piece']), 'change' => '+' . $best['change'], 'line' => implode(' ', $best['sans']),
            ]);
        } else {
            $bestMove = Move::fromUci($fact['best']);
            $pattern = $bestMove === null ? null : $this->confirmedPattern($before, $bestMove, $fact['tags'], 'best:');
            $texts[] = $pattern === null
                ? $this->translator->text('review.analysis.also_possible', ['move' => $bestSan])
                : $this->translator->text('review.analysis.also_possible_pattern', ['move' => $bestSan, 'pattern' => $this->text('review.pattern.' . $pattern)]);
        }
        $drawings[] = 'Y' . substr($fact['best'], 0, 4);

        return $texts;
    }

    // ===== 2. Plain facts =====

    /**
     * @param list<string> $drawings  green marks are added here
     * @return list<string>
     */
    private function factTexts(Position $before, Move $played, string $previousUci, array &$drawings): array
    {
        $facts = MoveFacts::of($before, $played, $previousUci);
        usort($facts, fn (array $first, array $second): int => array_search($first['kind'], self::FACT_ORDER, true) <=> array_search($second['kind'], self::FACT_ORDER, true));
        $texts = [];
        $piece = $this->text('review.piece.' . strtolower($before->board[$played->from]));
        foreach (array_slice($facts, 0, self::MAX_FACTS) as $fact) {
            $square = Move::squareName($fact['squares'][0] ?? $played->to);
            $target = isset($fact['squares'][0]) ? strtolower($this->pieceOn($before->play($played), $fact['squares'][0])) : '';
            $values = ['piece' => $piece, 'square' => $square, 'target' => $target === '' ? '' : $this->text('review.piece.' . $target)];
            if ($fact['kind'] === 'opens_line') {
                $values['piece'] = $this->text('review.piece.' . strtolower($this->pieceOn($before->play($played), $fact['squares'][0])));
                $values['square'] = Move::squareName($fact['squares'][1] ?? $fact['squares'][0]);
            }
            $texts[] = $this->translator->text('review.fact.' . $fact['kind'], $values);
            if (in_array($fact['kind'], ['attacks', 'opens_line'], true)) {
                foreach ($fact['squares'] as $markedSquare) {
                    $drawings[] = 'G' . Move::squareName($markedSquare);
                }
            }
        }

        return $texts;
    }

    // ===== 3. Pressure =====

    /** @return list<string> */
    private function pressureTexts(GameLine $line, int $ply): array
    {
        $after = $line->after($ply);
        $mover = $line->moverOf($ply);
        $opponent = Position::opposite($mover);
        $texts = [];

        // Pressure on the king building up: more attacked squares than after the mover's last two moves.
        $now = count(MoveFacts::attackedKingZone($after, $opponent));
        $earlier = [];
        foreach ([$ply - 2, $ply - 4] as $earlierPly) {
            if ($earlierPly >= 0) {
                $earlier[] = count(MoveFacts::attackedKingZone($line->after($earlierPly), $opponent));
            }
        }
        if ($now >= MoveFacts::KING_PRESSURE_FROM && count($earlier) === 2 && $now > $earlier[0] && $earlier[0] >= $earlier[1]) {
            $texts[] = $this->translator->text('review.pressure.king', ['count' => $now]);
        }

        // A rook or queen on an open file towards the king.
        $kingFile = $after->kingSquare($opponent) % 8;
        $piece = $after->board[$line->moves[$ply]->to];
        if (in_array(strtolower($piece), ['r', 'q'], true) && $line->moves[$ply]->to % 8 === $kingFile && MoveFacts::isOpenFileFor($after, $kingFile, $mover)) {
            $texts[] = $this->text('review.pressure.open_file');
        }

        // From the 1400 band: an enemy piece with more attackers than defenders, newly.
        if ($this->fullPressure) {
            $newly = array_diff(MoveFacts::piecesUnderPressure($after, $opponent), MoveFacts::piecesUnderPressure($line->positions[$ply], $opponent));
            if ($newly !== [] && Detectors::hangingPieces($after, $opponent) === []) {
                $square = array_values($newly)[0];
                $texts[] = $this->translator->text('review.pressure.piece', [
                    'piece' => $this->text('review.piece.' . strtolower($after->board[$square])), 'square' => Move::squareName($square),
                ]);
            }
        }

        return $texts;
    }

    // ===== Helpers =====

    /**
     * The first pattern a tag claims for the move that Detectors confirms.
     *
     * @param list<string> $tags
     */
    private function confirmedPattern(Position $before, Move $move, array $tags, string $prefix): ?string
    {
        $claimed = [];
        foreach ($tags as $tag) {
            if (str_starts_with($tag, $prefix)) {
                $claimed[] = substr($tag, strlen($prefix));
            }
        }
        if ($claimed === []) {
            return null;
        }
        foreach (Detectors::patternsOf($before, $move) as $pattern) {
            if (in_array($pattern['kind'], $claimed, true)) {
                return $pattern['kind'];
            }
        }

        return null;
    }

    private static function sanOf(Position $position, string $uci): string
    {
        $reading = LineReading::read($position, [$uci]);

        return $reading['sans'][0] ?? $uci;
    }

    private function pieceOn(Position $position, int $square): string
    {
        return $position->board[$square];
    }

    private function text(string $key): string
    {
        return $this->translator->text($key);
    }
}
