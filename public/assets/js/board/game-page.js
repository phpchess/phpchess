/********************************
 * THE GAME PAGE IN THE BROWSER *
 ********************************/

/**
 * The game page in the browser: the drag-and-drop board,
 * live moves, replay, and the planning board.
 *
 * templates/play/game.php draws the page; this script, loaded as a module,
 * replaces the table board with cm-chessboard and runs the page's three modes:
 *
 *   play      The real board. Moves by dragging or by tapping two squares,
 *             with the legal targets marked; a pawn reaching the last rank
 *             asks which piece it becomes. chess.js checks the move at once,
 *             then it is sent to POST /games/{id}/move and the server decides; on a refusal the board goes back to the server's position.
 *             While the move is on its way the board is dimmed and takes no
 *             input. The opponent's moves come in live (transport.js).
 *             In a timed game, a move made while the opponent is to move
 *             is sent as a premove: it is played the moment the
 *             opponent has moved, at no time on the clock.
 *   replay    The replay bar steps and plays through the game; the moves are
 *             a table (number | White | Black), each move clickable; tapping a
 *             move in play mode also starts replay at that move.
 *   planning  Try moves for both sides; nothing is sent. "Close planning
 *             board" goes back.
 *   Replay and planning show a title over the board and the admin's second
 *   board colours, so they can not be taken for the live board.
 *
 * Above the board the clock counts down to the move deadline: days and
 * hours while there is more than a day left, then hours:minutes:seconds.
 * A timed game has a clock next to each player instead: the server
 * sends both clocks, the page counts the running one down from the moment
 * the answer arrived, and asks the server at once when it reaches zero
 * (the server decides the flag).
 *
 * No flicker: news changes only what differs. The page is never
 * reloaded during a game (except once when the players agree on a new pace);
 * offers and the game's end swap the server-drawn parts (news-plan.js decides,
 * GET /games/{id}/parts draws them); markers and the move input change only
 * when they differ; the board moves only on a new move; clocks change their
 * text only when the shown time changes.
 *
 * Libraries (local): cm-chessboard 8.15.8 and chess.js 1.4.0 in /assets/vendor/.
 *
 * Loaded in many places, among them board/news-plan.js,
 * engine/computer-opponent.js and engine/tutor-opponent.js.
 */

import {createBoard} from './board-setup.js';
import {COLOR, INPUT_EVENT_TYPE} from '../../vendor/cm-chessboard/src/Chessboard.js';
import {MARKER_TYPE} from '../../vendor/cm-chessboard/src/extensions/markers/Markers.js';
import {PROMOTION_DIALOG_RESULT_TYPE} from '../../vendor/cm-chessboard/src/extensions/promotion-dialog/PromotionDialog.js';
import {ARROW_TYPE} from '../../vendor/cm-chessboard/src/extensions/arrows/Arrows.js';
import {Chess} from '../../vendor/chess.js/chess.js';
import {startTransport} from './transport.js';
import {planNews, boardShows} from './news-plan.js';
import {showPositionFacts} from './position-facts.js';
import {showEndCard, gameEndCard, endText, postForm} from '../end-card.js';

/*************************************************************
 * GAME PAGE SCRIPT: READING WHAT THE SERVER PUT ON THE PAGE *
 *************************************************************/

const page = document.getElementById('game-page');
const basePath = page.dataset.basePath;
const csrfToken = page.dataset.csrfToken;
const viewerColour = page.dataset.viewerColour;   // 'w', 'b' or '' for a watcher
let serverState = JSON.parse(page.dataset.state);

// The parts of the page each mode shows or hides.
const boardFrame = document.getElementById('board');
const playTools = document.getElementById('play-tools');
const replayTools = document.getElementById('replay-tools');
const planningTools = document.getElementById('planning-tools');
const planningTitle = document.getElementById('planning-title');
const movePanel = document.getElementById('move-panel');
const moveList = document.getElementById('move-list');
const moveTable = document.getElementById('move-table');
const clock = document.getElementById('game-clock');
const playerClocks = {w: document.getElementById('clock-w'), b: document.getElementById('clock-b')};

const MODE_PLAY = 'play';
const MODE_REPLAY = 'replay';
const MODE_PLANNING = 'planning';

/** How long one step of replay's "play" takes, normal and fast (milliseconds). */
const REPLAY_STEP_TIME = Number(document.body.dataset.moveSpeed || 1000);   // the move speed under Me
const REPLAY_FAST_STEP_TIME = 300;

// Every position of the game as FEN, index = ply (0 = the start).
const positions = [];
// Every move as SAN, index = ply - 1.
const sanMoves = [];

let mode = MODE_PLAY;
let viewedPly = 0;          // the position shown
let planningGame = null;    // a chess.js game while planning
let isSending = false;      // a move is on its way to the server
let replayTimer = null;     // the running replay "play", or null
let board = null;
let transport = null;      // the live connection (transport.js), while the game runs

// The timed clocks as the server last sent them, and when that answer arrived.
let clockSnapshot = serverState.clock;
let clockReceivedAt = performance.now();
let askedAtZero = false;   // the running clock showed zero and the server was asked
let opponentIdleSeconds = null;

// What the board shows now, so news changes only what differs.
let shownInput = null;     // the kind of move input: 'real', 'premove', 'planning' or 'none'
let shownPremove = '';     // the premove whose squares are marked ('' for none)

/** How long the opponent's board may be silent before "opponent disconnected" shows. */
const OPPONENT_GONE_SECONDS = 10;

/****************************************
 * GAME PAGE SCRIPT: BUILDING THE BOARD *
 ****************************************/

function setUpBoard() {
    rebuildPositions(serverState.moves);
    viewedPly = serverState.ply;

    boardFrame.innerHTML = '';
    board = createBoard(boardFrame, {position: positions[viewedPly], orientation: viewerColour, basePath: basePath});

    showPositionFacts(page, positions[viewedPly]);
    showMode(MODE_PLAY);
}

/** Works out every position from the start and the moves (UCI). */
function rebuildPositions(moves) {
    const replay = new Chess(serverState.start_fen);
    positions.length = 0;
    sanMoves.length = 0;
    positions.push(replay.fen());
    for (const move of moves) {
        const played = replay.move(uciToMove(move.uci));
        positions.push(replay.fen());
        sanMoves.push(played.san);
    }
}

/*************************************
 * GAME PAGE SCRIPT: THE THREE MODES *
 *************************************/

/** Shows the parts of the page that belong to a mode and hides the others. */
function showMode(newMode) {
    stopReplayTimer();
    mode = newMode;

    page.classList.toggle('mode-replay', mode === MODE_REPLAY);   // the move table's spacing (play.css)
    playTools.hidden = mode !== MODE_PLAY;
    replayTools.hidden = mode !== MODE_REPLAY;
    planningTools.hidden = mode !== MODE_PLANNING;
    movePanel.hidden = mode === MODE_PLANNING;

    // Replay and planning get a title and the admin's second colours instead of the member's own.
    const isOffBoard = mode !== MODE_PLAY;
    const theme = isOffBoard ? page.dataset.planningBoardTheme : page.dataset.boardTheme;
    boardFrame.className = 'board-frame board-theme-' + theme + (isOffBoard ? ' is-off-board' : '');
    planningTitle.className = 'planning-title board-theme-' + page.dataset.planningBoardTheme;
    planningTitle.hidden = !isOffBoard;
    planningTitle.textContent = mode === MODE_PLANNING ? page.dataset.textPlanning : page.dataset.textReplay;

    if (mode === MODE_PLANNING) {
        planningGame = new Chess(positions[viewedPly]);
    } else {
        planningGame = null;
    }
    if (mode === MODE_PLAY) {
        viewedPly = serverState.ply;
        showTurnStatus();
    }
    setBoardPosition(positions[viewedPly]);
    drawMoveList();
    updateMoveInput();
}

/*****************************************************************
 * GAME PAGE SCRIPT: WHOSE TURN: SWITCHING MOVE INPUT ON AND OFF *
 *****************************************************************/

function isViewersTurn() {
    return serverState.state === 'running'
        && viewerColour !== ''
        && serverState.side_to_move === viewerColour;
}

/** True while a premove may be made: a timed game, the opponent to move. */
function mayPremove() {
    return serverState.state === 'running'
        && viewerColour !== ''
        && serverState.time_control !== null
        && serverState.side_to_move !== viewerColour;
}

/**
 * Sets the board's move input for the current mode and turn. It changes
 * the board only when the kind of input changes: a poll that brings
 * no new turn leaves the input and the markers alone, so nothing flickers.
 */
function updateMoveInput() {
    let wanted = 'none';
    if (mode === MODE_PLANNING) {
        wanted = 'planning';
    } else if (mode === MODE_PLAY && isViewersTurn() && !isSending) {
        wanted = 'real';
    } else if (mode === MODE_PLAY && mayPremove() && !isSending) {
        wanted = 'premove';
    }

    if (wanted !== shownInput) {
        board.disableMoveInput();
        board.removeMarkers();
        shownPremove = '';
        const ownColour = viewerColour === 'b' ? COLOR.black : COLOR.white;
        if (wanted === 'planning') {
            board.enableMoveInput(handlePlanningInput);
        } else if (wanted === 'real') {
            board.enableMoveInput(handleRealInput, ownColour);
        } else if (wanted === 'premove') {
            board.enableMoveInput(handlePremoveInput, ownColour);
        }
        shownInput = wanted;
    }
    showPremove();
}

/*****************************************
 * GAME PAGE SCRIPT: MOVING ON THE BOARD *
 *****************************************/

function handleRealInput(event) {
    const game = new Chess(positions[serverState.ply]);
    return handleInput(event, game, (uci) => sendMove(uci));
}

/**
 * A move while the opponent thinks becomes a premove. It is not
 * checked here (the position will have changed by then): the server plays
 * it after the opponent's move when it is legal then, and drops it if not.
 * A pawn going to the last rank becomes a queen. The piece stays where it
 * is; the two squares are marked until the premove is played or dropped.
 */
function handlePremoveInput(event) {
    switch (event.type) {
        case INPUT_EVENT_TYPE.moveInputStarted:
            return true;
        case INPUT_EVENT_TYPE.validateMoveInput: {
            const piece = board.getPiece(event.squareFrom) || '';
            const toLastRank = event.squareTo[1] === (viewerColour === 'w' ? '8' : '1');
            const promotion = piece.charAt(1) === 'p' && toLastRank ? 'q' : '';
            sendPremove(event.squareFrom + event.squareTo + promotion);
            return false;
        }
        default:
            return true;
    }
}

async function sendPremove(uci) {
    const body = new URLSearchParams({_csrf: csrfToken, ply: String(serverState.ply), move: uci});
    try {
        const response = await fetch(basePath + '/games/' + serverState.id + '/premove', {
            method: 'POST',
            headers: {'Accept': 'application/json'},
            body: body,
            credentials: 'same-origin',
        });
        const answer = await response.json();
        if (response.ok) {
            applyServerState(answer);
            showStatus(page.dataset.textPremove);
        } else if (transport) {
            transport.askNow();
        }
    } catch (error) {
        // No connection: no premove; the player moves when it is their turn.
    }
}

/**
 * Marks the squares of a waiting premove. Only a change is drawn:
 * the old premove's squares are cleared, the new one's marked.
 */
function showPremove() {
    const wanted = mode === MODE_PLAY && serverState.premove ? serverState.premove : '';
    if (wanted === shownPremove) {
        return;
    }
    if (shownPremove !== '') {
        board.removeMarkers(MARKER_TYPE.square, shownPremove.slice(0, 2));
        board.removeMarkers(MARKER_TYPE.square, shownPremove.slice(2, 4));
    }
    if (wanted !== '') {
        board.addMarker(MARKER_TYPE.square, wanted.slice(0, 2));
        board.addMarker(MARKER_TYPE.square, wanted.slice(2, 4));
    }
    shownPremove = wanted;
}

function handlePlanningInput(event) {
    return handleInput(event, planningGame, () => {
        setBoardPosition(planningGame.fen());
    });
}

/**
 * The shared move-input steps for the real and the planning board:
 * mark the legal targets, check the move with chess.js, ask for the
 * promotion piece when needed, then hand the move on.
 */
function handleInput(event, game, onLegalMove) {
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
                askForPromotion(event, game, onLegalMove);
                return true;
            }
            game.move({from: event.squareFrom, to: event.squareTo});
            onLegalMove(event.squareFrom + event.squareTo);
            return true;
        }
        case INPUT_EVENT_TYPE.moveInputCanceled:
            board.removeMarkers();
            return true;
        default:
            return true;
    }
}

function askForPromotion(event, game, onLegalMove) {
    board.showPromotionDialog(event.squareTo, game.turn() === 'w' ? COLOR.white : COLOR.black, (result) => {
        if (result.type !== PROMOTION_DIALOG_RESULT_TYPE.pieceSelected) {
            setBoardPosition(game.fen());
            return;
        }
        const piece = result.piece.charAt(1);
        game.move({from: event.squareFrom, to: event.squareTo, promotion: piece});
        setBoardPosition(game.fen());
        onLegalMove(event.squareFrom + event.squareTo + piece);
    });
}

/***************************************************************
 * GAME PAGE SCRIPT: SENDING A MOVE TO THE SERVER (IT DECIDES) *
 ***************************************************************/

/** Dims the board and blocks input while the server works on the move. */
function setSending(sending) {
    isSending = sending;
    boardFrame.classList.toggle('is-busy', sending);
    boardFrame.setAttribute('aria-busy', sending ? 'true' : 'false');
    if (sending) {
        showStatus(page.dataset.textSending);
    }
    updateMoveInput();
}

async function sendMove(uci) {
    setSending(true);
    const body = new URLSearchParams({_csrf: csrfToken, ply: String(serverState.ply), move: uci});
    try {
        const response = await fetch(basePath + '/games/' + serverState.id + '/move', {
            method: 'POST',
            headers: {'Accept': 'application/json'},
            body: body,
            credentials: 'same-origin',
        });
        const answer = await response.json();
        setSending(false);
        if (!response.ok) {
            await refreshFromServer();
            showStatus(answer.error ? answer.error.message : page.dataset.textMoveFailed);
            return;
        }
        applyServerState(answer);
    } catch (error) {
        setSending(false);
        // No connection: the move waits on this device and is sent when the connection returns.
        if (!navigator.onLine || error instanceof TypeError) {
            queueMove(uci);
            return;
        }
        await refreshFromServer();
        showStatus(page.dataset.textMoveFailed);
    }
}

/*****************************************************
 * GAME PAGE SCRIPT: MOVES MADE WITHOUT A CONNECTION *
 *****************************************************/

const pendingMoveKey = 'phpchess-pending-move-' + serverState.id;

/** Keeps the move on this device, with the ply it was made at. */
function queueMove(uci) {
    localStorage.setItem(pendingMoveKey, JSON.stringify({uci: uci, ply: serverState.ply}));
    showStatus(page.dataset.textMoveQueued);
}

/** Sends a waiting move once online; when the game moved on meanwhile, it is dropped and the board refreshed. */
async function sendQueuedMove() {
    const saved = JSON.parse(localStorage.getItem(pendingMoveKey) || 'null');
    if (saved === null || !navigator.onLine) {
        return;
    }
    localStorage.removeItem(pendingMoveKey);
    if (saved.ply !== serverState.ply) {
        await refreshFromServer();
        return;
    }
    await sendMove(saved.uci);
}

window.addEventListener('online', sendQueuedMove);

/****************************************************
 * GAME PAGE SCRIPT: TAKING IN NEWS FROM THE SERVER *
 ****************************************************/

/** Adds new moves and state from the server (after our move, or from polling). */
function applyServerState(newState) {
    takeInClock(newState);
    if (newState.unchanged) {
        return;   // a short answer: only the clocks and presence were news
    }
    const hadPly = serverState.ply;
    const plan = planNews(serverState, newState);

    const knownMoves = serverState.moves.filter((move) => move.ply <= hadPly);
    const newMoves = newState.moves.filter((move) => move.ply > hadPly);
    serverState = {...newState, moves: [...knownMoves, ...newMoves]};

    if ((plan.gameEnded || plan.reloadPage) && transport) {
        transport.stop();
    }
    if (plan.gameEnded && !plan.reloadPage) {
        showGameEnd();
    }
    if (plan.reloadPage) {
        window.location.reload();
        return;
    }
    if (plan.moveBoard) {
        rebuildPositions(serverState.moves);
        if (mode === MODE_PLAY) {
            viewedPly = serverState.ply;
            // Our own move is already on the board (dragged there): don't play it twice.
            if (!boardShows(board.getPosition(), positions[viewedPly])) {
                setBoardPosition(positions[viewedPly]);
            }
        }
        drawMoveList();
    }
    // The game buttons, offers and the end of the game are drawn by the
    // server: swap just those parts, never reload the page.
    if (plan.swapParts) {
        swapGameParts();
    }
    if (mode === MODE_PLAY) {
        showTurnStatus();
    }
    clock.dataset.deadline = serverState.move_deadline_at || '';
    updateClock();
    updateMoveInput();
    announceState();
}

/**
 * Asks the server for the status line, game buttons and offers
 * (GET /games/{id}/parts, templates/play/game_parts.php) and swaps them in.
 */
async function swapGameParts() {
    try {
        const response = await fetch(basePath + '/games/' + serverState.id + '/parts', {headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
        if (!response.ok) {
            return;
        }
        const parts = await response.json();
        if (serverState.state !== 'running') {
            document.getElementById('game-status').innerHTML = parts.status_html;
        }
        document.getElementById('game-buttons').innerHTML = parts.buttons_html;
        document.getElementById('game-offers').innerHTML = parts.offers_html;
    } catch (error) {
        // No connection: the parts stay as they are until the next news.
    }
}

/**
 * The end card of a game the viewer played, shown when it ends while the
 * page is open: a win, a draw or a good effort, then the review.
 */
function showGameEnd() {
    const outcomes = {white_won: viewerColour === 'w' ? 'win' : 'loss', black_won: viewerColour === 'b' ? 'win' : 'loss', draw: 'draw'};
    const outcome = outcomes[serverState.result];
    if (viewerColour === '' || outcome === undefined) {
        return;   // a watcher, or an aborted game: nothing to sum up
    }
    const ownMoves = Math.round(serverState.ply / 2);
    const card = gameEndCard(outcome, ownMoves, page.dataset.ratedPerson === 'yes');
    card.buttons = [{
        label: endText('end.to_review'),
        onClick: () => postForm(basePath + '/games/' + serverState.id + '/review/start', {_csrf: page.dataset.csrfToken, mode: 'review'}),
    }];
    showEndCard(document.getElementById('board'), card);
}

/**
 * Tells other scripts on the page the game's current state (the
 * computer opponent, computer-opponent.js, waits for its turn this way).
 */
function announceState() {
    page.dispatchEvent(new CustomEvent('game-state', {detail: serverState}));
}

async function refreshFromServer() {
    const response = await fetch(basePath + '/games/' + serverState.id + '/state?since=0', {headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
    if (response.ok) {
        serverState = {...(await response.json())};
        takeInClock(serverState);
        rebuildPositions(serverState.moves);
        showMode(MODE_PLAY);
    }
}

/***********************************************
 * GAME PAGE SCRIPT: STATUS LINE AND MOVE LIST *
 ***********************************************/

function showStatus(text) {
    setText(document.getElementById('game-status'), text);
}

/** Changes an element's text only when it is different, so nothing is redrawn for nothing. */
function setText(element, text) {
    if (element.textContent !== text) {
        element.textContent = text;
    }
}

function showTurnStatus() {
    if (serverState.state !== 'running') {
        return;   // the server's "Game over: 1-0, checkmate" stays
    }
    let text = isViewersTurn()
        ? page.dataset.textYourMove
        : (serverState.side_to_move === 'w' ? page.dataset.textWaitingWhite : page.dataset.textWaitingBlack);
    if (serverState.time_control !== null && opponentIdleSeconds !== null && opponentIdleSeconds > OPPONENT_GONE_SECONDS) {
        text += ' · ' + page.dataset.textOpponentGone;
    }
    showStatus(text);
}

/** Draws the moves again: a line in play mode, a table in replay; the shown move is marked. */
function drawMoveList() {
    const isTable = mode === MODE_REPLAY;
    moveList.hidden = isTable;
    moveTable.hidden = !isTable;
    moveList.innerHTML = '';
    const tableBody = moveTable.tBodies[0];
    tableBody.innerHTML = '';

    const startParts = serverState.start_fen.split(' ');
    let moveNumber = parseInt(startParts[5] || '1', 10);
    let isWhiteMove = startParts[1] === 'w';
    let tableRow = null;

    sanMoves.forEach((san, index) => {
        const button = moveButton(san, index + 1);

        if (isTable) {
            // A new row for each White move (or for the first move, when Black starts).
            if (isWhiteMove || tableRow === null) {
                tableRow = tableBody.insertRow();
                tableRow.insertCell().textContent = String(moveNumber);
                tableRow.insertCell();
                tableRow.insertCell();
            }
            tableRow.cells[isWhiteMove ? 1 : 2].appendChild(button);
        } else {
            const item = document.createElement('li');
            if (isWhiteMove || index === 0) {
                const number = document.createElement('span');
                number.className = 'move-number';
                number.textContent = moveNumber + (isWhiteMove ? '.' : '...');
                item.appendChild(number);
            }
            item.appendChild(button);
            moveList.appendChild(item);
        }

        if (!isWhiteMove) {
            moveNumber++;
        }
        isWhiteMove = !isWhiteMove;
    });

    const current = movePanel.querySelector('[aria-current="step"]');
    if (current) {
        current.scrollIntoView({block: 'nearest'});
    }
}

/** One clickable move; the one on the board is marked. */
function moveButton(san, ply) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'move-button';
    button.dataset.ply = String(ply);
    button.textContent = san;
    if (mode === MODE_REPLAY && ply === viewedPly) {
        button.setAttribute('aria-current', 'step');
    }
    return button;
}

/**********************************************************
 * GAME PAGE SCRIPT: THE TIMED CLOCKS NEXT TO THE PLAYERS *
 **********************************************************/

/** Keeps the clocks and the opponent's presence from a server answer. */
function takeInClock(answer) {
    if (answer.clock !== undefined) {
        clockSnapshot = answer.clock;
        clockReceivedAt = performance.now();
        askedAtZero = false;
    }
    if (answer.opponent_idle_s !== undefined) {
        const wasGone = opponentIdleSeconds !== null && opponentIdleSeconds > OPPONENT_GONE_SECONDS;
        opponentIdleSeconds = answer.opponent_idle_s;
        const isGone = opponentIdleSeconds !== null && opponentIdleSeconds > OPPONENT_GONE_SECONDS;
        if (wasGone !== isGone && mode === MODE_PLAY) {
            showTurnStatus();
        }
    }
}

/** "4:58", or "0:09.4" in the last ten seconds. */
function formatClock(milliseconds) {
    const left = Math.max(0, milliseconds);
    const minutes = Math.floor(left / 60000);
    const seconds = Math.floor((left % 60000) / 1000);
    if (left < 10000) {
        return minutes + ':' + String(seconds).padStart(2, '0') + '.' + Math.floor((left % 1000) / 100);
    }
    return minutes + ':' + String(seconds).padStart(2, '0');
}

/** Shows both clocks; the running one counts down from the last answer. */
function updatePlayerClocks() {
    if (!clockSnapshot || !playerClocks.w || !playerClocks.b) {
        return;
    }
    const passed = performance.now() - clockReceivedAt;
    for (const colour of ['w', 'b']) {
        let left = colour === 'w' ? clockSnapshot.white_ms : clockSnapshot.black_ms;
        const isRunning = clockSnapshot.running === colour;
        if (isRunning) {
            left -= passed;
        }
        setText(playerClocks[colour], formatClock(left));
        playerClocks[colour].classList.toggle('is-running', isRunning);
        playerClocks[colour].classList.toggle('is-short', left < 20000);
        // At zero the server decides: ask it now, once.
        if (isRunning && left <= 0 && !askedAtZero && transport) {
            askedAtZero = true;
            transport.askNow();
        }
    }
}

/****************************************************************
 * GAME PAGE SCRIPT: THE CLOCK ABOVE THE BOARD (CORRESPONDENCE) *
 ****************************************************************/

/** Shows the time left until the move deadline, once a second. */
function updateClock() {
    const deadline = clock.dataset.deadline ? Date.parse(clock.dataset.deadline) : NaN;
    if (serverState.state !== 'running' || Number.isNaN(deadline)) {
        setText(clock, '');
        return;
    }
    const secondsLeft = Math.max(0, Math.floor((deadline - Date.now()) / 1000));
    const days = Math.floor(secondsLeft / 86400);
    const hours = Math.floor((secondsLeft % 86400) / 3600);
    const minutes = Math.floor((secondsLeft % 3600) / 60);
    const seconds = secondsLeft % 60;
    if (days >= 1) {
        setText(clock, page.dataset.textDays.replace('{days}', String(days)).replace('{hours}', String(hours)));
    } else {
        setText(clock, [hours, minutes, seconds].map((part) => String(part).padStart(2, '0')).join(':'));
    }
    clock.classList.toggle('is-short', days === 0 && hours < 12);
}

/*****************************************************************
 * GAME PAGE SCRIPT: THE BOARD'S POSITION AND THE FACTS ABOVE IT *
 *****************************************************************/

/** Puts a position on the board and shows its material and whose turn it is. */
function setBoardPosition(fen) {
    board.setPosition(fen, true);
    showPositionFacts(page, fen);
}

/****************************
 * GAME PAGE SCRIPT: REPLAY *
 ****************************/

/** Shows one position of the game, in replay mode. */
function showPly(ply) {
    if (mode !== MODE_REPLAY) {
        showMode(MODE_REPLAY);
    }
    viewedPly = Math.max(0, Math.min(ply, serverState.ply));
    setBoardPosition(positions[viewedPly]);
    drawMoveList();
}

/** Steps through the game by itself: direction +1 (play) or -1 (backwards). */
function startReplayTimer(direction, stepTime) {
    stopReplayTimer();
    replayTimer = window.setInterval(() => {
        const next = viewedPly + direction;
        if (next < 0 || next > serverState.ply) {
            stopReplayTimer();
            return;
        }
        showPly(next);
    }, stepTime);
}

function stopReplayTimer() {
    if (replayTimer !== null) {
        window.clearInterval(replayTimer);
        replayTimer = null;
    }
}

/*************************************************
 * GAME PAGE SCRIPT: THE BUTTONS UNDER THE BOARD *
 *************************************************/

function handleToolButton(action) {
    switch (action) {
        case 'flip':
            board.setOrientation(board.getOrientation() === COLOR.white ? COLOR.black : COLOR.white, true);
            break;
        case 'plan':
            showMode(MODE_PLANNING);
            break;
        case 'close-planning':
        case 'close-replay':
            showMode(MODE_PLAY);
            break;
        case 'replay':
            showMode(MODE_REPLAY);
            break;
        case 'first':
            stopReplayTimer();
            showPly(0);
            break;
        case 'play-backwards':
            startReplayTimer(-1, REPLAY_FAST_STEP_TIME);
            break;
        case 'back':
            stopReplayTimer();
            showPly(viewedPly - 1);
            break;
        case 'pause':
            stopReplayTimer();
            break;
        case 'play':
            if (viewedPly >= serverState.ply) {
                showPly(0);
            }
            startReplayTimer(1, REPLAY_STEP_TIME);
            break;
        case 'forward':
            stopReplayTimer();
            showPly(viewedPly + 1);
            break;
        case 'fast-forward':
            startReplayTimer(1, REPLAY_FAST_STEP_TIME);
            break;
        case 'last':
            stopReplayTimer();
            showPly(serverState.ply);
            break;
    }
}

/*****************************
 * GAME PAGE SCRIPT: HELPERS *
 *****************************/

/** "e7e8q" as the move object chess.js expects. */
function uciToMove(uci) {
    return {from: uci.slice(0, 2), to: uci.slice(2, 4), promotion: uci.length > 4 ? uci[4] : undefined};
}

/******************************
 * GAME PAGE SCRIPT: STARTING *
 ******************************/

page.classList.add('has-script');   // shows the buttons that need this script
setUpBoard();
updateClock();
window.setInterval(updateClock, 1000);
updatePlayerClocks();
window.setInterval(updatePlayerClocks, 100);

page.addEventListener('click', (event) => {
    const toolButton = event.target.closest('[data-board-action]');
    if (toolButton) {
        handleToolButton(toolButton.dataset.boardAction);
        return;
    }
    const moveButton = event.target.closest('.move-button');
    if (moveButton) {
        stopReplayTimer();
        showPly(parseInt(moveButton.dataset.ply, 10));
    }
});
document.addEventListener('keydown', (event) => {
    if (event.target instanceof HTMLInputElement || mode === MODE_PLANNING) {
        return;
    }
    if (event.key === 'ArrowLeft') {
        handleToolButton('back');
    } else if (event.key === 'ArrowRight') {
        handleToolButton('forward');
    } else if (event.key === 'Escape' && mode === MODE_REPLAY) {
        showMode(MODE_PLAY);
    }
});

if (serverState.state === 'running') {
    transport = startTransport({
        url: () => basePath + '/games/' + serverState.id + '/state?since=' + serverState.ply + '&v=' + serverState.version,
        onNews: applyServerState,
    });
}

sendQueuedMove();

// The computer opponent sends its move itself and hands the server's
// answer here, so the board shows it like any other news.
page.addEventListener('game-news', (event) => applyServerState(event.detail));

// The tutor's panel (tutor-opponent.js) draws on the board and
// turns it round to show what the tutor sees. An empty list clears them.
// The tutor's drawings, in their colours: green good,
// red threat, yellow alternative, blue note or idea. An item without a type
// is an arrow; a "ring" circles a square; an "area" shades squares (the pawn's square).
const TUTOR_ARROWS = {idea: ARROW_TYPE.info, good: ARROW_TYPE.success, threat: ARROW_TYPE.danger, alternative: ARROW_TYPE.warning};
const TUTOR_RINGS = {good: MARKER_TYPE.circle, threat: MARKER_TYPE.circleDanger, note: MARKER_TYPE.circlePrimary};
const TUTOR_AREA = MARKER_TYPE.dot;
page.addEventListener('tutor-arrows', (event) => {
    board.removeArrows();
    for (const ring of Object.values(TUTOR_RINGS)) {
        board.removeMarkers(ring);
    }
    board.removeMarkers(TUTOR_AREA);
    for (const drawing of event.detail) {
        if (drawing.type === 'ring') {
            board.addMarker(TUTOR_RINGS[drawing.kind] || TUTOR_RINGS.note, drawing.square);
        } else if (drawing.type === 'area') {
            for (const square of drawing.squares) {
                board.addMarker(TUTOR_AREA, square);
            }
        } else {
            board.addArrow(TUTOR_ARROWS[drawing.kind] || ARROW_TYPE.info, drawing.from, drawing.to);
        }
    }
});
page.addEventListener('tutor-flip', () => handleToolButton('flip'));
announceState();
