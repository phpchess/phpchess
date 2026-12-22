/*************************
 * THE STUDY GAME VIEWER *
 *************************/

/**
 * The study game viewer: study games, own games and
 * broadcast games.
 *
 * templates/learn/game.php puts the game on the page as a list of
 * positions (data-positions): the start, then one per move, each with the
 * move that led there, its two squares and its comment (plain text,
 * checked by the server's content scanner). The shared replay (replay.js)
 * shows them: board with the last move marked, move table and the seven
 * controls.
 *
 * The server read and checked every move already (PgnReader), so no chess
 * library is needed here, only the board.
 *
 * Loaded by src/Http/Web/LearnController.php, templates/learn/game.php and
 * templates/partials/replay.php.
 */

import {Replay} from './replay.js';

/*********************************
 * STUDY GAME SCRIPT: THE REPLAY *
 *********************************/

const page = document.getElementById('study-game');
new Replay(document.getElementById('study-game-replay'), JSON.parse(page.dataset.positions));

/**********************************************************************************
 * STUDY GAME SCRIPT: COPY THE PGN OUT, TO TAKE THE GAME TO ANOTHER CHESS PROGRAM *
 **********************************************************************************/

const copyButton = document.getElementById('study-game-copy');
copyButton.addEventListener('click', () => {
    const pgnText = document.getElementById('study-game-pgn').textContent;
    navigator.clipboard.writeText(pgnText).then(() => {
        // An icon button: the hover text says it worked.
        copyButton.title = copyButton.dataset.copied;
        copyButton.setAttribute('aria-label', copyButton.dataset.copied);
    });
});
