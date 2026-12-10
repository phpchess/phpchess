/**
 * The tutor: a Web Worker that decides the tutor's moves in a ladder tutor
 * game and studies the student's position (Tutor-10, A188, A198-A204).
 *
 * Runs in the player's browser (the server does no chess thinking). Depth
 * comes from the device (a quick timed search, as the review does, A153) and
 * is never more than 5 (A198), nor more than the admin's cap (A49).
 *
 * Files loaded, in order: GarboChess (vendor, BSD-3-Clause, unchanged), our
 * GarboChess helpers, the review's pattern detectors, the tutor's choices.
 *
 * Messages in:
 *   { type: "teach", fen, gameId, ply, tutorMoveNumber, themes, gentle, depthCap, chapterEngine, giftOwed }
 *       giftOwed: the student took a deliberate move and leads by it (A209)
 *       chapterEngine: the engine block of the computer player of the chapter's
 *       strength (computer-players.json), played when the tutor is behind (A206)
 *   { type: "study", fen, depthCap }     the student's turn: their moves scored, the tutor's idea
 * Messages out:
 *   { type: "taught", move, deliberate, theme, reply, ending, tutorKinds, isLevel }
 *       isLevel: the tutor is level or ahead again (a gift is paid back, A209)
 *       ending: "resign", "draw" or "" (A204), decided before the move;
 *       tutorKinds: the patterns the tutor's move shows (for the T prompt)
 *   { type: "studied", fen, scores, idea, looseSquares }
 *   { type: "error", message }
 */

"use strict";

importScripts(
    "../../vendor/garbochess/garbochess.js",
    "move-chooser.js",
    "opening-book.js",
    "garbochess-engine.js",
    "../review/detectors.js",
    "tutor-chooser.js"
);

// ===== The device's depth (A198) =====

// The deepest first; the tutor's move and its checks must fit in about 1.5 s a ply.
const TUTOR_DEPTH_TIERS = [5, 4, 3];
const TUTOR_MILLISECONDS_PER_PLY = 1500;
let deviceDepth = 0;

/** The depth for this device, timed once: each extra ply costs about three times as much. */
function depthForDevice(depthCap) {
    if (deviceDepth === 0) {
        const atFour = Math.max(1, probeMilliseconds(4));
        deviceDepth = 3;
        for (const depth of TUTOR_DEPTH_TIERS) {
            if (atFour * Math.pow(3, depth - 4) <= TUTOR_MILLISECONDS_PER_PLY) {
                deviceDepth = depth;
                break;
            }
        }
    }
    const cap = Number.isInteger(depthCap) && depthCap > 0 ? depthCap : 5;
    return Math.max(1, Math.min(deviceDepth, cap, 5));
}

// ===== The tutor's move =====

function teach(request) {
    const depth = depthForDevice(request.depthCap);
    const gameId = String(request.gameId);
    const scores = scoreAllMoves(request.fen, depth);
    const ending = tutorEnding(scores, request.ply, request.fen);
    const deliberateTurn = isDeliberateTurn(gameId, request.tutorMoveNumber, request.ply);
    const offers = deliberateTurn ? findTeachingOffers(request.fen, scores, request.themes, depth) : [];
    const choice = chooseTutorMove(scores, offers, {
        deliberateTurn: deliberateTurn,
        gentle: request.gentle,
        ply: request.ply,
        blatant: findBlatantMove(request.fen),
        // Only needed when the tutor is behind or level (saves time on phones).
        chapterMove: tutorValue(scores[0]) <= 0 ? chapterMove(request, gameId) : "",
        giftOwed: request.giftOwed === true,
    });
    return {
        type: "taught",
        move: choice.move,
        deliberate: choice.deliberate,
        theme: choice.theme,
        reply: choice.reply,
        ending: ending,
        tutorKinds: choice.deliberate ? [] : patternKindsOf(request.fen, choice.move),
        isLevel: tutorValue(scores[0]) >= 0,
    };
}

/**
 * The move of the computer player of the chapter's strength (A206), with
 * its own depth and blind spots, never deeper than the device allows; ""
 * when the page sent no player.
 */
function chapterMove(request, gameId) {
    if (!request.chapterEngine) {
        return "";
    }
    const player = JSON.parse(JSON.stringify(settingsForGame(request.chapterEngine, gameId)));
    const cap = depthForDevice(request.depthCap);
    if (player.depth) {
        player.depth.depthCap = Math.min(player.depth.depthCap || cap, cap);
        player.depth.baseDepth = Math.min(player.depth.baseDepth, cap);
    }
    return decideMove(request.fen, player, gameId, request.ply, null).move;
}

// ===== The student's turn =====

function study(request) {
    const depth = depthForDevice(request.depthCap);
    const position = boardFromFen(request.fen);
    const loose = hangingPieces(position.board, position.side).map((square) => "abcdefgh"[square % 8] + (Math.floor(square / 8) + 1));
    return {
        type: "studied",
        fen: request.fen,
        scores: scoreAllMoves(request.fen, depth),
        idea: tutorIdea(request.fen, depth),
        looseSquares: loose,
    };
}

// ===== Talking to the page =====

self.onmessage = function (event) {
    const request = event.data;
    try {
        if (request && request.type === "teach") {
            self.postMessage(teach(request));
            return;
        }
        if (request && request.type === "study") {
            self.postMessage(study(request));
            return;
        }
        throw new Error("Unknown request.");
    } catch (problem) {
        self.postMessage({ type: "error", message: String(problem.message || problem) });
    }
};
