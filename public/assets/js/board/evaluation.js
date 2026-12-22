/****************************************************
 * THE EVALUATION BAR AND GRAPH OF AN ANALYSED GAME *
 ****************************************************/

/**
 * The evaluation bar and graph of an analysed game.
 *
 * The bar stands beside the board and is as tall as it. White's share is
 * the board's light colour, Black's the dark colour (play.css). It is
 * turned with the board: White's share grows from the bottom when White is
 * at the bottom, from the top when Black is. The text shows the score from
 * White's side: "+1.4", "−0.3", "M3" (White mates in 3), "−M2".
 *
 * The graph shows the score after every move of the main line as one line;
 * the middle is level. A tap or click on it jumps to that move.
 *
 * A score is {cp, mate}: centipawns from White's side, or the moves to mate
 * (positive: White mates). Plain ES module, no library.
 *
 * Loaded by engine/tutor-opponent.js, review/review-screen.js and
 * study/study-board.js.
 */

/** From this many centipawns on, the bar is (almost) full. */
const FULL_BAR_CENTIPAWNS = 800;

/**********************************
 * EVALUATION SCRIPT: WHITE SHARE *
 **********************************/

/** White's share of the bar, 0 to 100 (never quite 0 or 100, so both colours stay visible). */
export function whiteShare(score) {
    if (score.mate !== null && score.mate !== undefined) {
        return score.mate > 0 ? 98 : 2;
    }
    const share = 50 + 50 * Math.max(-1, Math.min(1, score.cp / FULL_BAR_CENTIPAWNS));
    return Math.max(2, Math.min(98, share));
}

/*********************************
 * EVALUATION SCRIPT: SCORE TEXT *
 *********************************/

/** The score as text from White's side. */
export function scoreText(score) {
    if (score.mate !== null && score.mate !== undefined) {
        return (score.mate > 0 ? 'M' : '−M') + Math.abs(score.mate);
    }
    const pawns = Math.abs(score.cp) / 100;
    return (score.cp > 0 ? '+' : score.cp < 0 ? '−' : '') + pawns.toFixed(1);
}

/**************************************
 * EVALUATION SCRIPT: SHOW EVALUATION *
 **************************************/

/**
 * Shows a score on the bar, like a thermometer: White's share fills it
 * from White's side. blackAtBottom turns it with the board.
 *
 * previous: the score before the move, or null. The move's swing, from the
 * score before to the score after, is drawn as a band on the bar, so the
 * reader sees how much the move changed.
 */
export function showEvaluation(bar, score, blackAtBottom, previous = null) {
    if (!bar) {
        return;
    }
    bar.classList.toggle('is-turned', blackAtBottom);
    // The bar's background is White's colour; the black part covers Black's share.
    bar.querySelector('.eval-bar-black').style.height = (100 - whiteShare(score)) + '%';
    bar.querySelector('[data-eval-text]').textContent = scoreText(score);

    // The swing band: from the share before to the share after, measured from Black's end.
    let swing = bar.querySelector('.eval-bar-swing');
    if (swing === null) {
        swing = document.createElement('span');
        swing.className = 'eval-bar-swing';
        bar.appendChild(swing);
    }
    if (previous === null) {
        swing.hidden = true;
        return;
    }
    const before = 100 - whiteShare(previous);
    const after = 100 - whiteShare(score);
    swing.hidden = Math.abs(before - after) < 1;
    // Black's end is the top, or the bottom when the board is turned.
    swing.style.top = blackAtBottom ? 'auto' : Math.min(before, after) + '%';
    swing.style.bottom = blackAtBottom ? Math.min(before, after) + '%' : 'auto';
    swing.style.height = Math.abs(before - after) + '%';
    swing.classList.toggle('is-gain-white', after < before);
}

/********************************************
 * EVALUATION SCRIPT: DRAW EVALUATION GRAPH *
 ********************************************/

/**
 * Draws the graph: one point per main-line move, from the start (left) to the end (right).
 *
 * @param {SVGElement} svg     the <svg viewBox="0 0 100 30"> to draw in
 * @param {number[]} numbers   the main line's node numbers, the start first
 * @param {Object} evals       node number => score
 * @param {function} onPick    called with a node number when the graph is tapped
 */
export function drawEvaluationGraph(svg, numbers, evals, onPick) {
    if (!svg || numbers.length < 2) {
        return;
    }
    const namespace = 'http://www.w3.org/2000/svg';
    const step = 100 / (numbers.length - 1);
    let points = '';
    let last = {cp: 0, mate: null};
    numbers.forEach((number, index) => {
        last = evals[number] || last;
        const y = 30 - (whiteShare(last) / 100) * 30;
        points += (index * step).toFixed(2) + ',' + y.toFixed(2) + ' ';
    });

    const middle = document.createElementNS(namespace, 'line');
    middle.setAttribute('x1', '0');
    middle.setAttribute('x2', '100');
    middle.setAttribute('y1', '15');
    middle.setAttribute('y2', '15');
    middle.setAttribute('class', 'eval-graph-middle');
    const line = document.createElementNS(namespace, 'polyline');
    line.setAttribute('points', points.trim());
    line.setAttribute('class', 'eval-graph-line');
    svg.replaceChildren(middle, line);

    svg.addEventListener('click', (event) => {
        const box = svg.getBoundingClientRect();
        const index = Math.round(((event.clientX - box.left) / box.width) * (numbers.length - 1));
        onPick(numbers[Math.max(0, Math.min(numbers.length - 1, index))]);
    });
}
