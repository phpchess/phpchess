<?php

/****************************************
 * A PLAYER'S ARCHIVED GAMES, VIEW ONLY *
 ****************************************/

declare(strict_types=1);

namespace PhpChess\Domain\System;

/**
 * A player's archived games, view only.
 *
 * When the admin archives old games (Archive.php), they leave the database
 * but stay in the archive files in storage/archives/ (one compact JSON line
 * per row). This class reads those files and finds one player's games and
 * their moves. Nothing here writes: the games can be looked at, not played,
 * analysed or changed. Bringing them back is the admin's restore.
 *
 * Used by ContactAdminController.
 */
final class ArchivedGames
{
    /** At most this many games are listed, newest first. */
    private const int MOST_GAMES = 500;

    public function __construct(private readonly string $archiveFolder)
    {
    }

    /****************************
     * ARCHIVED GAMES: LIST FOR *
     ****************************/

    /**
     * One player's archived games, newest first.
     *
     * @return list<array{id: int, white_id: int, black_id: int, result: string, ended_at: string}> (PHPStan strict code check)
     */
    public function listFor(int $userId): array
    {
        $games = [];
        $this->eachLine(function (string $table, array $row) use ($userId, &$games): void {
            if ($table !== 'games' || !self::isPlayerOf($row, $userId)) {
                return;
            }
            $games[] = [
                'id' => self::intOf($row['id'] ?? 0),
                'white_id' => self::intOf($row['white_id'] ?? 0),
                'black_id' => self::intOf($row['black_id'] ?? 0),
                'result' => self::textOf($row['result'] ?? ''),
                'ended_at' => self::textOf($row['ended_at'] ?? ''),
            ];
        });
        usort($games, fn (array $a, array $b): int => strcmp($b['ended_at'], $a['ended_at']));

        return array_slice($games, 0, self::MOST_GAMES);
    }

    /****************************
     * ARCHIVED GAMES: GAME FOR *
     ****************************/

    /**
     * One archived game of this player with its moves, or null when it is
     * not in an archive or not theirs.
     *
     * @return array{id: int, white_id: int, black_id: int, result: string, ended_at: string, start_fen: string, moves: list<string>}|null (PHPStan strict code check)
     */
    public function gameFor(int $userId, int $gameId): ?array
    {
        $game = null;
        $movesByPly = [];
        $this->eachLine(function (string $table, array $row) use ($userId, $gameId, &$game, &$movesByPly): void {
            if (self::intOf($row['id'] ?? 0) === $gameId && $table === 'games' && self::isPlayerOf($row, $userId)) {
                $game = $row;
            }
            if ($table === 'game_moves' && self::intOf($row['game_id'] ?? 0) === $gameId) {
                $movesByPly[self::intOf($row['ply'] ?? 0)] = self::textOf($row['san'] ?? '');
            }
        });
        if ($game === null) {
            return null;
        }
        ksort($movesByPly);

        return [
            'id' => $gameId,
            'white_id' => self::intOf($game['white_id'] ?? 0),
            'black_id' => self::intOf($game['black_id'] ?? 0),
            'result' => self::textOf($game['result'] ?? ''),
            'ended_at' => self::textOf($game['ended_at'] ?? ''),
            'start_fen' => self::textOf($game['start_fen'] ?? ''),
            'moves' => array_values($movesByPly),
        ];
    }

    /*************************************
     * ARCHIVED GAMES: READING THE FILES *
     *************************************/

    /**
     * Calls $handle(table, row) for every row of every archive file.
     *
     * @param callable(string, array<string, mixed>): void $handle (PHPStan strict code check)
     */
    private function eachLine(callable $handle): void
    {
        $files = glob($this->archiveFolder . '/archive-before-*.jsonl.gz');
        foreach ($files === false ? [] : $files as $path) {
            $file = @gzopen($path, 'rb');
            if ($file === false) {
                continue;
            }
            gzgets($file); // The first line says what the file is.
            while (($line = gzgets($file)) !== false) {
                $entry = json_decode($line, true);
                if (is_array($entry) && is_string($entry['t'] ?? null) && is_array($entry['r'] ?? null)) {
                    /** @var array<string, mixed> $row (PHPStan strict code check) */
                    $row = $entry['r'];
                    $handle($entry['t'], $row);
                }
            }
            gzclose($file);
        }
    }

    /** @param array<string, mixed> $game (PHPStan strict code check) */
    private static function isPlayerOf(array $game, int $userId): bool
    {
        return self::intOf($game['white_id'] ?? 0) === $userId || self::intOf($game['black_id'] ?? 0) === $userId;
    }

    private static function intOf(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function textOf(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
