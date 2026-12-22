<?php

/***************************
 * THE GAME ANALYSES TABLE *
 ***************************/

declare(strict_types=1);

namespace PhpChess\Infra\Review;

use PhpChess\Infra\Repository;

/**
 * Used by ReviewController through the services. All SQL for the game_analyses
 * table: one row per player and game. The facts are the checked per-ply facts
 * from AnalysisFacts::clean(), kept as JSON until the analysis is finished, so
 * a closed page resumes where it stopped.
 *
 * A row is returned as an array: {id, user_id, game_id, created_at, facts
 * (list), plies_done, analysis_board_id, review_board_id}.
 */
final class GameAnalysisRepository extends Repository
{
    /******************************************************
     * GAME ANALYSES TABLE: A PLAYER'S ANALYSIS OF A GAME *
     ******************************************************/

    /**
     * The analysis of this game by this player, or null.
     *
     * @return array{id: int, user_id: int, game_id: int, created_at: int, facts: list<array<mixed>>, plies_done: int, analysis_board_id: int|null, review_board_id: int|null}|null (PHPStan strict code check)
     */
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

    /***********************************************
     * GAME ANALYSES TABLE: ANALYSES STARTED TODAY *
     ***********************************************/

    /** How many analyses the member started in the last 24 hours. */
    public function countStartedSince(int $userId, int $since): int
    {
        return self::intOf($this->database->fetchValue(
            'SELECT COUNT(*) FROM ' . $this->table('game_analyses') . ' WHERE user_id = ? AND created_at >= ?',
            [$userId, self::dateTime($since)],
        ));
    }

    /*******************************************
     * GAME ANALYSES TABLE: CREATE AN ANALYSIS *
     *******************************************/

    /** A new, empty analysis. */
    public function create(int $userId, int $gameId): void
    {
        $this->database->run(
            'INSERT INTO ' . $this->table('game_analyses') . ' (user_id, game_id, created_at, facts, plies_done) VALUES (?, ?, ?, ?, 0)',
            [$userId, $gameId, $this->now(), '[]'],
        );
    }

    /***************************************
     * GAME ANALYSES TABLE: SAVE THE FACTS *
     ***************************************/

    /**
     * Stores the facts so far.
     *
     * @param list<array<mixed>> $facts (PHPStan strict code check)
     */
    public function saveFacts(int $analysisId, array $facts): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('game_analyses') . ' SET facts = ?, plies_done = ? WHERE id = ?',
            [(string) json_encode($facts), count($facts), $analysisId],
        );
    }

    /************************************
     * GAME ANALYSES TABLE: START AGAIN *
     ************************************/

    /** Starts an analysis again from nothing; created_at stays, so it is not a new one for the daily limit. */
    public function restart(int $analysisId): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('game_analyses') . ' SET facts = ?, plies_done = 0, analysis_board_id = NULL, review_board_id = NULL WHERE id = ?',
            ['[]', $analysisId],
        );
    }

    /************************************************
     * GAME ANALYSES TABLE: LINK THE ANALYSIS BOARD *
     ************************************************/

    /**
     * Notes the study board the analysis was written to.
     */
    public function setAnalysisBoard(int $analysisId, int $boardId): void
    {
        $this->database->run('UPDATE ' . $this->table('game_analyses') . ' SET analysis_board_id = ? WHERE id = ?', [$boardId, $analysisId]);
    }

    /**********************************************
     * GAME ANALYSES TABLE: LINK THE REVIEW BOARD *
     **********************************************/

    /**
     * Notes the study board the review was written to.
     */
    public function setReviewBoard(int $analysisId, int $boardId): void
    {
        $this->database->run('UPDATE ' . $this->table('game_analyses') . ' SET review_board_id = ? WHERE id = ?', [$boardId, $analysisId]);
    }
}
