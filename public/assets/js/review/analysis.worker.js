/**
 * Game analysis worker: the engine's facts for one ply of a finished game
 * (Tutor-3, A138, A141). Runs in the player's browser, so the server does no
 * chess thinking.
 *
 * Files loaded, in order: GarboChess (vendor, BSD-3-Clause, unchanged), the
 * move chooser (garbochess-engine.js needs it), the opening book, our
 * GarboChess helpers and the review detectors. See docs/ENGINE_HOWTO.md.
 *
 * Message in:
 *   { type: "analyse", ply, fen, played, movesSoFar, depth }
 *     fen: the position before the move; played: the move as UCI ("e2e4");
 *     movesSoFar: the game's moves before it (UCI), or null from a set position.
 * Message out:
 *   { type: "facts", facts: { ply, book, best, bestCp, bestMate, playedCp, playedMate, good, tags } }
 *   { type: "error", ply, message }
 * The facts' meaning is in src/Domain/Review/AnalysisFacts.php.
 *
 * The depth is fixed and there is no time limit, so every device gives the
 * same facts (A141).
 */

"use strict";

importScripts(
    "../../vendor/garbochess/garbochess.js",
    "../engine/move-chooser.js",
    "../engine/opening-book.js",
    "../engine/garbochess-engine.js",
    "detectors.js"
);

// "Good moves" are at most this far below the best (A138), and at most this many are sent.
const GOOD_MARGIN = 50;
const MAX_GOOD = 3;

// The patterns the tags may name (AnalysisFacts::PATTERNS).
const TAGGED_PATTERNS = ["fork", "pin", "skewer", "wins_hanging"];

// --- The opening book, read once ---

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

// --- One ply ---

function analysePly(message) {
    const facts = {
        ply: message.ply, book: false, best: "", bestCp: 0, bestMate: null,
        playedCp: 0, playedMate: null, good: [], tags: [],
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
    return facts;
}

onmessage = function (event) {
    const message = event.data || {};
    if (message.type !== "analyse") {
        return;
    }
    try {
        postMessage({ type: "facts", facts: analysePly(message) });
    } catch (problem) {
        postMessage({ type: "error", ply: message.ply, message: String(problem && problem.message ? problem.message : problem) });
    }
};
