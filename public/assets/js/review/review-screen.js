/*********************
 * THE REVIEW SCREEN *
 *********************/

/**
 * The review screen.
 *
 * templates/review/screen.php puts the game on the page as a list of
 * positions (data-positions), each with its move, the review's comment,
 * the drawings (arrows), the score after the move, the tutor's mood when
 * it is a moment, and the lines the comment talks about.
 *
 * This script:
 *   1. runs the shared replay (replay.js) with its seven controls;
 *   2. on every position: the evaluation bar with the move's swing,
 *      the moment's arrows, the comment and the tutor's face;
 *   3. the tutor's six icon buttons (review/tutor_box.php): first,
 *      previous, next and last moment;
 *   4. play the line: the best line the comment talks about (or the
 *      one Look deeper found) is played on the board move by move; any
 *      other button returns to the game;
 *   5. "Look deeper": the engine worker searches the position
 *      before the move on the board (what could have been played instead)
 *      for about 10 seconds; the board steps back half a move to show it; the best moves show as arrows, a mate
 *      always green, and its line can be played out.
 *   6. moves with a comment are coloured in the move list by the moment's mood.
 *
 * Comments are only ever put in as text, never as HTML.
 *
 * Loaded by templates/review/screen.php and templates/review/tutor_box.php.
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
/** One move of a line every this many milliseconds: the player's move speed under Me. */
const LINE_STEP_MILLISECONDS = Number(document.body.dataset.moveSpeed || 1000);
/** The pause after the board is set back, before the line starts: at least a second. */
const LINE_START_PAUSE = Math.max(1000, LINE_STEP_MILLISECONDS);

const root = document.getElementById('review-screen');
const positions = JSON.parse(root.dataset.positions);
const faces = JSON.parse(root.dataset.faces);
const texts = root.dataset;

const faceImage = root.querySelector('[data-tutor-face]');
const commentBox = root.querySelector('[data-tutor-comment]');
const lineButton = root.querySelector('[data-tutor-button="line"]');
let lineToPlay = null;   // {fromIndex, moves} of the comment's line, or {positions} from Look deeper
const deeperStatus = root.querySelector('[data-deeper-status]');

// The positions that are moments: the tutor's stops.
const momentIndexes = positions.map((position, index) => (position.mood ? index : -1)).filter((index) => index > 0);

/***********************************************************************************
 * REVIEW SCREEN SCRIPT: 1. THE REPLAY, WITH THE REVIEW'S EXTRAS ON EVERY POSITION *
 ***********************************************************************************/

class ReviewReplay extends Replay {
    show(index, animate = true) {
        super.show(index, animate);
        showReviewOf(this);
    }
}

let lineTimer = null;   // the timer while a line plays out
const replay = new ReviewReplay(document.getElementById('review-replay'), positions);

/*********************************************************************
 * REVIEW SCREEN SCRIPT: 2. ONE POSITION: BAR, ARROWS, COMMENT, FACE *
 *********************************************************************/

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

/************************************
 * REVIEW SCREEN SCRIPT: 3. MOMENTS *
 ************************************/

root.querySelector('[data-tutor-button="first"]').addEventListener('click', () => {
    replay.show(momentIndexes.length > 0 ? momentIndexes[0] : 0);
});
root.querySelector('[data-tutor-button="last"]').addEventListener('click', () => {
    replay.show(positions.length - 1);
    showReviewEnd();
});
root.querySelector('[data-tutor-button="next"]').addEventListener('click', () => {
    const next = momentIndexes.find((index) => index > replay.current);
    replay.show(next === undefined ? positions.length - 1 : next);
    if (next === undefined) {
        showReviewEnd();
    }
});

/** After the last moment: a positive end, and on to the next game. */
function showReviewEnd() {
    showEndCard(root.querySelector('[data-replay-board]'), {
        mood: 'found',
        headline: endText('end.review_done'),
        line: endText('end.review_done_line', {moments: momentIndexes.length}),
        buttons: [{label: endText('end.again'), href: document.body.dataset.basePath + '/play'}],
    });
}
root.querySelector('[data-tutor-button="previous"]').addEventListener('click', () => {
    const before = momentIndexes.filter((index) => index < replay.current);
    replay.show(before.length === 0 ? 0 : before[before.length - 1]);
});

/**********************************************************
 * REVIEW SCREEN SCRIPT: 4. LINES PLAYED OUT ON THE BOARD *
 **********************************************************/

const worker = new Worker(root.dataset.workerUrl);
let nextRequest = 1;
const waiting = new Map();   // request id => function that takes the positions

/** Asks the worker for a line's positions; calls back with them. */
function linePositions(fen, moves, callback) {
    const id = nextRequest++;
    waiting.set(id, callback);
    worker.postMessage({type: 'positions', id: id, fen: fen, moves: moves});
}

/** The line the play button plays: the best line, else the line after the move played. */
function drawLineButtons(index, lines) {
    const line = lines.find((candidate) => candidate.kind === 'best') || lines[0] || null;
    lineToPlay = line === null ? null : {fromIndex: index - 1, moves: line.moves};
    lineButton.disabled = lineToPlay === null;
}

lineButton.addEventListener('click', () => {
    if (lineToPlay === null) {
        return;
    }
    const startFen = positions[lineToPlay.fromIndex].fen;
    if (lineToPlay.positions) {
        playLine(startFen, lineToPlay.positions);
        return;
    }
    linePositions(startFen, lineToPlay.moves, (linePositionsFound) => playLine(startFen, linePositionsFound));
});

/**
 * Plays a line on the board: first the board goes back to where the
 * line starts (the move played is taken back), a pause, then the line's
 * moves one by one at the player's move speed.
 */
function playLine(startFen, linePositionsFound) {
    stopLine();
    if (linePositionsFound.length === 0) {
        return;
    }
    replay.board.setPosition(startFen.split(' ')[0], true);
    replay.board.removeMarkers();
    replay.board.removeArrows();
    commentBox.textContent = '';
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
    lineTimer = setTimeout(showStep, LINE_START_PAUSE);
}

function stopLine() {
    if (lineTimer !== null) {
        clearTimeout(lineTimer);
        lineTimer = null;
    }
}

/****************************************
 * REVIEW SCREEN SCRIPT: 5. LOOK DEEPER *
 ****************************************/

const deeperButton = root.querySelector('[data-tutor-button="deeper"]');
let deeperFor = -1;   // the position Look deeper is thinking about

deeperButton.addEventListener('click', () => {
    deeperFor = replay.current;
    deeperButton.disabled = true;
    deeperStatus.textContent = texts.textThinking;
    // The position before the move on the board: what else could have been played.
    // Two plies deeper than this device's analysis.
    worker.postMessage({type: 'deeper', fen: positions[Math.max(0, deeperFor - 1)].fen, depth: Number(root.dataset.depth) + 2, milliseconds: DEEPER_MILLISECONDS});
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
    // Half a move back: the arrows start from the position before the move.
    replay.board.setPosition(positions[Math.max(0, deeperFor - 1)].fen.split(' ')[0], true);
    replay.board.removeMarkers();
    replay.board.removeArrows();
    result.top.forEach((found, place) => {
        replay.board.addArrow(place === 0 ? ARROW_TYPE.success : ARROW_TYPE.info, found.move.slice(0, 2), found.move.slice(2, 4));
    });
    deeperStatus.textContent = texts.textDeeperDone.replace('{depth}', String(result.depth));
    if (result.line.length > 0) {
        lineToPlay = {fromIndex: Math.max(0, deeperFor - 1), positions: result.line};
        lineButton.disabled = false;
    }
}

/**************************************************************
 * REVIEW SCREEN SCRIPT: 6. MOMENTS COLOURED IN THE MOVE LIST *
 **************************************************************/

for (const button of root.querySelectorAll('.replay-move')) {
    const mood = positions[Number(button.dataset.index)].mood;
    if (mood) {
        button.classList.add('moment-' + mood);
    }
}

// The first moment's text right away, if the game has one at the start.
replay.show(0, false);
