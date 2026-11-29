<?php

declare(strict_types=1);

namespace PhpChess\Infra\Review;

use PhpChess\Infra\Repository;

/**
 * Game analyses and reviews (Tutor-3, A137-A142): table game_analyses (migration 15).
 *
 * One row per player and game. The facts are the checked per-ply facts
 * from AnalysisFacts::clean(), kept as JSON until the analysis is finished,
 * so a closed page resumes where it stopped (A141).
 *
 * A row is returned as an array:
 * {id, user_id, game_id, created_at, facts (list), plies_done, analysis_board_id, review_board_id}.
 */
final class GameAnalysisRepository extends Repository
{
    /** @return array{id: int, user_id: int, game_id: int, created_at: int, facts: list<array<mixed>>, plies_done: int, analysis_board_id: int|null, review_board_id: int|null}|null */
    public function find(int $userId, int $gameId): ?array
    {
        $row = $this->database->fetchRow(
            'SELECT id, user_id, game_id, created_at, facts, plies_done, analysis_board_id, review_board_id FROM ' . $this->table('game_analyses')
            . ' WHERE user_id = ? AND game_id = ?',
            [$userId, $gameId],
        );
        if ($row === null) {
            return null;
        }
        $facts = json_decode(self::textOf($row['facts']), true);

        return [
            'id' => self::intOf($row['id']),
            'user_id' => self::intOf($row['user_id']),
            'game_id' => self::intOf($row['game_id']),
            'created_at' => self::timestampOrNull($row['created_at']) ?? 0,
            'facts' => is_array($facts) ? array_values(array_filter($facts, 'is_array')) : [],
            'plies_done' => self::intOf($row['plies_done']),
            'analysis_board_id' => self::intOrNull($row['analysis_board_id']),
            'review_board_id' => self::intOrNull($row['review_board_id']),
        ];
    }

    /** How many analyses the member started in the last 24 hours (A142). */
    public function countStartedSince(int $userId, int $since): int
    {
        return self::intOf($this->database->fetchValue(
            'SELECT COUNT(*) FROM ' . $this->table('game_analyses') . ' WHERE user_id = ? AND created_at >= ?',
            [$userId, self::dateTime($since)],
        ));
    }

    /** A new, empty analysis. */
    public function create(int $userId, int $gameId): void
    {
        $this->database->run(
            'INSERT INTO ' . $this->table('game_analyses') . ' (user_id, game_id, created_at, facts, plies_done) VALUES (?, ?, ?, ?, 0)',
            [$userId, $gameId, $this->now(), '[]'],
        );
    }

    /**
     * Stores the facts so far.
     *
     * @param list<array<mixed>> $facts
     */
    public function saveFacts(int $analysisId, array $facts): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('game_analyses') . ' SET facts = ?, plies_done = ? WHERE id = ?',
            [(string) json_encode($facts), count($facts), $analysisId],
        );
    }

    /** Starts an analysis again from nothing (A147); created_at stays, so it is not a new one for the daily limit. */
    public function restart(int $analysisId): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('game_analyses') . ' SET facts = ?, plies_done = 0, analysis_board_id = NULL, review_board_id = NULL WHERE id = ?',
            ['[]', $analysisId],
        );
    }

    public function setAnalysisBoard(int $analysisId, int $boardId): void
    {
        $this->database->run('UPDATE ' . $this->table('game_analyses') . ' SET analysis_board_id = ? WHERE id = ?', [$boardId, $analysisId]);
    }

    public function setReviewBoard(int $analysisId, int $boardId): void
    {
        $this->database->run('UPDATE ' . $this->table('game_analyses') . ' SET review_board_id = ? WHERE id = ?', [$boardId, $analysisId]);
    }
}
