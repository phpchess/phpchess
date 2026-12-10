/**
 * The tutor's teaching choices (Tutor-10, A199-A204), on made-up scores and on
 * fixed positions with the real engine and detectors.
 * Run with: node --test tests/js/
 */

import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { dirname, join } from "node:path";

const projectFolder = join(dirname(fileURLToPath(import.meta.url)), "../..");

// The worker's files in its order, joined into one function (as tools/engine-in-node.mjs does).
const FILES = [
    "public/assets/vendor/garbochess/garbochess.js",
    "public/assets/js/engine/move-chooser.js",
    "public/assets/js/engine/garbochess-engine.js",
    "public/assets/js/review/detectors.js",
    "public/assets/js/engine/tutor-chooser.js",
];
const code = FILES.map((file) => readFileSync(join(projectFolder, file), "utf8")).join("\n;\n");
const tutor = new Function("self", "postMessage", "importScripts", code
    + "\nreturn { chooseTutorMove, tutorEnding, isDeliberateTurn, isBlunder, pickPrompt, findTeachingOffers, scoreAllMoves, tutorIdea };")({}, () => {}, () => {});

/** A made-up scored move. */
function scored(move, centipawns, isCapture = false, mateIn = null) {
    return { move: move, centipawns: centipawns, mateIn: mateIn, isCapture: isCapture, givesCheck: false, isGiveaway: false };
}

test("the tutor keeps the game level when it is ahead", () => {
    const scores = [scored("a", 400), scored("b", 120), scored("c", 20), scored("d", -300)];
    const choice = tutor.chooseTutorMove(scores, [], { deliberateTurn: false, gentle: false, ply: 40 });
    assert.equal(choice.move, "c");
    assert.equal(choice.deliberate, false);
});

test("the tutor plays its best move when behind", () => {
    const scores = [scored("a", -50), scored("b", -200)];
    assert.equal(tutor.chooseTutorMove(scores, [], { deliberateTurn: false, gentle: false, ply: 10 }).move, "a");
});

test("in a gentle game the tutor does not win back the student's lead", () => {
    const scores = [scored("a", 0), scored("b", -140), scored("c", -400)];
    // Level for the tutor: it aims at staying behind, so it takes b.
    assert.equal(tutor.chooseTutorMove(scores, [], { deliberateTurn: false, gentle: true, ply: 30 }).move, "b");
});

test("the tutor never walks into mate to stay level", () => {
    const scores = [scored("a", 300), scored("b", 0, false, -2)];
    assert.equal(tutor.chooseTutorMove(scores, [], { deliberateTurn: false, gentle: false, ply: 30 }).move, "a");
});

test("in the opening a quiet move beats an equal trade", () => {
    const scores = [scored("x", 10, true), scored("q", 5)];
    assert.equal(tutor.chooseTutorMove(scores, [], { deliberateTurn: false, gentle: false, ply: 6 }).move, "q");
});

test("a deliberate move is played when due and found", () => {
    const offers = [{ move: "h", theme: "fork", reply: "c3d5", loss: 250 }];
    const choice = tutor.chooseTutorMove([scored("a", 0)], offers, { deliberateTurn: true, gentle: false, ply: 20 });
    assert.deepEqual(choice, { move: "h", deliberate: true, theme: "fork", reply: "c3d5" });
});

test("a deliberate move comes every 4 to 6 tutor moves", () => {
    for (const gameId of ["1", "2", "3", "77"]) {
        const turns = [];
        for (let number = 1; number <= 18; number++) {
            if (tutor.isDeliberateTurn(gameId, number)) {
                turns.push(number);
            }
        }
        const rhythm = turns[0];
        assert.ok(rhythm >= 4 && rhythm <= 6, "rhythm " + rhythm);
        assert.ok(turns.every((turn) => turn % rhythm === 0));
    }
});

test("the tutor resigns when lost and offers a draw late in a level ending", () => {
    assert.equal(tutor.tutorEnding([scored("a", -600)], 30), "resign");
    assert.equal(tutor.tutorEnding([scored("a", 0, false, -3)], 30), "resign");
    assert.equal(tutor.tutorEnding([scored("a", 10)], 130), "draw");
    assert.equal(tutor.tutorEnding([scored("a", 10)], 60), "");
});

test("a student move losing two pawns is a blunder", () => {
    const scores = [scored("best", 50), scored("ok", -100), scored("bad", -200)];
    assert.equal(tutor.isBlunder(scores, "ok"), false);
    assert.equal(tutor.isBlunder(scores, "bad"), true);
});

test("the STOP prompt: opportunity, threat, safety, plan", () => {
    const base = { offer: null, explain: false, tutorKinds: [], tutorMove: "", looseSquares: [], ply: 4 };
    const offer = tutor.pickPrompt({ ...base, offer: { theme: "fork", reply: "c3d5" } });
    assert.equal(offer.letter, "O");
    assert.equal(offer.arrows.length, 0, "a nudge first (A203)");
    assert.equal(tutor.pickPrompt({ ...base, offer: { theme: "fork", reply: "c3d5" }, explain: true }).arrows.length, 1);
    assert.equal(tutor.pickPrompt({ ...base, tutorKinds: ["fork"], tutorMove: "f6e4" }).letter, "T");
    assert.equal(tutor.pickPrompt({ ...base, looseSquares: ["f3"] }).letter, "S");
    assert.equal(tutor.pickPrompt(base).letter, "P");
});

test("a checked deliberate move shows the chapter's theme (engine)", () => {
    // The tutor (White) has a knight the black bishop can reach: some knight
    // moves leave it loose, and the student's best reply takes it.
    const fen = "4k3/pppb1ppp/8/8/8/2N5/PPP2PPP/4K3 w - - 0 1";
    const scores = tutor.scoreAllMoves(fen, 3);
    const offers = tutor.findTeachingOffers(fen, scores, ["wins_hanging"], 3);
    assert.ok(offers.length > 0, "some move leaves a piece to take");
    for (const offer of offers) {
        assert.equal(offer.theme, "wins_hanging");
        assert.ok(offer.loss >= 100);
    }
});
