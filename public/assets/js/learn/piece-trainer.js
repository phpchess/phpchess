/**
 * The piece trainer in the browser (Tutor-9, A194).
 *
 * templates/learn/ladder_trainer.php draws the page; this script runs it:
 *
 *   1. One white piece stands on an empty board. Every square it can
 *      reach is marked with a dot.
 *   2. The player moves it by tapping or dragging; only marked squares
 *      are allowed.
 *   3. The tasks come one after the other (from data-tasks):
 *      - "explore": move freely; done after `moves` moves;
 *      - "reach":   get to the star in at most `moves` moves; too many
 *                   and the piece goes back to try again.
 *
 * The squares a piece reaches are worked out here (reachableSquares): the
 * board is empty, so no chess library is needed. A pawn goes one square
 * up, or two from its first row.
 *
 * Library (local, A16): cm-chessboard 8.15.8 in /assets/vendor/.
 */

import {Chessboard, COLOR, INPUT_EVENT_TYPE} from '../../vendor/cm-chessboard/src/Chessboard.js';
import {Markers, MARKER_TYPE} from '../../vendor/cm-chessboard/src/extensions/markers/Markers.js';
import {showEndCard, endText} from '../end-card.js';

// --- Reading what the server put on the page ---

const page = document.getElementById('piece-trainer');
const basePath = page.dataset.basePath;
const pieceLetter = page.dataset.piece;          // "N", "B" ...
const tasks = JSON.parse(page.dataset.tasks);    // [{kind, from, star, moves}]
const taskTexts = JSON.parse(page.dataset.taskTexts);

const taskLine = document.getElementById('trainer-task');
const countLine = document.getElementById('trainer-count');
const nextButton = document.getElementById('trainer-next');

/** Pause before the piece goes back after too many moves, in milliseconds. */
const PAUSE_BEFORE_RESET = 900;

// --- The state ---

let taskIndex = 0;
let square = '';      // where the piece stands, "e2"
let movesUsed = 0;
let isTaskDone = false;

const board = new Chessboard(document.getElementById('trainer-board'), {
    position: '8/8/8/8/8/8/8/8 w - - 0 1',
    assetsUrl: basePath + '/assets/vendor/cm-chessboard/assets/',
    style: {cssClass: 'phpchess', showCoordinates: true, animationDuration: 250},
    extensions: [{class: Markers, props: {autoMarkers: null}}],
});
keepDraggingWithinTheSecurityPolicy(board);
board.enableMoveInput(handleInput, COLOR.white);

nextButton.addEventListener('click', () => {
    taskIndex++;
    startTask();
});

startTask();

// --- One task ---

function startTask() {
    nextButton.hidden = true;
    if (taskIndex >= tasks.length) {
        taskLine.textContent = page.dataset.textAllDone;
        countLine.textContent = '';
        board.removeMarkers();
        return;
    }
    const task = tasks[taskIndex];
    square = task.from;
    movesUsed = 0;
    isTaskDone = false;
    taskLine.textContent = (taskIndex + 1) + '/' + tasks.length + ' – ' + taskTexts[taskIndex];
    showBoard(false);
}

/** Puts the piece on its square and marks where it can go (and the star). */
function showBoard(animated) {
    const task = tasks[taskIndex];
    board.setPosition(positionWithPieceOn(square), animated);
    board.removeMarkers();
    if (task.star !== '') {
        board.addMarker(MARKER_TYPE.circle, task.star);
    }
    if (!isTaskDone) {
        reachableSquares(pieceLetter, square).forEach((target) => board.addMarker(MARKER_TYPE.dot, target));
    }
    const left = task.moves - movesUsed;
    countLine.textContent = isTaskDone ? '' : page.dataset.textMovesLeft.replace('{moves}', left);
}

/** The player moved the piece to a marked square. */
function pieceMoved(target) {
    const task = tasks[taskIndex];
    square = target;
    movesUsed++;

    if ((task.kind === 'reach' && square === task.star) || (task.kind === 'explore' && movesUsed >= task.moves)) {
        isTaskDone = true;
        showBoard(true);
        taskLine.textContent = page.dataset.textDone;
        nextButton.hidden = false;
        nextButton.focus();
        // The last task: the whole trainer is done, a positive end (A217).
        if (taskIndex === tasks.length - 1) {
            nextButton.hidden = true;
            showEndCard(document.getElementById('trainer-board'), {
                mood: 'win',
                headline: endText('end.trainer_done'),
                line: endText('end.trainer_done_line', {tasks: tasks.length}),
                buttons: [{label: endText('end.play_more'), href: page.dataset.mapPath}],
            });
        }
        return;
    }
    showBoard(true);
    if (task.kind === 'reach' && movesUsed >= task.moves) {
        taskLine.textContent = page.dataset.textAgain;
        setTimeout(() => {
            square = task.from;
            movesUsed = 0;
            taskLine.textContent = (taskIndex + 1) + '/' + tasks.length + ' – ' + taskTexts[taskIndex];
            showBoard(true);
        }, PAUSE_BEFORE_RESET);
    }
}

function handleInput(event) {
    switch (event.type) {
        case INPUT_EVENT_TYPE.moveInputStarted:
            return !isTaskDone && taskIndex < tasks.length && event.squareFrom === square;
        case INPUT_EVENT_TYPE.validateMoveInput: {
            const allowed = reachableSquares(pieceLetter, square).includes(event.squareTo);
            if (allowed) {
                setTimeout(() => pieceMoved(event.squareTo), 0);
            }
            return allowed;
        }
        default:
            return true;
    }
}

// --- Where a piece can go on an empty board ---

/** The squares a white piece on `from` can reach in one move, on an empty board. */
function reachableSquares(letter, from) {
    const file = from.charCodeAt(0) - 97;  // a = 0
    const rank = Number(from.charAt(1)) - 1; // 1 = 0
    const squares = [];
    const add = (f, r) => {
        if (f >= 0 && f < 8 && r >= 0 && r < 8) {
            squares.push(String.fromCharCode(97 + f) + (r + 1));
        }
    };
    const slide = (directions) => {
        directions.forEach(([df, dr]) => {
            for (let step = 1; step < 8; step++) {
                add(file + df * step, rank + dr * step);
            }
        });
    };
    const straight = [[1, 0], [-1, 0], [0, 1], [0, -1]];
    const diagonal = [[1, 1], [1, -1], [-1, 1], [-1, -1]];

    switch (letter) {
        case 'P':
            add(file, rank + 1);
            if (rank === 1) {
                add(file, rank + 2);
            }
            break;
        case 'N':
            [[1, 2], [2, 1], [2, -1], [1, -2], [-1, -2], [-2, -1], [-2, 1], [-1, 2]].forEach(([df, dr]) => add(file + df, rank + dr));
            break;
        case 'B':
            slide(diagonal);
            break;
        case 'R':
            slide(straight);
            break;
        case 'Q':
            slide(straight.concat(diagonal));
            break;
        case 'K':
            straight.concat(diagonal).forEach(([df, dr]) => add(file + df, rank + dr));
            break;
    }
    return squares;
}

/** A FEN with only this piece on the board (a pawn on the last row is shown as a queen). */
function positionWithPieceOn(target) {
    const letter = pieceLetter === 'P' && target.charAt(1) === '8' ? 'Q' : pieceLetter;
    const rows = [];
    for (let rank = 8; rank >= 1; rank--) {
        let row = '';
        let empty = 0;
        for (let file = 0; file < 8; file++) {
            if (String.fromCharCode(97 + file) + rank === target) {
                row += (empty > 0 ? empty : '') + letter;
                empty = 0;
            } else {
                empty++;
            }
        }
        rows.push(row + (empty > 0 ? empty : ''));
    }
    return rows.join('/') + ' w - - 0 1';
}

/**
 * cm-chessboard moves the dragged piece by writing a "style" attribute,
 * which the site's Content-Security-Policy blocks; element.style is allowed
 * (the same fix as in learn/puzzles.js).
 */
function keepDraggingWithinTheSecurityPolicy(chessboard) {
    const moveInput = chessboard.view.visualMoveInput;
    moveInput.moveDraggablePiece = function (x, y) {
        const halfSquare = this.view.squareHeight / 2;
        this.draggablePiece.style.left = (x - halfSquare) + 'px';
        this.draggablePiece.style.top = (y - halfSquare) + 'px';
    };
}
