/************************
 * GAME ANALYSIS WORKER *
 ************************/

/**
 * Game analysis worker: the engine's facts for one ply of a finished game. Runs in the player's browser, so the server does no
 * chess thinking.
 *
 * Files loaded, in order: GarboChess (vendor, BSD-3-Clause, unchanged), the
 * move chooser (garbochess-engine.js needs it), the opening book, our
 * GarboChess helpers and the review detectors.
 *
 * Messages in:
 *   { type: "probe" }   how fast this device is: the answer picks the depth
 *   { type: "deeper", fen, depth, milliseconds }   Look deeper: the best
 *     moves of one position, searched deeper and deeper until the time is used up
 *   { type: "positions", id, fen, moves }   a line of UCI moves as positions, to play it
 *     out on the board
 *   { type: "analyse", ply, fen, played, movesSoFar, depth }
 *     fen: the position before the move; played: the move as UCI ("e2e4");
 *     movesSoFar: the game's moves before it (UCI), or null from a set position.
 * Messages out:
 *   { type: "probe", depth }   the depth tier for this device: 4, 5 or 6
 *   { type: "facts", facts: { ply, depth, book, best, bestCp, bestMate, playedCp, playedMate, good, tags, bestLine, playedLine } }
 *     bestLine / playedLine: the engine's expected line after the best and the played move
 *   { type: "deeper", depth, top: [{ move, cp, mate }], line: [positions] }
 *     top: the three best moves found, for the side to move; line: the best line as positions
 *   { type: "positions", id, positions: [{ fen, san, from, to }] }
 *   { type: "error", ply, message }
 * The facts' meaning is in src/Domain/Review/AnalysisFacts.php.
 *
 * The depth is fixed and there is no time limit, so every device gives the
 * same facts.
 *
 * Loaded by review/review-page.js, templates/review/progress.php and
 * templates/review/screen.php.
 */

"use strict";

importScripts(
    "../../vendor/garbochess/garbochess.js",
    "../engine/move-chooser.js",
    "../engine/opening-book.js",
    "../engine/garbochess-engine.js",
    "detectors.js"
);

// "Good moves" are at most this far below the best, and at most this many are sent.
const GOOD_MARGIN = 50;
const MAX_GOOD = 3;

// The patterns the tags may name (AnalysisFacts::PATTERNS).
const TAGGED_PATTERNS = ["fork", "pin", "skewer", "wins_hanging"];

// The longest line sent, and the depth tiers with the time one ply may take (// about 90 seconds for a game of 60 plies).
const LINE_PLIES = 6;
const DEPTH_TIERS = [6, 5, 4];
const MILLISECONDS_PER_PLY = 1500;

/**
 * The depth tier for this device: one search at depth 4 is timed, and each
 * extra ply costs about three times as much. The deepest tier that fits wins.
 */
function probeDepth() {
    const atFour = Math.max(1, probeMilliseconds(4));
    for (const depth of DEPTH_TIERS) {
        if (atFour * Math.pow(3, depth - 4) <= MILLISECONDS_PER_PLY) {
            return depth;
        }
    }
    return 4;
}

/*******************************************************
 * ANALYSIS WORKER SCRIPT: THE OPENING BOOK, READ ONCE *
 *******************************************************/

let bookLines = null;
function bookLinesOnce() {
    if (bookLines !== null) {
        return bookLines;
    }
    bookLines = {};
    try {
        const request = new XMLHttpRequest();
        request.open("GET", "../../engine/book/book.json", false); // a worker may wait
        request.send();
        if (request.status === 200) {
            bookLines = JSON.parse(request.responseText).lines || {};
        }
    } catch (problem) {
        bookLines = {};
    }
    return bookLines;
}

function isBookMove(movesSoFar, played) {
    if (!Array.isArray(movesSoFar)) {
        return false;
    }
    const continuations = bookLinesOnce()[movesSoFar.join(" ")] || [];
    return continuations.some((entry) => entry[0] === played);
}

/***********************************
 * ANALYSIS WORKER SCRIPT: ONE PLY *
 ***********************************/

function analysePly(message) {
    const facts = {
        ply: message.ply, depth: message.depth, book: false, best: "", bestCp: 0, bestMate: null,
        playedCp: 0, playedMate: null, good: [], tags: [], bestLine: [], playedLine: [],
    };
    if (isBookMove(message.movesSoFar, message.played)) {
        facts.book = true;
        return facts;
    }

    const scores = scoreAllMoves(message.fen, message.depth);
    if (scores.length === 0) {
        return facts;
    }
    const best = scores[0];
    const played = scores.find((scored) => scored.move === message.played) || null;
    facts.best = best.move;
    facts.bestCp = best.centipawns;
    facts.bestMate = best.mateIn;
    if (played !== null) {
        facts.playedCp = played.centipawns;
        facts.playedMate = played.mateIn;
    }
    facts.good = scores
        .filter((scored) => scored.move !== message.played && scored.move !== best.move && best.mateIn === null && scored.mateIn === null && best.centipawns - scored.centipawns <= GOOD_MARGIN)
        .slice(0, MAX_GOOD)
        .map((scored) => scored.move);

    // What the detectors see: in the played move, in the best move, and as a threat before the move.
    const addTags = (prefix, uci, scored) => {
        if (scored !== null && scored.mateIn === 1) {
            facts.tags.push(prefix + "mate");
        }
        for (const kind of patternKindsOf(message.fen, uci)) {
            if (TAGGED_PATTERNS.includes(kind)) {
                facts.tags.push(prefix + kind);
            }
        }
    };
    addTags("played:", message.played, played);
    addTags("best:", best.move, best);
    if (hasMateThreatAgainstSideToMove(message.fen)) {
        facts.tags.push("threat:mate");
    }
    if (sideToMoveHasHangingPiece(message.fen)) {
        facts.tags.push("threat:hanging");
    }

    // The expected lines, so a comment can say why.
    facts.bestLine = lineAfterMove(message.fen, best.move, message.depth, LINE_PLIES);
    facts.playedLine = message.played === best.move ? facts.bestLine : lineAfterMove(message.fen, message.played, message.depth, LINE_PLIES);
    return facts;
}

/***************************************
 * ANALYSIS WORKER SCRIPT: LOOK DEEPER *
 ***************************************/

/** The longest line Look deeper shows. */
const DEEPER_LINE_PLIES = 8;

/**
 * Searches one position deeper and deeper, from depth 2 up to the given
 * depth. A deeper search is only started when it should still fit in the
 * time (each ply costs about three times the one before), so the answer
 * comes in about the given milliseconds with the deepest result found.
 */
function lookDeeper(message) {
    const started = Date.now();
    let found = null;
    let lastMilliseconds = 0;
    for (let depth = 2; depth <= message.depth; depth++) {
        const elapsed = Date.now() - started;
        if (found !== null && elapsed + lastMilliseconds * 3 > message.milliseconds) {
            break;
        }
        const searchStarted = Date.now();
        const scores = scoreAllMoves(message.fen, depth);
        lastMilliseconds = Date.now() - searchStarted;
        if (scores.length === 0) {
            break;
        }
        found = { depth: depth, scores: scores };
        postMessage({ type: "deeper-progress", depth: depth });
    }
    if (found === null) {
        return { type: "deeper", depth: 0, top: [], line: [] };
    }
    const top = deeperTop(found.scores);
    const line = lineAfterMove(message.fen, top[0].move, found.depth, DEEPER_LINE_PLIES);
    return { type: "deeper", depth: found.depth, top: top, line: positionsOfLine(message.fen, line) };
}

/**
 * The moves Look deeper draws: the best one, and up to two others that do
 * not start and end on the same squares (one arrow per square pair: the
 * other promotions of a pawn are left out). When the best move mates,
 * only the moves that mate as fast are shown: a slower win is no
 * alternative to mate.
 */
function deeperTop(scores) {
    const best = scores[0];
    const top = [];
    for (const scored of scores) {
        const squares = scored.move.slice(0, 4);
        if (top.some((shown) => shown.move.slice(0, 4) === squares)) {
            continue;
        }
        if (best.mateIn !== null && best.mateIn > 0 && scored.mateIn !== best.mateIn) {
            continue;
        }
        top.push({ move: scored.move, cp: scored.centipawns, mate: scored.mateIn });
        if (top.length === 3) {
            break;
        }
    }
    return top;
}

/**
 * A line of UCI moves as positions: after each move its FEN, the move in
 * SAN and its two squares. Stops at the first move that is not legal.
 */
function positionsOfLine(fen, moves) {
    loadPosition(fen);
    const positions = [];
    const made = [];
    for (const uci of moves) {
        const legalMoves = GenerateValidMoves();
        const move = legalMoves.find((candidate) => FormatMove(candidate) === uci);
        if (move === undefined) {
            break;
        }
        const san = GetMoveSAN(move, legalMoves);
        MakeMove(move);
        made.push(move);
        positions.push({ fen: GetFen(), san: san, from: uci.substring(0, 2), to: uci.substring(2, 4) });
    }
    while (made.length > 0) {
        UnmakeMove(made.pop());
    }
    return positions;
}

onmessage = function (event) {
    const message = event.data || {};
    if (message.type === "probe") {
        postMessage({ type: "probe", depth: probeDepth() });
        return;
    }
    if (message.type === "deeper") {
        try {
            postMessage(lookDeeper(message));
        } catch (problem) {
            postMessage({ type: "error", ply: -1, message: String(problem && problem.message ? problem.message : problem) });
        }
        return;
    }
    if (message.type === "positions") {
        try {
            postMessage({ type: "positions", id: message.id, positions: positionsOfLine(message.fen, message.moves || []) });
        } catch (problem) {
            postMessage({ type: "positions", id: message.id, positions: [] });
        }
        return;
    }
    if (message.type !== "analyse") {
        return;
    }
    try {
        postMessage({ type: "facts", facts: analysePly(message) });
    } catch (problem) {
        postMessage({ type: "error", ply: message.ply, message: String(problem && problem.message ? problem.message : problem) });
    }
};
