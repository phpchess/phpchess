<?php
/**
 * The game page (A36, G-04, G-09, G-10, G-11, G-22), in one column so the
 * board can be as big as the screen allows:
 *
 *   header      White (with a white queen) left, the clock in the middle,
 *               Black (with a black queen) right; under it whose turn it is
 *   board       as big as the shorter side of the window allows (play.css)
 *   icon bar    flip, planning board, replay, PGN, then the game buttons
 *               (draw offer, abort, resign)
 *   below       offers and requests, then the move list
 *   The status line, the game buttons and the offers come from
 *   play/game_parts.php, so the script can swap them without a reload (Play-5).
 *
 * The page has three modes, switched by game-page.js:
 *   - play:     the real board, the icon bar, the move list as a line;
 *   - replay:   the replay bar (start, play backwards, step back, pause,
 *               play, step on, fast forward, end, PGN, close) and the move
 *               list as a table (number | White | Black), every move clickable;
 *   - planning: try moves for both sides; nothing is sent; no move list.
 *   Replay and planning use the admin's second board colours, so they can
 *   not be taken for the live board.
 *
 * Moves are made on the board by dragging or by tapping two squares; they
 * need JavaScript. Without it the board is drawn as a table of pieces, and
 * the game buttons (draw, resign, ...) still work as plain forms.
 *
 * Icons are drawn once in templates/play/icons.php and used by id.
 *
 * Timed games (Play-2, A46): each player's clock stands next to their name
 * and the time control in the middle; the script counts the running clock
 * down from what the server said. While the opponent is to move, a move on
 * the board is kept as a premove (G-17). Under the offers, the players can
 * propose a new pace for the game (G-23).
 *
 * Variables: $game (Game), $moves (list of array{ply, uci, san, fen_after}),
 * $usernames (array of id => name), $viewerId (int), $stateJson (string),
 * $canAbort (bool), $abortRule (string), $whiteRating and $blackRating
 * (array{rating: int, games_played: int, is_newbie: bool, is_provisional: bool}),
 * $boardTheme and $planningBoardTheme (string), $paceChoices (list of "5+3" / "3d"),
 * $currentPace (string), $basePath, $csrfToken, $t, $template.
 * $tournamentLine: for a tournament game (Tour-1, Tour-3), array{id, name, round},
 * else null: a line under the status leads back to the tournament, so a
 * finished game stays on the board with its result and the way on.
 * $computer: when the viewer plays the computer (Engine-1), array{colour, name,
 * engineJson, depthCap}, else null. Then the engine runs in this page
 * (computer-opponent.js) and there are no draw offers, pace changes or rematches.
 * $tutor: for the student of a ladder tutor game (Tutor-10, A197-A204),
 * array{json, announce, faceUrl, chapter}, else null. Then tutor-opponent.js runs
 * instead of computer-opponent.js, and the tutor's STOP panel shows under
 * the board (A201).
 */

use PhpChess\Domain\Chess\Position;

$viewerColour = $game->colourOf($viewerId);
$computerOpponent = $computer !== null;
$position = $game->position();
$showBlackAtBottom = $viewerColour === Position::BLACK;
$gamePath = $basePath . '/games/' . $game->id;
$spriteUrl = $basePath . '/assets/vendor/cm-chessboard/assets/pieces/standard.svg';

$pieceSymbols = [
    'K' => '♔', 'Q' => '♕', 'R' => '♖', 'B' => '♗', 'N' => '♘', 'P' => '♙',
    'k' => '♚', 'q' => '♛', 'r' => '♜', 'b' => '♝', 'n' => '♞', 'p' => '♟',
];

/** A clock for the page before the script runs: "4:58". */
$clockText = fn (?int $milliseconds): string => $milliseconds === null ? '' : intdiv(max(0, $milliseconds), 60000) . ':' . str_pad((string) intdiv(max(0, $milliseconds) % 60000, 1000), 2, '0', STR_PAD_LEFT);

/** A player's name with the rating as A30 says: nothing for a newbie, "?" while provisional. */
$playerName = function (int $playerId, array $rating) use ($usernames, $t, $template): string {
    // A computer's " (computer)" shows as the computer icon (A227).
    $name = '<strong>' . $template->render('partials/player_name', ['name' => $usernames[$playerId] ?? '?', 't' => $t, 'template' => $template]) . '</strong>';
    if ($rating['is_newbie']) {
        return $name . ' <span class="muted">(' . e($t->text('rating.newbie')) . ')</span>';
    }

    return $name . ' <span class="muted">(' . e($rating['rating']) . ($rating['is_provisional'] ? '?' : '') . ')</span>';
};
$whitePlayerHtml = $playerName($game->whiteId, $whiteRating);
$blackPlayerHtml = $playerName($game->blackId, $blackRating);

// The parts that change with offers and the game's end (templates/play/game_parts.php, Play-5).
$partVariables = [
    'game' => $game, 'viewerId' => $viewerId, 'computer' => $computer, 'canAbort' => $canAbort,
    'abortRule' => $abortRule, 'paceChoices' => $paceChoices, 'currentPace' => $currentPace,
    'basePath' => $basePath, 'csrfToken' => $csrfToken, 't' => $t, 'template' => $template,
];
?>
<?= $template->render('play/icons', []) ?>

<div class="game-page<?= $tutor !== null ? ' has-tutor' : '' ?>" id="game-page"
     data-state="<?= e($stateJson) ?>"
     data-base-path="<?= e($basePath) ?>"
     data-csrf-token="<?= e($csrfToken) ?>"
     data-viewer-colour="<?= e($viewerColour ?? '') ?>"
     data-rated-person="<?= $game->isRated && !$computerOpponent && $tutor === null ? 'yes' : 'no' ?>"
     data-board-theme="<?= e($boardTheme) ?>"
     data-planning-board-theme="<?= e($planningBoardTheme) ?>"
     data-text-your-move="<?= e($t->text('game.your_move')) ?>"
     data-text-waiting-white="<?= e($t->text('game.waiting_for_white')) ?>"
     data-text-waiting-black="<?= e($t->text('game.waiting_for_black')) ?>"
     data-text-sending="<?= e($t->text('game.sending_move')) ?>"
     data-text-move-failed="<?= e($t->text('game.move_failed')) ?>"
     data-text-move-queued="<?= e($t->text('game.move_queued')) ?>"
     data-text-days="<?= e($t->text('game.clock_days')) ?>"
     data-text-planning="<?= e($t->text('game.planning_board')) ?>"
     data-text-replay="<?= e($t->text('game.replay')) ?>"
     data-text-white="<?= e($t->text('game.white')) ?>"
     data-text-black="<?= e($t->text('game.black')) ?>"
     data-text-premove="<?= e($t->text('game.premove_set')) ?>"
     data-text-opponent-gone="<?= e($t->text('game.opponent_disconnected')) ?>"
     <?php if ($computerOpponent) : ?>
     data-computer-colour="<?= e($computer['colour']) ?>"
     data-computer-engine="<?= e($computer['engineJson']) ?>"
     data-computer-depth-cap="<?= e($computer['depthCap']) ?>"
     data-computer-delay="<?= e($computer['delay']) ?>"
     data-text-computer-thinking="<?= e($t->text('computer.thinking', ['name' => $computer['name']])) ?>"
     data-text-computer-failed="<?= e($t->text('computer.engine_failed')) ?>"
     data-computer-reply-waiting="<?= e($computer['replyText']) ?>"
     <?php endif; ?>
     <?php if ($tutor !== null) : ?>
     data-tutor="<?= e($tutor['json']) ?>"
     <?php endif; ?>>

    <!-- ===== Above the board: White | clock | Black ===== -->
    <div class="game-header">
        <span class="header-player">
            <svg class="header-queen" viewBox="0 0 40 40" aria-label="<?= e($t->text('game.white')) ?>"><use href="<?= e($spriteUrl) ?>#wq"/></svg>
            <span><?= $whitePlayerHtml ?></span>
            <span class="material-count" data-material="w"></span>
            <?php if ($game->isTimed()) : ?>
                <span class="player-clock" id="clock-w"><?= e($clockText($game->whiteMsLeft)) ?></span>
            <?php endif; ?>
        </span>
        <?php // Whose turn: an arrow left of the clock for White, right of it for Black (Play-10, A144). ?>
        <span class="header-middle">
        <span class="turn-arrow" data-turn="w" hidden title="<?= e($t->text('game.white_to_move')) ?>"><?= $template->render('partials/icon', ['icon' => 'turn-left']) ?></span>
        <span class="header-clock" id="game-clock"
              data-deadline="<?= e($game->isRunning() && $game->moveDeadlineAt !== null ? gmdate('Y-m-d\TH:i:s\Z', $game->moveDeadlineAt) : '') ?>"
              title="<?= e($game->moveDeadlineAt !== null ? $t->text('game.deadline', ['time' => gmdate('Y-m-d H:i', $game->moveDeadlineAt) . ' UTC']) : '') ?>">
            <?php if ($game->isTimed()) : ?>
                <?= e($game->timeControl) ?>
            <?php elseif ($game->isRunning() && $game->moveDeadlineAt !== null) : ?>
                <?= e(gmdate('Y-m-d H:i', $game->moveDeadlineAt)) ?>
            <?php endif; ?>
        </span>
        <span class="turn-arrow" data-turn="b" hidden title="<?= e($t->text('game.black_to_move')) ?>"><?= $template->render('partials/icon', ['icon' => 'turn-right']) ?></span>
        </span>
        <span class="header-player header-player-black">
            <?php if ($game->isTimed()) : ?>
                <span class="player-clock" id="clock-b"><?= e($clockText($game->blackMsLeft)) ?></span>
            <?php endif; ?>
            <span class="material-count" data-material="b"></span>
            <span><?= $blackPlayerHtml ?></span>
            <svg class="header-queen" viewBox="0 0 40 40" aria-label="<?= e($t->text('game.black')) ?>"><use href="<?= e($spriteUrl) ?>#bq"/></svg>
        </span>
    </div>

    <p class="game-status" id="game-status" role="status" aria-live="polite">
        <?= $template->render('play/game_parts', ['part' => 'status'] + $partVariables) ?>
    </p>
    <?php if (($tournamentLine ?? null) !== null) : ?>
        <p class="tournament-line">
            <a href="<?= e($basePath) ?>/tournaments/<?= e($tournamentLine['id']) ?>?view=rounds"><?= $template->render('partials/icon', ['icon' => 'trophy']) ?>
                <?= e($tournamentLine['name']) ?> · <?= e($t->text('tournament.round_number', ['round' => $tournamentLine['round']])) ?></a>
        </p>
    <?php endif; ?>

    <?php // ===== The tutor's STOP panel above the board (Tutor-10, A201, A210): filled by tutor-opponent.js ===== ?>
    <?php if ($tutor !== null) : ?>
        <section class="tutor-panel" id="tutor-panel" aria-live="polite">
            <img class="tutor-face" id="tutor-face" src="<?= e($tutor['faceUrl']) ?>" alt="<?= e($t->text('review.tutor')) ?>" width="64" height="64">
            <div class="tutor-words">
                <?php // STOP always in sight (A212): the letter the tutor's words are about lights up. ?>
                <p class="stop-strip" aria-hidden="true">
                    <?php foreach (['S', 'T', 'O', 'P'] as $stopLetter) : ?>
                        <span class="stop-letter" data-stop-letter="<?= e($stopLetter) ?>"><?= e($stopLetter) ?></span>
                    <?php endforeach; ?>
                </p>
                <p id="tutor-text"><?= e($tutor['announce']) ?></p>
                <div class="tutor-buttons" id="tutor-buttons"></div>
                <button type="button" class="button" id="tutor-my-side"><?= e($t->text('tutor.my_side_button')) ?></button>
                <?php // The way back to the ladder, to go on with the chapter (lessons, the next tutor game). ?>
                <p><a href="<?= e($basePath) ?>/learn/ladder/<?= e((string) $tutor['chapter']) ?>"><?= e($t->text('tutor.back_to_chapter', ['chapter' => $tutor['chapter']])) ?></a></p>
            </div>
        </section>
    <?php endif; ?>

    <!-- ===== The board ===== -->
    <h2 class="planning-title" id="planning-title" hidden></h2>

    <?php // A tutor game: the balance bar left of the board, as tall as it (A210, Tutor-7). ?>
    <?php if ($tutor !== null) : ?>
        <div class="tutor-board-row">
            <div class="eval-bar" data-eval-bar title="<?= e($t->text('review.eval_bar')) ?>"><span class="eval-bar-black"></span><span class="eval-bar-text" data-eval-text></span></div>
    <?php endif; ?>
    <div class="board-frame board-theme-<?= e($boardTheme) ?>" id="board">
        <table class="text-board" aria-label="<?= e($t->text('game.board')) ?>">
            <?php for ($rowIndex = 0; $rowIndex < 8; $rowIndex++) : ?>
                <tr>
                    <?php for ($columnIndex = 0; $columnIndex < 8; $columnIndex++) : ?>
                        <?php
                        $rank = $showBlackAtBottom ? $rowIndex : 7 - $rowIndex;
                        $file = $showBlackAtBottom ? 7 - $columnIndex : $columnIndex;
                        $piece = $position->board[$rank * 8 + $file];
                        $squareName = chr(ord('a') + $file) . ($rank + 1);
                        ?>
                        <td class="<?= ($rank + $file) % 2 === 0 ? 'square-dark' : 'square-light' ?>" title="<?= e($squareName) ?>"><?= e($pieceSymbols[$piece] ?? '') ?></td>
                    <?php endfor; ?>
                </tr>
            <?php endfor; ?>
        </table>
    </div>
    <?php if ($tutor !== null) : ?>
        </div>
    <?php endif; ?>

    <noscript><p class="notice-error"><?= e($t->text('game.needs_javascript')) ?></p></noscript>

    <!-- ===== Under the board: play mode's icon bar and game buttons ===== -->
    <div class="icon-bar" id="play-tools">
        <button type="button" class="icon-button needs-script" data-board-action="flip" title="<?= e($t->text('game.flip')) ?>" aria-label="<?= e($t->text('game.flip')) ?>">
            <svg class="icon" aria-hidden="true"><use href="#icon-flip"/></svg>
        </button>
        <button type="button" class="icon-button needs-script" data-board-action="plan" title="<?= e($t->text('game.planning_board')) ?>" aria-label="<?= e($t->text('game.planning_board')) ?>">
            <svg class="icon" aria-hidden="true"><use href="#icon-planning"/></svg>
        </button>
        <button type="button" class="icon-button needs-script" data-board-action="replay" title="<?= e($t->text('game.replay')) ?>" aria-label="<?= e($t->text('game.replay')) ?>">
            <svg class="icon" aria-hidden="true"><use href="#icon-replay"/></svg>
        </button>
        <a class="icon-button" href="<?= e($gamePath) ?>/pgn" download title="<?= e($t->text('game.download_pgn')) ?>" aria-label="<?= e($t->text('game.download_pgn')) ?>">
            <svg class="icon" aria-hidden="true"><use href="#icon-download"/></svg>
        </a>

        <?php /* Swapped by game-page.js when offers change or the game ends (Play-5). */ ?>
        <div class="game-buttons" id="game-buttons">
            <?= $template->render('play/game_parts', ['part' => 'buttons'] + $partVariables) ?>
        </div>
    </div>

    <!-- Replay mode: the replay bar -->
    <div class="icon-bar replay-bar" id="replay-tools" hidden>
        <button type="button" class="icon-button" data-board-action="first" title="<?= e($t->text('game.first_move')) ?>" aria-label="<?= e($t->text('game.first_move')) ?>">
            <svg class="icon" aria-hidden="true"><use href="#icon-first"/></svg>
        </button>
        <button type="button" class="icon-button" data-board-action="play-backwards" title="<?= e($t->text('game.play_backwards')) ?>" aria-label="<?= e($t->text('game.play_backwards')) ?>">
            <svg class="icon" aria-hidden="true"><use href="#icon-rewind"/></svg>
        </button>
        <button type="button" class="icon-button" data-board-action="back" title="<?= e($t->text('game.previous_move')) ?>" aria-label="<?= e($t->text('game.previous_move')) ?>">
            <svg class="icon" aria-hidden="true"><use href="#icon-step-back"/></svg>
        </button>
        <button type="button" class="icon-button" data-board-action="pause" title="<?= e($t->text('game.pause')) ?>" aria-label="<?= e($t->text('game.pause')) ?>">
            <svg class="icon" aria-hidden="true"><use href="#icon-pause"/></svg>
        </button>
        <button type="button" class="icon-button" data-board-action="play" title="<?= e($t->text('game.play')) ?>" aria-label="<?= e($t->text('game.play')) ?>">
            <svg class="icon" aria-hidden="true"><use href="#icon-play"/></svg>
        </button>
        <button type="button" class="icon-button" data-board-action="forward" title="<?= e($t->text('game.next_move')) ?>" aria-label="<?= e($t->text('game.next_move')) ?>">
            <svg class="icon" aria-hidden="true"><use href="#icon-step-forward"/></svg>
        </button>
        <button type="button" class="icon-button" data-board-action="fast-forward" title="<?= e($t->text('game.fast_forward')) ?>" aria-label="<?= e($t->text('game.fast_forward')) ?>">
            <svg class="icon" aria-hidden="true"><use href="#icon-fast-forward"/></svg>
        </button>
        <button type="button" class="icon-button" data-board-action="last" title="<?= e($t->text('game.last_move')) ?>" aria-label="<?= e($t->text('game.last_move')) ?>">
            <svg class="icon" aria-hidden="true"><use href="#icon-last"/></svg>
        </button>
        <a class="icon-button" href="<?= e($gamePath) ?>/pgn" download title="<?= e($t->text('game.download_pgn')) ?>" aria-label="<?= e($t->text('game.download_pgn')) ?>">
            <svg class="icon" aria-hidden="true"><use href="#icon-download"/></svg>
        </a>
        <button type="button" class="icon-button" data-board-action="close-replay" title="<?= e($t->text('game.close_replay')) ?>" aria-label="<?= e($t->text('game.close_replay')) ?>">
            <svg class="icon" aria-hidden="true"><use href="#icon-close"/></svg>
        </button>
    </div>

    <!-- Planning mode: one button under the board -->
    <p class="planning-tools" id="planning-tools" hidden>
        <button type="button" class="button-secondary" data-board-action="close-planning"><?= e($t->text('game.close_planning')) ?></button>
    </p>

    <!-- ===== Offers and requests, and the rematch after the game ===== -->
    <div class="game-offers" id="game-offers">
        <?= $template->render('play/game_parts', ['part' => 'offers'] + $partVariables) ?>
    </div>

    <!-- ===== The moves (a line in play mode; a table in replay, drawn by the script) ===== -->
    <div class="move-panel" id="move-panel">
        <h2 class="visually-hidden"><?= e($t->text('game.moves')) ?></h2>
        <ol class="move-list" id="move-list">
            <?php
            // Move numbers as in a score sheet: "1. e4 e5 2. Nf3"; "1... e5" when Black moved first.
            $startPosition = Position::fromFen($game->startFen);
            $moveNumber = $startPosition->fullmoveNumber;
            $isWhiteMove = $startPosition->sideToMove === Position::WHITE;
            ?>
            <?php foreach ($moves as $index => $move) : ?>
                <li>
                    <?php if ($isWhiteMove) : ?>
                        <span class="move-number"><?= e($moveNumber) ?>.</span>
                    <?php elseif ($index === 0) : ?>
                        <span class="move-number"><?= e($moveNumber) ?>...</span>
                    <?php endif; ?>
                    <button type="button" class="move-button" data-ply="<?= e($move['ply']) ?>"><?= e($move['san']) ?></button>
                </li>
                <?php
                if (!$isWhiteMove) {
                    $moveNumber++;
                }
                $isWhiteMove = !$isWhiteMove;
                ?>
            <?php endforeach; ?>
        </ol>
        <table class="move-table" id="move-table" hidden>
            <thead><tr><th scope="col">#</th><th scope="col"><?= e($t->text('game.white')) ?></th><th scope="col"><?= e($t->text('game.black')) ?></th></tr></thead>
            <tbody></tbody>
        </table>
    </div>


    <p class="game-links muted centred">
        <?= e($t->text($game->isRated ? 'play.rated' : 'game.unrated')) ?>
        <?php if ($game->daysPerMove !== null) : ?>
            · <?= e($t->text('challenge.summary', ['days' => $game->daysPerMove])) ?>
        <?php endif; ?>
    </p>

    <?php if ($chat !== null) : ?>
        <?= $template->render('play/chat', $chat + ['game' => $game, 'viewerId' => $viewerId, 'basePath' => $basePath, 'csrfToken' => $csrfToken, 't' => $t]) ?>
    <?php endif; ?>
</div>
<link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/cm-chessboard/assets/chessboard.css">
<link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/cm-chessboard/assets/extensions/markers/markers.css">
<link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/cm-chessboard/assets/extensions/promotion-dialog/promotion-dialog.css">
<script type="module" src="<?= e($basePath) ?>/assets/js/board/game-page.js"></script>
<?php if ($tutor !== null) : ?>
    <link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/cm-chessboard/assets/extensions/arrows/arrows.css">
    <?php // Plain scripts, in this order: the board detectors, the tutor's rules, its principles (found on window). ?>
    <script src="<?= e($basePath) ?>/assets/js/review/detectors.js"></script>
    <script src="<?= e($basePath) ?>/assets/js/engine/tutor-chooser.js"></script>
    <script src="<?= e($basePath) ?>/assets/js/engine/principles.js"></script>
    <script type="module" src="<?= e($basePath) ?>/assets/js/engine/tutor-opponent.js"></script>
<?php elseif ($computerOpponent) : ?>
    <script type="module" src="<?= e($basePath) ?>/assets/js/engine/computer-opponent.js"></script>
<?php endif; ?>
