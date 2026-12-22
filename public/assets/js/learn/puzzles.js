/*************************************
 * THE PUZZLE TRAINER IN THE BROWSER *
 *************************************/

/**
 * The puzzle trainer in the browser.
 *
 * templates/puzzles/trainer.php draws the page; this script runs it:
 *
 *   1. "Start" or "Next" asks the server for a puzzle that fits the chosen
 *      motif and level (POST /learn/puzzles/next).
 *   2. A puzzle is a position and a list of moves (UCI). The first move is
 *      the opponent's: it is played after a short pause, then it is the
 *      player's turn.
 *   3. The player moves by dragging or tapping (chess.js checks the move).
 *      Right (the next move of the list, or any mate): the opponent's
 *      reply is played and the player goes on, until the list ends.
 *      Wrong: the move is taken back and the player may try again.
 *   4. "Show me" plays the rest of the solution, one move at a time.
 *
 * The daily puzzle page puts one puzzle on the page (data-daily-puzzle):
 * then it starts at once, and the choices and "Next" are hidden.
 *
 * The ladder uses the same page in its own way: the puzzle is
 * given like the daily puzzle, and a puzzle solved without "Show me" is
 * reported to data-solved-url, so it counts for the chapter.
 *
 * The same rules as the strength test (account/strength-test.js), without
 * the scoring: a puzzle here is practice.
 *
 * Libraries (local): cm-chessboard 8.15.8 and chess.js 1.4.0 in /assets/vendor/.
 *
 * Loaded by src/Http/Web/PuzzlesController.php,
 * templates/learn/ladder_puzzle.php and templates/puzzles/trainer.php.
 */

import {createBoard} from '../board/board-setup.js';
import {COLOR, INPUT_EVENT_TYPE} from '../../vendor/cm-chessboard/src/Chessboard.js';
import {MARKER_TYPE} from '../../vendor/cm-chessboard/src/extensions/markers/Markers.js';
import {PROMOTION_DIALOG_RESULT_TYPE} from '../../vendor/cm-chessboard/src/extensions/promotion-dialog/PromotionDialog.js';
import {Chess} from '../../vendor/chess.js/chess.js';
import {showEndCard, closeEndCard, endText} from '../end-card.js';

/***********************************************************
 * PUZZLES SCRIPT: READING WHAT THE SERVER PUT ON THE PAGE *
 ***********************************************************/

const page = document.getElementById('puzzle-trainer');
const basePath = page.dataset.basePath;
const csrfToken = page.dataset.csrfToken;

const startButton = document.getElementById('puzzle-start');
const nextButton = document.getElementById('puzzle-next');
const hintButton = document.getElementById('puzzle-hint');
const lichessLink = document.getElementById('puzzle-on-lichess');
const runningSection = document.getElementById('puzzle-running');
const statusLine = document.getElementById('puzzle-status');
const boardFrame = document.getElementById('puzzle-board');

/** Pause before the opponent moves, in milliseconds, so the player can follow. */
const PAUSE_BEFORE_OPPONENT_MOVE = Number(document.body.dataset.moveSpeed || 700);   // the move speed under Me

/***************************************************
 * PUZZLES SCRIPT: THE STATE OF THE CURRENT PUZZLE *
 ***************************************************/

let board = null;
let puzzle = null;       // {id, fen, moves, rating}
let game = null;         // chess.js, the position on the board
let nextMoveIndex = 0;   // which move of puzzle.moves comes next
let playerColour = 'w';
let isFinished = false;
let usedShowMe = false;  // "Show me" was pressed: the ladder doesn't count it

startButton.addEventListener('click', askForPuzzle);
nextButton.addEventListener('click', () => {
    closeEndCard(boardFrame);
    askForPuzzle();
});
hintButton.addEventListener('click', showSolution);

/*****************************************
 * PUZZLES SCRIPT: TALKING TO THE SERVER *
 *****************************************/

async function askForPuzzle() {
    const motif = page.querySelector('input[name="motif"]:checked').value;
    const level = page.querySelector('input[name="level"]:checked').value;
    const body = new URLSearchParams({_csrf: csrfToken, motif, level});
    startButton.disabled = true;
    nextButton.disabled = true;
    try {
        const response = await fetch(basePath + '/learn/puzzles/next', {
            method: 'POST',
            headers: {'Accept': 'application/json'},
            credentials: 'same-origin',
            body,
        });
        const answer = await response.json();
        if (!response.ok || answer.error) {
            statusLine.textContent = answer.error || page.dataset.textError;
            runningSection.hidden = false;
        } else {
            showPuzzle(answer.puzzle);
        }
    } catch (error) {
        statusLine.textContent = page.dataset.textError;
        runningSection.hidden = false;
    }
    startButton.disabled = false;
    nextButton.disabled = false;
}

/************************************
 * PUZZLES SCRIPT: SHOWING A PUZZLE *
 ************************************/

function showPuzzle(newPuzzle) {
    puzzle = newPuzzle;
    game = new Chess(puzzle.fen);
    nextMoveIndex = 0;
    isFinished = false;
    usedShowMe = false;

    // The player is the side that moves after the opponent's first move.
    playerColour = game.turn() === 'w' ? 'b' : 'w';

    runningSection.hidden = false;
    statusLine.textContent = page.dataset.textRating.replace('{rating}', puzzle.rating);
    lichessLink.href = page.dataset.lichessTraining + encodeURIComponent(puzzle.id);
    lichessLink.hidden = true;

    if (board === null) {
        board = createBoard(boardFrame, {position: puzzle.fen, basePath: basePath});
    }
    board.disableMoveInput();
    board.removeMarkers();
    board.setOrientation(playerColour === 'w' ? COLOR.white : COLOR.black);
    board.setPosition(puzzle.fen, false);

    setTimeout(playOpponentMove, PAUSE_BEFORE_OPPONENT_MOVE);
}

/** Plays the next move of the list for the opponent, then it is the player's turn. */
function playOpponentMove() {
    playListedMove();
    statusLine.textContent = page.dataset.textYourMove;
    board.enableMoveInput(handleInput, playerColour === 'w' ? COLOR.white : COLOR.black);
}

/** Plays the next move of the list on the board and marks its squares. */
function playListedMove() {
    const uci = puzzle.moves[nextMoveIndex];
    game.move(uciToMove(uci));
    nextMoveIndex++;
    board.setPosition(game.fen(), true);
    board.removeMarkers();
    board.addMarker(MARKER_TYPE.square, uci.substring(0, 2));
    board.addMarker(MARKER_TYPE.square, uci.substring(2, 4));
}

/*************************************
 * PUZZLES SCRIPT: THE PLAYER'S MOVE *
 *************************************/

function handleInput(event) {
    switch (event.type) {
        case INPUT_EVENT_TYPE.moveInputStarted: {
            const moves = game.moves({square: event.squareFrom, verbose: true});
            board.removeMarkers();
            board.addLegalMovesMarkers(moves);
            return moves.length > 0;
        }
        case INPUT_EVENT_TYPE.validateMoveInput: {
            board.removeMarkers();
            const candidates = game.moves({square: event.squareFrom, verbose: true}).filter((move) => move.to === event.squareTo);
            if (candidates.length === 0) {
                return false;
            }
            if (candidates[0].promotion) {
                askForPromotion(event);
                return true;
            }
            checkPlayerMove(event.squareFrom + event.squareTo);
            return true;
        }
        case INPUT_EVENT_TYPE.moveInputCanceled:
            board.removeMarkers();
            return true;
        default:
            return true;
    }
}

function askForPromotion(event) {
    board.showPromotionDialog(event.squareTo, playerColour === 'w' ? COLOR.white : COLOR.black, (result) => {
        if (result.type !== PROMOTION_DIALOG_RESULT_TYPE.pieceSelected) {
            board.setPosition(game.fen(), true);
            return;
        }
        checkPlayerMove(event.squareFrom + event.squareTo + result.piece.charAt(1));
    });
}

/** Right move: go on or finish. Wrong move: take it back, try again. */
function checkPlayerMove(uci) {
    const expected = puzzle.moves[nextMoveIndex];
    game.move(uciToMove(uci));
    board.setPosition(game.fen(), true);

    // Any mate is right too, even when the list has another one.
    const isRight = uci === expected || game.isCheckmate();
    if (!isRight) {
        game.undo();
        setTimeout(() => board.setPosition(game.fen(), true), 300);
        statusLine.textContent = page.dataset.textWrong;
        return;
    }

    nextMoveIndex++;
    if (nextMoveIndex >= puzzle.moves.length || game.isCheckmate()) {
        finish(page.dataset.textSolved);
        return;
    }
    board.disableMoveInput();
    setTimeout(playOpponentMove, PAUSE_BEFORE_OPPONENT_MOVE);
}

/*****************************************
 * PUZZLES SCRIPT: "SHOW ME" AND THE END *
 *****************************************/

/** Plays the rest of the solution, one move at a time. */
function showSolution() {
    if (puzzle === null || isFinished) {
        return;
    }
    usedShowMe = true;
    board.disableMoveInput();
    const playRest = () => {
        if (nextMoveIndex >= puzzle.moves.length) {
            finish('');
            return;
        }
        playListedMove();
        setTimeout(playRest, PAUSE_BEFORE_OPPONENT_MOVE);
    };
    playRest();
}

function finish(message) {
    isFinished = true;
    board.disableMoveInput();
    if (message !== '') {
        statusLine.textContent = message;
    }
    lichessLink.hidden = page.dataset.lichessTraining === '';
    nextButton.focus();
    if (page.dataset.solvedUrl && message !== '' && !usedShowMe) {
        reportSolved();
    }
    // A positive end either way: solved, or the idea now known.
    const solved = message !== '' && !usedShowMe;
    showEndCard(boardFrame, {
        mood: solved ? 'win' : 'found',
        headline: endText(solved ? 'end.puzzle_solved' : 'end.puzzle_shown'),
        line: endText(solved ? 'end.puzzle_solved_line' : 'end.puzzle_shown_line'),
        buttons: [{label: endText('end.next_puzzle'), onClick: () => nextButton.click()}],
    });
}

/** The ladder: tells the server this puzzle was solved and shows the new count. */
async function reportSolved() {
    try {
        const response = await fetch(page.dataset.solvedUrl, {
            method: 'POST',
            headers: {'Accept': 'application/json'},
            credentials: 'same-origin',
            body: new URLSearchParams({_csrf: csrfToken}),
        });
        const answer = await response.json();
        const countLine = document.getElementById('ladder-solved-count');
        if (response.ok && countLine && typeof answer.solvedCount === 'number') {
            countLine.textContent = page.dataset.textSolvedCount.replace('{count}', answer.solvedCount);
        }
    } catch (error) {
        // Not counted this time; the puzzle can be solved again.
    }
}

/***************************
 * PUZZLES SCRIPT: HELPERS *
 ***************************/

/** "e7e8q" → {from: 'e7', to: 'e8', promotion: 'q'} for chess.js. */
function uciToMove(uci) {
    const move = {from: uci.substring(0, 2), to: uci.substring(2, 4)};
    if (uci.length > 4) {
        move.promotion = uci.charAt(4);
    }
    return move;
}


/***********************************************************************************
 * PUZZLES SCRIPT: THE DAILY PUZZLE: ONE PUZZLE GIVEN BY THE PAGE, STARTED AT ONCE *
 ***********************************************************************************/

if (page.dataset.dailyPuzzle) {
    page.querySelectorAll('.choice-group').forEach((group) => { group.hidden = true; });
    startButton.hidden = true;
    nextButton.hidden = true;
    showPuzzle(JSON.parse(page.dataset.dailyPuzzle));
}
