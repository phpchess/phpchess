/*****************************************************
 * THE TUTOR ON THE GAME PAGE OF A LADDER TUTOR GAME *
 *****************************************************/

/**
 * The tutor on the game page of a ladder tutor game.
 *
 * templates/play/game.php loads this script instead of computer-opponent.js
 * when the game is a tutor game. It does three things:
 *
 *   1. The tutor's move: on the tutor's turn it asks tutor.worker.js for a
 *      teaching move and sends it to POST /games/{id}/computer-move; the
 *      server checks it like every move and answers at once.
 *   2. The STOP panel: before each student move a short prompt with
 *      the tutor's face, picked by pickPrompt (tutor-chooser.js). "See it
 *      from my side" turns the board round and shows the tutor's idea.
 *   3. The student's move: a deliberate move found is named first.
 *      After a clear swing the tutor asks which principle the student should
 *      have followed (principles.js); otherwise a blunder is
 *      shown. Both offer "Try that move again" (a take-back), "Show me" and
 *      "Play on". The tutor waits for the choice.
 *   4. The board shows every lesson, the balance bar its score, the STOP strip the letter the tutor speaks about; at
 *      the end a button opens the tutor's review.
 *
 * game-page.js tells this script every new state ("game-state") and draws
 * what this script asks ("tutor-arrows", "tutor-flip").
 *
 * Page data used: data-state, data-base-path, data-csrf-token,
 * data-computer-colour, data-computer-depth-cap, data-tutor (JSON:
 * chapter, slot, themes, gentle, explainAtOnce, chapterEngine (the engine block
 * of the computer player of the chapter's strength), faces {mood: address},
 * texts {key: text}).
 *
 * Loaded by board/game-page.js, src/Http/Web/Play/GameController.php and
 * templates/play/game.php.
 */

import {showEvaluation} from '../board/evaluation.js';

/******************************************************************
 * TUTOR OPPONENT SCRIPT: READING WHAT THE SERVER PUT ON THE PAGE *
 ******************************************************************/

const page = document.getElementById('game-page');
const basePath = page.dataset.basePath;
const csrfToken = page.dataset.csrfToken;
const tutorColour = page.dataset.computerColour;
const depthCap = parseInt(page.dataset.computerDepthCap, 10);
const tutor = JSON.parse(page.dataset.tutor);

const panel = document.getElementById('tutor-panel');
const panelFace = document.getElementById('tutor-face');
const stopLetters = panel.querySelectorAll('[data-stop-letter]');
const balanceBar = page.querySelector('[data-eval-bar]');
const panelText = document.getElementById('tutor-text');
const panelButtons = document.getElementById('tutor-buttons');
const sideButton = document.getElementById('tutor-my-side');

const worker = new Worker(basePath + '/assets/js/engine/tutor.worker.js');

// The worker answers in the order it was asked; each answer goes to the
// handler waiting for its type. A study may still run when the student
// moves, so the two kinds never share one handler.
let onTaught = null;
let onStudied = null;
worker.onmessage = (event) => {
    const answer = event.data;
    if (answer.type === 'taught' && onTaught !== null) {
        onTaught(answer);
    } else if (answer.type === 'studied' && onStudied !== null) {
        onStudied(answer);
    } else if (answer.type === 'error') {
        decidingPly = null;
        showPanel('missed', '', text('tutor.engine_failed'));
    }
};

/********************************************************************
 * TUTOR OPPONENT SCRIPT: WHAT THE SCRIPT REMEMBERS DURING THE GAME *
 ********************************************************************/

let decidingPly = null;          // the ply the tutor is deciding, so no turn is played twice
let studiedPly = null;           // the ply whose student position was studied
let studied = null;              // {ply, fen, scores, idea, looseSquares, line, hint} of the student's last turn
let lastTutorMove = null;        // {ply, move, deliberate, theme, reply, tutorKinds} of the tutor's last move
let waitingForChoice = false;    // a blunder is shown: the tutor waits for "try again" or "play on"
let missedOffer = false;         // the student missed the last deliberate move: explain next time
let giftOwed = false;            // the student leads by a deliberate move they took: the tutor plays back to level
let drawOffered = false;         // the tutor offers a draw once per visit
let showingMySide = false;       // the board is turned to the tutor's side
let gameOver = false;            // once over, only the end text shows: late answers are ignored

/**********************************************
 * TUTOR OPPONENT SCRIPT: TEXTS AND THE PANEL *
 **********************************************/

/** A text from lang/en.php with {name} filled in. */
function text(key, values = {}) {
    let result = tutor.texts[key] || key;
    for (const [name, value] of Object.entries(values)) {
        const shown = name === 'theme' ? (tutor.texts['tutor.theme.' + value] || value) : String(value);
        result = result.replaceAll('{' + name + '}', shown);
    }
    return result;
}

/** Shows the panel: a mood (face), a STOP letter ('' for none), a text and buttons. */
function showPanel(mood, letter, message, buttons = []) {
    panelFace.src = tutor.faces[mood] || tutor.faces.neutral;
    for (const stopLetter of stopLetters) {
        stopLetter.classList.toggle('is-lit', stopLetter.dataset.stopLetter === letter);
    }
    panelText.textContent = message;
    panelButtons.innerHTML = '';
    for (const button of buttons) {
        const element = document.createElement('button');
        element.type = 'button';
        element.className = 'button';
        element.textContent = button.label;
        element.addEventListener('click', button.onClick);
        panelButtons.appendChild(element);
    }
    panel.hidden = false;
}

/**
 * The balance bar: a score {centipawns, mateIn} from the side to
 * move's view, turned into White's view as evaluation.js wants it.
 */
function showBalance(score, sideToMove) {
    const sign = sideToMove === 'w' ? 1 : -1;
    const mate = score.mateIn === null || score.mateIn === undefined ? null : sign * score.mateIn;
    showEvaluation(balanceBar, {cp: sign * score.centipawns, mate: mate}, tutorColour === 'w');
}

/** The tutor's drawings on the board: arrows, rings, the pawn's square. */
function drawArrows(arrows) {
    page.dispatchEvent(new CustomEvent('tutor-arrows', {detail: arrows}));
}

/************************************************
 * TUTOR OPPONENT SCRIPT: TALKING TO THE SERVER *
 ************************************************/

async function post(path, fields) {
    const body = new URLSearchParams({_csrf: csrfToken, ...fields});
    const response = await fetch(basePath + path, {
        method: 'POST', headers: {'Accept': 'application/json'}, body: body, credentials: 'same-origin',
    });
    return {ok: response.ok, answer: await response.json()};
}

/** Sends the tutor's move and hands the server's answer to the board. */
async function sendTutorMove(state, uci) {
    try {
        const sent = await post('/games/' + state.id + '/computer-move', {ply: String(state.ply), move: uci});
        if (!sent.ok) {
            decidingPly = null;   // another tab was first: the next news shows it
            return;
        }
        page.dispatchEvent(new CustomEvent('game-news', {detail: sent.answer}));
    } catch (error) {
        decidingPly = null;
        showPanel('missed', '', text('tutor.connection'));
    }
}

/** The tutor resigns or offers a draw. */
async function endGame(state, outcome) {
    const sent = await post('/games/' + state.id + '/tutor/end', {outcome: outcome});
    if (sent.ok) {
        page.dispatchEvent(new CustomEvent('game-news', {detail: sent.answer}));
    }
}

/** "Try that move again": the student's move goes back; the page reloads to show it. */
async function takeBack(state) {
    const sent = await post('/games/' + state.id + '/tutor/take-back', {ply: String(state.ply)});
    if (sent.ok) {
        window.location.reload();
    }
}

/*************************************
 * TUTOR OPPONENT SCRIPT: WHOSE MOVE *
 *************************************/

/** Who played the move that led to this ply (1 = the first move). */
function moverOf(state, ply) {
    const firstMover = state.start_fen.split(' ')[1];
    if (ply % 2 === 1) {
        return firstMover;
    }
    return firstMover === 'w' ? 'b' : 'w';
}

/** 1 for the tutor's first move in the game, then 2, 3 ... */
function tutorMoveNumber(state) {
    let count = 0;
    for (let ply = 1; ply <= state.ply; ply++) {
        if (moverOf(state, ply) === tutorColour) {
            count++;
        }
    }
    return count + 1;
}

/**********************************************************
 * TUTOR OPPONENT SCRIPT: THE STUDENT'S MOVE, JUST PLAYED *
 **********************************************************/

/**
 * Looks at the student's last move before the tutor answers: a deliberate
 * move found, a deliberate move missed, or a blunder. Returns true when
 * the tutor must wait for the student's choice.
 */
function judgeStudentMove(state) {
    const last = state.moves[state.moves.length - 1];
    if (!last || !studied || studied.ply !== state.ply - 1) {
        return false;
    }
    drawArrows([]);
    const offer = lastTutorMove && lastTutorMove.deliberate && lastTutorMove.ply === state.ply - 1 ? lastTutorMove : null;

    // Found first: the student answered the deliberate move.
    if (offer && last.uci === offer.reply) {
        missedOffer = false;
        giftOwed = true;
        showPanel('found', 'O', text('tutor.found', {theme: offer.theme}));
        return false;
    }
    if (offer) {
        missedOffer = true;
    }

    // A clear swing: which principle should the student have followed?
    if (window.isQuestionMoment(studied.scores, last.uci) && askPrinciple(state, last)) {
        return true;
    }

    // A blunder no principle explains: show it, offer the take-back, wait.
    if (window.isBlunder(studied.scores, last.uci)) {
        const best = studied.scores[0];
        waitingForChoice = true;
        drawArrows([{from: best.move.slice(0, 2), to: best.move.slice(2, 4), kind: 'good'}]);
        showPanel('missed', 'S', text('tutor.blunder', {square: last.uci.slice(2, 4)}), [
            {label: text('tutor.try_again'), onClick: () => takeBack(state)},
            {label: text('tutor.play_on'), onClick: () => {
                waitingForChoice = false;
                drawArrows([]);
                takeTurnIfNeeded(state);
            }},
        ]);
        return true;
    }
    return false;
}

/*********************************************************
 * TUTOR OPPONENT SCRIPT: THE QUESTION: WHICH PRINCIPLE? *
 *********************************************************/

/** The buttons that always follow an answer: try again, show me, play on. */
function afterAnswerButtons(state) {
    return [
        {label: text('tutor.try_again'), onClick: () => takeBack(state)},
        {label: text('tutor.show_me'), onClick: () => showLine(state)},
        {label: text('tutor.play_on'), onClick: () => playOn(state)},
    ];
}

function playOn(state) {
    waitingForChoice = false;
    drawArrows([]);
    takeTurnIfNeeded(state);
}

/** Asks the question; false when no principle of the chapter explains the better move. */
function askPrinciple(state, last) {
    const found = window.findPrinciple(studied.fen, studied.scores[0].move, last.uci, tutor.chapter, studied.ply);
    if (found === null) {
        return false;
    }
    waitingForChoice = true;
    const choices = window.principleChoices(found.id, tutor.chapter, state.ply);
    showQuestion(state, found, choices);
    return true;
}

function showQuestion(state, found, choices) {
    const buttons = choices.map((id) => ({
        label: text('principle.' + id),
        onClick: () => (id === found.id ? explainPrinciple(state, found, true) : lookAgain(state, found, choices.filter((other) => other !== id))),
    }));
    buttons.push({label: text('tutor.question_skip'), onClick: () => explainPrinciple(state, found, false)});
    showPanel('missed', window.principleLetter(found.id), text('tutor.question'), buttons);
}

/** A wrong answer: a hint, drawn without the answer's arrow, and the other answers (no grade). */
function lookAgain(state, found, choices) {
    drawArrows(found.drawings.filter((drawing) => drawing.kind !== 'good'));
    showQuestion(state, found, choices);
    panelText.textContent = text('tutor.question_again', {hint: text('principle.' + found.id + '.hint', found.values)});
}

/** The answer: the principle, why, and the board showing it. */
function explainPrinciple(state, found, answeredRight) {
    drawArrows(found.drawings);
    const why = text('principle.' + found.id + '.why', found.values);
    const opening = answeredRight ? text('tutor.question_right', {principle: text('principle.' + found.id)}) + ' ' : '';
    showPanel(answeredRight ? 'found' : 'neutral', window.principleLetter(found.id), opening + why, afterAnswerButtons(state));
}

/** "Show me": the best line from before the student's move, as arrows: own moves green, answers red. */
function showLine(state) {
    const line = studied.line || [];
    drawArrows(line.map((uci, index) => ({from: uci.slice(0, 2), to: uci.slice(2, 4), kind: index % 2 === 0 ? 'good' : 'threat'})));
    const steps = line.map((uci, index) => (index + 1) + '. ' + uci.slice(0, 2) + '–' + uci.slice(2, 4)).join('   ');
    showPanel('neutral', 'P', text('tutor.show_line', {line: steps}), afterAnswerButtons(state));
}

/*******************************************
 * TUTOR OPPONENT SCRIPT: THE TUTOR'S TURN *
 *******************************************/

function takeTurnIfNeeded(state) {
    if (state.state !== 'running') {
        showEnd(state);
        return;
    }
    if (state.side_to_move !== tutorColour) {
        studyIfNeeded(state);
        return;
    }
    if (decidingPly === state.ply || waitingForChoice) {
        return;
    }
    if (judgeStudentMove(state)) {
        return;
    }
    decidingPly = state.ply;
    onTaught = (answer) => {
        if (gameOver) {
            return;
        }
        if (answer.isLevel) {
            giftOwed = false;
        }
        showBalance(answer.score, tutorColour);
        if (answer.ending === 'resign') {
            showPanel('win', '', text('tutor.resigns'));
            endGame(state, 'resign');
            return;
        }
        if (answer.ending === 'draw' && !drawOffered && state.draw_offered_by === null) {
            drawOffered = true;
            decidingPly = null;
            showPanel('neutral', '', text('tutor.draw_offer'));
            endGame(state, 'draw');
            return;
        }
        lastTutorMove = {ply: state.ply + 1, move: answer.move, deliberate: answer.deliberate, theme: answer.theme, reply: answer.reply, tutorKinds: answer.tutorKinds};
        // A short pause, so the move never appears in the same instant (phones).
        window.setTimeout(() => sendTutorMove(state, answer.move), 600);
    };
    worker.postMessage({
        type: 'teach', fen: state.fen, gameId: String(state.id), ply: state.ply,
        tutorMoveNumber: tutorMoveNumber(state), themes: tutor.themes, gentle: tutor.gentle, depthCap: depthCap,
        chapterEngine: tutor.chapterEngine, giftOwed: giftOwed,
    });
}

/**********************************************************************************
 * TUTOR OPPONENT SCRIPT: THE STUDENT'S TURN: STUDY THE POSITION, SHOW THE PROMPT *
 **********************************************************************************/

function studyIfNeeded(state) {
    if (studiedPly === state.ply) {
        return;
    }
    studiedPly = state.ply;
    showingMySide = false;
    onStudied = (answer) => {
        if (gameOver || answer.fen !== state.fen) {
            return;   // an older position's study: the game has moved on
        }
        studied = {ply: state.ply, fen: answer.fen, scores: answer.scores, idea: answer.idea, looseSquares: answer.looseSquares, line: answer.line, hint: answer.hint};
        if (answer.scores.length > 0) {
            showBalance(answer.scores[0], state.side_to_move);
        }
        showPrompt(state);
    };
    worker.postMessage({type: 'study', fen: state.fen, depthCap: depthCap, chapter: tutor.chapter, ply: state.ply});
}

/** The STOP prompt before the student's move. */
function showPrompt(state) {
    const tutorJustMoved = lastTutorMove !== null && lastTutorMove.ply === state.ply;
    const facts = {
        offer: tutorJustMoved && lastTutorMove.deliberate ? lastTutorMove : null,
        explain: tutor.explainAtOnce || missedOffer,
        tutorKinds: tutorJustMoved ? lastTutorMove.tutorKinds : [],
        tutorMove: tutorJustMoved ? lastTutorMove.move : '',
        looseSquares: studied.looseSquares,
        ply: state.ply,
    };
    const prompt = pickTutorPrompt(facts);
    const mood = prompt.letter === 'T' ? 'threat' : 'neutral';
    let message = text(prompt.key, prompt.values);
    const drawings = prompt.arrows.slice();
    // Every prompt is drawn on the board, without giving the answer away.
    if (prompt.letter === 'S') {
        drawings.push({type: 'ring', square: facts.looseSquares[0], kind: 'threat'});
    } else if (prompt.letter === 'T' && drawings.length === 0) {
        drawings.push({type: 'ring', square: facts.tutorMove.slice(2, 4), kind: 'note'});
    } else if (prompt.letter === 'P' && studied.hint) {
        // A principle makes one move clearly best: name it, show its signs, not the move.
        message = text('tutor.prompt.principle', {principle: text('principle.' + studied.hint.id)});
        drawings.push(...studied.hint.drawings.filter((drawing) => drawing.kind !== 'good'));
    }
    showPanel(mood, prompt.letter, message);
    drawArrows(drawings);
    if (facts.offer) {
        missedOffer = false;
    }
}

// pickPrompt and isBlunder live in tutor-chooser.js (a plain script for the
// worker and the tests). The page loads the same file as a classic script
// before this one, so they are found on window.
const pickTutorPrompt = window.pickPrompt;

/************************************************
 * TUTOR OPPONENT SCRIPT: "SEE IT FROM MY SIDE" *
 ************************************************/

sideButton.addEventListener('click', () => {
    if (gameOver) {
        return;
    }
    page.dispatchEvent(new CustomEvent('tutor-flip'));
    showingMySide = !showingMySide;
    if (showingMySide && studied && studied.idea) {
        drawArrows([{from: studied.idea.slice(0, 2), to: studied.idea.slice(2, 4), kind: 'idea'}]);
        showPanel('neutral', 'T', text('tutor.my_side'));
    } else {
        drawArrows([]);
    }
});

/****************************************************
 * TUTOR OPPONENT SCRIPT: THE END: ON TO THE REVIEW *
 ****************************************************/

function showEnd(state) {
    gameOver = true;
    onTaught = null;
    onStudied = null;
    sideButton.hidden = true;
    drawArrows([]);
    const studentWon = (state.result === 'white_won' && tutorColour === 'b') || (state.result === 'black_won' && tutorColour === 'w');
    const mood = state.result === 'draw' ? 'neutral' : (studentWon ? 'win' : 'loss');
    showPanel(mood, '', text('tutor.game_over'), [{label: text('tutor.to_review'), onClick: () => openReview(state)}]);
}

/** "Look at it with me": starts the review and opens the tutor's review screen. */
function openReview(state) {
    const form = document.createElement('form');
    form.method = 'post';
    form.action = basePath + '/games/' + state.id + '/review/start';
    for (const [name, value] of Object.entries({_csrf: csrfToken, mode: 'review'})) {
        const field = document.createElement('input');
        field.type = 'hidden';
        field.name = name;
        field.value = value;
        form.appendChild(field);
    }
    document.body.appendChild(form);
    form.submit();
}

/********************************
 * TUTOR OPPONENT SCRIPT: START *
 ********************************/

page.addEventListener('game-state', (event) => takeTurnIfNeeded(event.detail));
takeTurnIfNeeded(JSON.parse(page.dataset.state));
