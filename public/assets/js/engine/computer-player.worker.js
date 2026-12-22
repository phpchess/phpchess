/*******************
 * COMPUTER PLAYER *
 *******************/

/**
 * Computer player: a Web Worker that decides the computer opponent's move.
 *
 * Runs in the player's browser so the server does no chess thinking. The move
 * it decides is then sent to the server like any other move, and the server
 * checks it. The same position, player settings, game and move number
 * always give the same move, on every device.
 *
 * Files loaded, in order:
 *   GarboChess (vendor, BSD-3-Clause, unchanged), then our move chooser, opening book and
 *   our GarboChess helpers. To use a different engine, see the engine guide in docs.
 *
 * Messages in:
 *   { type: "decide", fen, player: {...}, gameId, ply, movesSoFar }   (movesSoFar: null if not from the normal start)
 *   { type: "decide", fen, engineBlock: {...}, depthCap, gameId, ply, movesSoFar }
 *       (the game page: a player's engine block from computer-players.json)
 *   { type: "score",  fen, depth }            (every move scored, for tests and the admin page)
 * Messages out:
 *   { type: "decision", fen, move, depth, reason, candidates, nodes, milliseconds }
 *   { type: "scores",   fen, depth, moves: [...], nodes, milliseconds }
 *   { type: "error",    message }
 *
 * Loaded by engine/computer-opponent.js.
 */

"use strict";

/*****************************************************
 * COMPUTER PLAYER WORKER SCRIPT: LOADING THE ENGINE *
 *****************************************************/

// GarboChess sets its own onmessage handler when it loads; ours below replaces
// it, so only this file's protocol is active.
importScripts(
    "../../vendor/garbochess/garbochess.js",
    "move-chooser.js",
    "opening-book.js",
    "garbochess-engine.js"
);

// The opening book, read once from the install itself the first time a
// move is decided. A missing book only means no book moves.
let bookLoaded = false;
function loadBookOnce() {
    if (bookLoaded) {
        return;
    }
    bookLoaded = true;
    try {
        const request = new XMLHttpRequest();
        request.open("GET", "../../engine/book/book.json", false); // a worker may wait
        request.send();
        if (request.status === 200) {
            setOpeningBook(JSON.parse(request.responseText));
        }
    } catch (problem) {
        setOpeningBook(null);
    }
}

/**
 * A computer player's settings for this game: from its engine block in
 * computer-players.json (Uneven players vary per game), with the admin's
 * depth cap applied on top of the player's own.
 */
function playerForGame(engineBlock, gameId, depthCap) {
    const player = JSON.parse(JSON.stringify(settingsForGame(engineBlock, gameId)));
    if (player.depth && Number.isInteger(depthCap) && depthCap > 0) {
        player.depth.depthCap = Math.min(player.depth.depthCap || depthCap, depthCap);
        player.depth.baseDepth = Math.min(player.depth.baseDepth, depthCap);
    }
    return player;
}

/******************************************************
 * COMPUTER PLAYER WORKER SCRIPT: TALKING TO THE PAGE *
 ******************************************************/

self.onmessage = function (event) {
    const request = event.data;
    const startedAt = performance.now();

    try {
        if (request === null || typeof request !== "object") {
            throw new Error("Unknown request.");
        }

        if (request.type === "decide") {
            loadBookOnce();
            const movesSoFar = Array.isArray(request.movesSoFar) ? request.movesSoFar.map(String) : null;
            const gameId = String(request.gameId);
            const player = request.player || playerForGame(request.engineBlock, gameId, request.depthCap);
            const decision = decideMove(String(request.fen), player, gameId, Number(request.ply), movesSoFar);
            self.postMessage({
                type: "decision",
                fen: request.fen,
                move: decision.move,
                depth: decision.depth,
                reason: decision.reason,
                candidates: decision.candidates,
                nodes: decision.nodes,
                milliseconds: Math.round(performance.now() - startedAt),
            });
            return;
        }

        if (request.type === "score") {
            if (!Number.isInteger(request.depth) || request.depth < 1) {
                throw new Error("Depth must be a whole number of 1 or more.");
            }
            const moves = scoreAllMoves(String(request.fen), request.depth);
            self.postMessage({
                type: "scores",
                fen: request.fen,
                depth: request.depth,
                moves: moves,
                nodes: g_nodeCount,
                milliseconds: Math.round(performance.now() - startedAt),
            });
            return;
        }

        throw new Error("Unknown request.");
    } catch (problem) {
        self.postMessage({ type: "error", message: String(problem.message || problem) });
    }
};
