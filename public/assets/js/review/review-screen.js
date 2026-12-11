/**
 * The review screen (Tutor-5: A145, A148, A179, A181, A182, Tutor-7).
 *
 * templates/review/screen.php puts the game on the page as a list of
 * positions (data-positions), each with its move, the review's comment,
 * the drawings (arrows), the score after the move, the tutor's mood when
 * it is a moment, and the lines the comment talks about.
 *
 * This script:
 *   1. runs the shared replay (replay.js) with its seven controls;
 *   2. on every position: the evaluation bar with the move's swing (Tutor-7),
 *      the moment's arrows, the comment and the tutor's face (A182);
 *   3. "Previous moment" / "Next moment" jump between the moments;
 *   4. a play button for each line (A181): the line's moves are played on
 *      the board one by one; "Back to the game" returns;
 *   5. "Look deeper" (A148): the engine worker searches the position on the
 *      board for about 10 seconds; the three best moves show as arrows and
 *      the best line can be played out.
 *
 * Comments are only ever put in as text, never as HTML.
 */

import {Replay} from '../learn/replay.js';
import {ARROW_TYPE} from '../../vendor/cm-chessboard/src/extensions/arrows/Arrows.js';
import {COLOR} from '../../vendor/cm-chessboard/src/Chessboard.js';
import {showEvaluation} from '../board/evaluation.js';
import {showEndCard, endText} from '../end-card.js';

/** Arrow colours of the review's drawings (Commentary::momentDrawings). */
const ARROWS = {G: ARROW_TYPE.success, R: ARROW_TYPE.danger, Y: ARROW_TYPE.warning, B: ARROW_TYPE.info};

/** How long Look deeper may think, and one line move's time on the board. */
const DEEPER_MILLISECONDS = 10000;
const LINE_STEP_MILLISECONDS = 900;

const root = document.getElementById('review-screen');
const positions = JSON.parse(root.dataset.positions);
const faces = JSON.parse(root.dataset.faces);
const texts = root.dataset;

const faceImage = root.querySelector('[data-tutor-face]');
const commentBox = root.querySelector('[data-tutor-comment]');
const linesBox = root.querySelector('[data-lines]');
const deeperStatus = root.querySelector('[data-deeper-status]');

// The positions that are moments: the tutor's stops.
const momentIndexes = positions.map((position, index) => (position.mood ? index : -1)).filter((index) => index > 0);

// ===== 1. The replay, with the review's extras on every position =====

class ReviewReplay extends Replay {
    show(index, animate = true) {
        super.show(index, animate);
        showReviewOf(this);
    }
}

let lineTimer = null;   // the timer while a line plays out
const replay = new ReviewReplay(document.getElementById('review-replay'), positions);

// ===== 2. One position: bar, arrows, comment, face =====

function showReviewOf(shownReplay) {
    stopLine();
    const index = shownReplay.current;
    const position = positions[index];
    const blackAtBottom = shownReplay.board.getOrientation() === COLOR.black;
    showEvaluation(shownReplay.root.querySelector('[data-eval-bar]'), position.score, blackAtBottom, index > 0 ? positions[index - 1].score : null);

    shownReplay.board.removeArrows();
    for (const drawing of position.drawings || []) {
        if (drawing.length === 5) {
            shownReplay.board.addArrow(ARROWS[drawing[0]] || ARROW_TYPE.info, drawing.slice(1, 3), drawing.slice(3, 5));
        }
    }

    commentBox.textContent = position.comment || '';
    faceImage.src = faces[position.mood] || faces.neutral;
    drawLineButtons(index, position.lines || []);
    deeperStatus.textContent = '';
}

// ===== 3. Moments =====

root.querySelector('[data-moment="next"]').addEventListener('click', () => {
    const next = momentIndexes.find((index) => index > replay.current);
    replay.show(next === undefined ? positions.length - 1 : next);
    if (next === undefined) {
        showReviewEnd();
    }
});

/** After the last moment: a positive end, and on to the next game (A217). */
function showReviewEnd() {
    showEndCard(root.querySelector('[data-replay-board]'), {
        mood: 'found',
        headline: endText('end.review_done'),
        line: endText('end.review_done_line', {moments: momentIndexes.length}),
        buttons: [{label: endText('end.again'), href: document.body.dataset.basePath + '/play'}],
    });
}
root.querySelector('[data-moment="previous"]').addEventListener('click', () => {
    const before = momentIndexes.filter((index) => index < replay.current);
    replay.show(before.length === 0 ? 0 : before[before.length - 1]);
});

// ===== 4. Lines played out on the board (A181) =====

const worker = new Worker(root.dataset.workerUrl);
let nextRequest = 1;
const waiting = new Map();   // request id => function that takes the positions

/** Asks the worker for a line's positions; calls back with them. */
function linePositions(fen, moves, callback) {
    const id = nextRequest++;
    waiting.set(id, callback);
    worker.postMessage({type: 'positions', id: id, fen: fen, moves: moves});
}

/** One play button per line; the lines start from the position before the move. */
function drawLineButtons(index, lines) {
    linesBox.textContent = '';
    for (const line of lines) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'button button-secondary';
        button.textContent = '▶ ' + (line.kind === 'best' ? texts.textLineBest : texts.textLinePlayed);
        button.addEventListener('click', () => {
            linePositions(positions[index - 1].fen, line.moves, (linePositionsFound) => playLine(linePositionsFound));
        });
        linesBox.appendChild(button);
    }
}

/** Plays a line's positions on the board, one by one, and offers the way back. */
function playLine(linePositionsFound) {
    stopLine();
    if (linePositionsFound.length === 0) {
        return;
    }
    const back = document.createElement('button');
    back.type = 'button';
    back.className = 'button';
    back.dataset.lineBack = '1';
    back.textContent = texts.textBackToGame;
    back.addEventListener('click', () => replay.show(replay.current, false));
    linesBox.appendChild(back);

    let step = 0;
    const showStep = () => {
        const shown = linePositionsFound[step];
        replay.board.setPosition(shown.fen.split(' ')[0], true);
        replay.board.removeMarkers();
        replay.board.removeArrows();
        replay.board.addArrow(ARROW_TYPE.info, shown.from, shown.to);
        commentBox.textContent = linePositionsFound.slice(0, step + 1).map((part) => part.san).join(' ');
        step++;
        lineTimer = step < linePositionsFound.length ? setTimeout(showStep, LINE_STEP_MILLISECONDS) : null;
    };
    showStep();
}

function stopLine() {
    if (lineTimer !== null) {
        clearTimeout(lineTimer);
        lineTimer = null;
    }
}

// ===== 5. Look deeper (A148) =====

const deeperButton = root.querySelector('[data-look-deeper]');
let deeperFor = -1;   // the position Look deeper is thinking about

deeperButton.addEventListener('click', () => {
    deeperFor = replay.current;
    deeperButton.disabled = true;
    deeperStatus.textContent = texts.textThinking;
    // Two plies deeper than this device's analysis (A181).
    worker.postMessage({type: 'deeper', fen: positions[deeperFor].fen, depth: Number(root.dataset.depth) + 2, milliseconds: DEEPER_MILLISECONDS});
});

worker.onmessage = (event) => {
    const message = event.data || {};
    if (message.type === 'positions') {
        const callback = waiting.get(message.id);
        waiting.delete(message.id);
        if (callback) {
            callback(message.positions || []);
        }
        return;
    }
    if (message.type === 'deeper-progress') {
        deeperStatus.textContent = texts.textThinking + ' (' + message.depth + ')';
        return;
    }
    if (message.type === 'deeper' || message.type === 'error') {
        deeperButton.disabled = false;
        if (message.type === 'error' || replay.current !== deeperFor) {
            deeperStatus.textContent = '';
            return;
        }
        showDeeper(message);
    }
};

/** The three best moves as arrows, the best one green; its line can be played out. */
function showDeeper(result) {
    replay.board.removeArrows();
    result.top.forEach((found, place) => {
        replay.board.addArrow(place === 0 ? ARROW_TYPE.success : ARROW_TYPE.info, found.move.slice(0, 2), found.move.slice(2, 4));
    });
    deeperStatus.textContent = texts.textDeeperDone.replace('{depth}', String(result.depth));
    if (result.line.length > 0) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'button button-secondary';
        button.textContent = '▶ ' + texts.textLineDeeper;
        button.addEventListener('click', () => playLine(result.line));
        linesBox.appendChild(button);
    }
}

// The first moment's text right away, if the game has one at the start.
replay.show(0, false);
