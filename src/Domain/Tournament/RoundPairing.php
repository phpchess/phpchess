<?php

/********************************
 * PAIR A ROUND OF A TOURNAMENT *
 ********************************/

declare(strict_types=1);

namespace PhpChess\Domain\Tournament;

use PhpChess\Infra\Tournament\TournamentRepository;

/**
 * Called by TournamentRounds, LeagueDivisions and the tournament pages.
 * Works out who plays whom: the Berger tables for Round Robin and each
 * League division, the Dutch system for Swiss, the bracket for a
 * knockout, and what a bye is worth. It only reads the tournament; the
 * boards it returns are stored by TournamentRounds. For a knockout it also
 * says who won each match and what a match still needs (a second game,
 * an armageddon game).
 */
final class RoundPairing
{
    public function __construct(
        private readonly TournamentRepository $tournaments, // the tournaments, tournament_players and tournament_pairings tables
    ) {
    }

    /*********************************************
     * ROUND PAIRING: MAKE THE BOARDS OF A ROUND *
     *********************************************/

    /**
     * The boards of round $number for the tournament's format: the Berger
     * tables (Round Robin, League), the Dutch system (Swiss) or the bracket
     * (knockout). Returns null when the tournament has no more rounds.
     *
     * @return list<array{division: int, board: int, white: int, black: ?int, match: int, bye: string}>|null
     */
    public function boardsOfRound(Tournament $tournament, int $number): ?array
    {
        return match ($tournament->format) {
            Tournament::FORMAT_SWISS => $this->swissBoards($tournament, $number),
            Tournament::FORMAT_KNOCKOUT => $this->knockoutBoards($tournament, $number),
            default => $this->fixedBoards($tournament, $number),
        };
    }

    /**************************************
     * ROUND PAIRING: WHAT A BYE IS WORTH *
     **************************************/

    /**
     * What a bye is worth: in Round Robin and League nothing, it is not a
     * game (A100); in a knockout the player goes through; in Swiss the
     * organiser's setting (a full point by default; an absence half a point).
     */
    public function byeHalves(Tournament $tournament, string $byeKind): int
    {
        if ($tournament->format === Tournament::FORMAT_KNOCKOUT) {
            return 2;
        }
        if ($tournament->hasFixedTables()) {
            return 0;
        }

        return $byeKind === Pairing::OUTCOME_ABSENCE_BYE ? $tournament->absenceByeHalves : $tournament->byeHalves;
    }

    /***********************************************
     * ROUND PAIRING: THE PLAYERS OF EACH DIVISION *
     ***********************************************/

    /**
     * The players of each division (1, 2, ...), ordered by seed. For
     * formats without divisions everyone is in division 0.
     *
     * @param list<TournamentPlayer> $players
     * @param array<int, int> $overrides  user id => division, for players being placed
     * @return array<int, list<TournamentPlayer>>
     */
    public function divisionsOf(array $players, array $overrides = []): array
    {
        $divisions = [];
        foreach ($players as $player) {
            if ($player->state === TournamentPlayer::STATE_REMOVED) {
                continue;
            }
            $divisions[$overrides[$player->userId] ?? $player->division][] = $player;
        }
        ksort($divisions);
        foreach ($divisions as $division => $members) {
            usort($members, fn (TournamentPlayer $a, TournamentPlayer $b): int => [$a->seed, $a->username] <=> [$b->seed, $b->username]);
            $divisions[$division] = $members;
        }

        return $divisions;
    }

    /*************************************************
     * ROUND PAIRING: A PLAYER FOR THE SWISS PAIRING *
     *************************************************/

    /**
     * What the Dutch pairing needs to know about a player, from their boards.
     *
     * @param list<Pairing> $pairings
     */
    public static function swissPlayer(TournamentPlayer $player, array $pairings, int $roundToPair = 0): SwissPlayer
    {
        $halves = 0;
        $colours = [];
        $opponents = [];
        $hadBye = false;
        $unplayed = 0;
        foreach ($pairings as $pairing) {
            if (!$pairing->involves($player->userId)) {
                continue;
            }
            if ($pairing->counts() && !$pairing->wasPlayed()) {
                $unplayed++;
            }
            if ($pairing->counts()) {
                $halves += $pairing->halvesOf($player->userId);
            }
            // Only games really played count as met: after a forfeit the two may meet again (FIDE C.04.1).
            $opponentId = $pairing->opponentOf($player->userId);
            if ($pairing->wasPlayed() && $opponentId !== null) {
                $colours[] = $pairing->colourOf($player->userId);
                $opponents[] = $opponentId;
            }
            // C2: after a bye, or a win's worth of points without playing, no second bye.
            if ($pairing->counts() && !$pairing->wasPlayed() && $pairing->halvesOf($player->userId) === 2) {
                $hadBye = true;
            }
        }

        return new SwissPlayer(
            $player->userId,
            $player->seed,
            $halves,
            $colours,
            $opponents,
            $hadBye,
            $unplayed,
            self::floatIn($player->userId, $roundToPair - 1, $pairings),
            self::floatIn($player->userId, $roundToPair - 2, $pairings),
        );
    }

    /**************************************************
     * ROUND PAIRING: THE MATCHES OF A KNOCKOUT ROUND *
     **************************************************/

    /**
     * Each match of a knockout round: decided or not, its winner and loser,
     * and what it still needs ("game" for the second game, "armageddon").
     *
     * @param array<int, int> $seedOf
     * @return list<array{match: int, decided: bool, winner: ?int, loser: ?int, needs: string}>
     */
    public function knockoutResults(Tournament $tournament, int $round, array $seedOf): array
    {
        $byMatch = [];
        foreach ($this->tournaments->pairings($tournament->id) as $pairing) {
            if ($pairing->round === $round) {
                $byMatch[$pairing->matchNumber][] = $pairing;
            }
        }
        ksort($byMatch);
        $results = [];
        foreach ($byMatch as $matchNumber => $boards) {
            $results[] = ['match' => $matchNumber] + self::matchResult($boards, $tournament->knockoutGames, $seedOf);
        }

        return $results;
    }

    /***************************************************
     * ROUND PAIRING: THE RESULT OF ONE KNOCKOUT MATCH *
     ***************************************************/

    /**
     * The result of one match from its boards.
     *
     * @param list<Pairing> $boards
     * @param array<int, int> $seedOf
     * @return array{decided: bool, winner: ?int, loser: ?int, needs: string}
     */
    public static function matchResult(array $boards, int $gamesPerMatch, array $seedOf): array
    {
        $first = $boards[0];
        if ($first->isBye()) {
            return ['decided' => $first->isDone(), 'winner' => $first->whiteId, 'loser' => null, 'needs' => ''];
        }
        $playerA = $first->whiteId;
        $playerB = (int) $first->blackId;
        $regular = array_values(array_filter($boards, fn (Pairing $board): bool => !$board->isArmageddon));
        $armageddon = array_values(array_filter($boards, fn (Pairing $board): bool => $board->isArmageddon));

        foreach ($boards as $board) {
            if (!$board->counts()) {
                return ['decided' => false, 'winner' => null, 'loser' => null, 'needs' => ''];
            }
        }
        // Nobody turned up to any game: both are out.
        $allDoubleForfeits = array_filter($regular, fn (Pairing $board): bool => $board->outcome !== Pairing::OUTCOME_DOUBLE_FORFEIT) === [];
        if ($allDoubleForfeits) {
            return ['decided' => true, 'winner' => null, 'loser' => null, 'needs' => ''];
        }
        if (count($regular) < $gamesPerMatch) {
            return ['decided' => false, 'winner' => null, 'loser' => null, 'needs' => 'game'];
        }
        $scoreA = 0;
        $scoreB = 0;
        foreach ($regular as $board) {
            $scoreA += $board->halvesOf($playerA);
            $scoreB += $board->halvesOf($playerB);
        }
        if ($scoreA !== $scoreB) {
            return $scoreA > $scoreB
                ? ['decided' => true, 'winner' => $playerA, 'loser' => $playerB, 'needs' => '']
                : ['decided' => true, 'winner' => $playerB, 'loser' => $playerA, 'needs' => ''];
        }
        if ($armageddon === []) {
            return ['decided' => false, 'winner' => null, 'loser' => null, 'needs' => 'armageddon'];
        }
        // Armageddon: a draw counts as a win for Black (A100).
        $decider = $armageddon[count($armageddon) - 1];
        $winner = $decider->whiteHalves === 2 ? $decider->whiteId : (int) $decider->blackId;

        return ['decided' => true, 'winner' => $winner, 'loser' => $winner === $playerA ? $playerB : $playerA, 'needs' => ''];
    }

    /******************************************
     * ROUND PAIRING: HELPERS FOR EACH FORMAT *
     ******************************************/

    /**
     * Round Robin and League: the Berger tables, per division (T-02, T-05).
     *
     * @return list<array{division: int, board: int, white: int, black: ?int, match: int, bye: string}>|null
     */
    private function fixedBoards(Tournament $tournament, int $number): ?array
    {
        $players = $this->tournaments->players($tournament->id);
        $boards = [];
        $anyRound = false;
        foreach ($this->divisionsOf($players) as $division => $divisionPlayers) {
            $rounds = BergerTables::rounds(count($divisionPlayers), $tournament->isDoubleRound);
            if (!isset($rounds[$number - 1])) {
                continue;
            }
            $anyRound = true;
            $boardNumber = 1;
            foreach ($rounds[$number - 1] as [$whiteSeed, $blackSeed]) {
                $white = $divisionPlayers[$whiteSeed - 1];
                $black = $blackSeed === null ? null : $divisionPlayers[$blackSeed - 1];
                // A player removed from the tournament (A108) is as if they never played.
                if ($white->state === TournamentPlayer::STATE_REMOVED || ($black !== null && $black->state === TournamentPlayer::STATE_REMOVED)) {
                    continue;
                }
                $boards[] = [
                    'division' => $division,
                    'board' => $boardNumber++,
                    'white' => $white->userId,
                    'black' => $black?->userId,
                    'bye' => $black === null ? Pairing::OUTCOME_BYE : '',
                    'match' => 0,
                ];
            }
        }

        return $anyRound ? $boards : null;
    }

    /**
     * Swiss: the Dutch system for the players still in, absence byes for
     * those away this round (T-03, A99, A108).
     *
     * @return list<array{division: int, board: int, white: int, black: ?int, match: int, bye: string}>|null
     */
    private function swissBoards(Tournament $tournament, int $number): ?array
    {
        if ($number > max(1, $tournament->roundsPlanned)) {
            return null;
        }
        $absences = $this->tournaments->absences($tournament->id);
        $pairings = $this->tournaments->pairings($tournament->id);
        $boards = [];
        $present = [];
        foreach ($this->tournaments->players($tournament->id) as $player) {
            if (!$player->isActive() || $player->joinedRound > $number) {
                continue;
            }
            if (in_array($number, $absences[$player->userId] ?? [], true)) {
                $boards[] = ['division' => 0, 'board' => 0, 'white' => $player->userId, 'black' => null, 'match' => 0, 'bye' => Pairing::OUTCOME_ABSENCE_BYE];
                continue;
            }
            $present[] = self::swissPlayer($player, $pairings, $number);
        }
        $roundCount = max(1, $tournament->roundsPlanned);
        $result = (new DutchPairing())->pair($present, $roundCount, $number === $roundCount);
        if ($result === null) {
            return null;
        }
        $boardNumber = 1;
        $paired = [];
        foreach ($result['boards'] as [$whiteId, $blackId]) {
            $paired[] = ['division' => 0, 'board' => $boardNumber++, 'white' => $whiteId, 'black' => $blackId, 'match' => 0, 'bye' => ''];
        }
        if ($result['byeId'] !== null) {
            $paired[] = ['division' => 0, 'board' => $boardNumber++, 'white' => $result['byeId'], 'black' => null, 'match' => 0, 'bye' => Pairing::OUTCOME_BYE];
        }
        foreach ($boards as $absence) {
            $absence['board'] = $boardNumber++;
            $paired[] = $absence;
        }

        return $paired;
    }

    /**
     * A player's float in one round (FIDE 1.4): "down" after playing a
     * lower-scored opponent or scoring without playing, "up" after playing
     * a higher-scored one, "" otherwise. Scores are those before that round.
     *
     * @param list<Pairing> $pairings
     */
    private static function floatIn(int $userId, int $round, array $pairings): string
    {
        if ($round < 1) {
            return '';
        }
        $board = null;
        $scoreBefore = [];
        foreach ($pairings as $pairing) {
            if ($pairing->round < $round && $pairing->counts()) {
                $scoreBefore[$pairing->whiteId] = ($scoreBefore[$pairing->whiteId] ?? 0) + $pairing->whiteHalves;
                if ($pairing->blackId !== null) {
                    $scoreBefore[$pairing->blackId] = ($scoreBefore[$pairing->blackId] ?? 0) + $pairing->blackHalves;
                }
            }
            if ($pairing->round === $round && $pairing->involves($userId) && $pairing->counts()) {
                $board = $pairing;
            }
        }
        if ($board === null) {
            return '';
        }
        if (!$board->wasPlayed()) {
            return $board->halvesOf($userId) > 0 ? SwissPlayer::FLOAT_DOWN : '';
        }
        $own = $scoreBefore[$userId] ?? 0;
        $opponent = $scoreBefore[(int) $board->opponentOf($userId)] ?? 0;
        if ($own === $opponent) {
            return '';
        }

        return $own > $opponent ? SwissPlayer::FLOAT_DOWN : SwissPlayer::FLOAT_UP;
    }

    /**
     * Knockout: round 1 from the bracket, later rounds from the winners
     * (T-04, A100). The final round also gets the match for third place
     * when the organiser wants one.
     *
     * @return list<array{division: int, board: int, white: int, black: ?int, match: int, bye: string}>|null
     */
    private function knockoutBoards(Tournament $tournament, int $number): ?array
    {
        $players = $this->tournaments->players($tournament->id);
        usort($players, fn (TournamentPlayer $a, TournamentPlayer $b): int => $a->seed <=> $b->seed);
        // After the final (and the match for third place, played beside it) there is nothing more.
        if ($number > KnockoutBracket::roundCount(count($players))) {
            return null;
        }
        $seedOf = [];
        foreach ($players as $player) {
            $seedOf[$player->userId] = $player->seed;
        }

        // --- Who is still in: in bracket order, null where nobody came through ---
        if ($number === 1) {
            $slots = [];
            foreach (KnockoutBracket::firstRound(count($players)) as [$topSeed, $bottomSeed]) {
                $slots[] = $players[$topSeed - 1]->userId;
                $slots[] = $bottomSeed === null ? null : $players[$bottomSeed - 1]->userId;
            }
            $losers = [];
        } else {
            $results = $this->knockoutResults($tournament, $number - 1, $seedOf);
            $slots = array_map(fn (array $match): ?int => $match['winner'], $results);
            $losers = array_map(fn (array $match): ?int => $match['loser'], $results);
            $stillIn = array_filter($slots, fn (?int $userId): bool => $userId !== null);
            if (count($slots) < 2 || count($stillIn) < 2) {
                return null;
            }
        }

        $boards = [];
        $matchNumber = 1;
        for ($i = 0; $i + 1 < count($slots); $i += 2) {
            $boards = [...$boards, ...self::knockoutMatch($slots[$i], $slots[$i + 1], $matchNumber, $seedOf)];
            $matchNumber++;
        }

        // --- The match for third place, beside the final (A100) ---
        $isFinal = count($slots) === 2;
        if ($isFinal && $tournament->hasThirdPlaceMatch && count($losers) === 2 && $losers[0] !== null && $losers[1] !== null) {
            $boards = [...$boards, ...self::knockoutMatch($losers[0], $losers[1], $matchNumber, $seedOf)];
        }

        return $boards;
    }

    /**
     * The first board of one knockout match: the higher seed has White in
     * game 1; a lone player has a bye and goes through.
     *
     * @param array<int, int> $seedOf
     * @return list<array{division: int, board: int, white: int, black: ?int, match: int, bye: string}>
     */
    private static function knockoutMatch(?int $first, ?int $second, int $matchNumber, array $seedOf): array
    {
        if ($first === null && $second === null) {
            return [];
        }
        if ($first === null || $second === null) {
            return [['division' => 0, 'board' => $matchNumber, 'white' => (int) ($first ?? $second), 'black' => null, 'match' => $matchNumber, 'bye' => Pairing::OUTCOME_BYE]];
        }
        [$higher, $lower] = ($seedOf[$first] ?? 0) <= ($seedOf[$second] ?? 0) ? [$first, $second] : [$second, $first];

        return [['division' => 0, 'board' => $matchNumber, 'white' => $higher, 'black' => $lower, 'match' => $matchNumber, 'bye' => '']];
    }
}
