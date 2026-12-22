/***************************************
 * THE TUTOR'S TEACHING CHOICES (TEST) *
 ***************************************/

/**
 * The tutor's teaching choices, on made-up scores and on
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
    + "\nreturn { chooseTutorMove, tutorEnding, isDeliberateTurn, isBlunder, pickPrompt, findTeachingOffers, findBlatantMove, isEnding, scoreAllMoves, tutorIdea };")({}, () => {}, () => {});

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

test("when behind the tutor plays at the chapter's strength, never stronger (A206)", () => {
    const scores = [scored("a", -50), scored("b", -200)];
    assert.equal(tutor.chooseTutorMove(scores, [], { deliberateTurn: false, gentle: false, ply: 10, chapterMove: "b" }).move, "b");
    assert.equal(tutor.chooseTutorMove(scores, [], { deliberateTurn: false, gentle: false, ply: 10 }).move, "a", "no chapter player: the best move");
});

test("after a gift the tutor plays its best back to level (A209)", () => {
    const scores = [scored("best", -150), scored("weak", -400)];
    const context = { deliberateTurn: false, gentle: false, ply: 30, chapterMove: "weak", giftOwed: true };
    assert.equal(tutor.chooseTutorMove(scores, [], context).move, "best");
    assert.equal(tutor.chooseTutorMove(scores, [], { ...context, giftOwed: false }).move, "weak", "an earned lead is kept");
});

test("a blatant mistake is taken, unless the tutor is far ahead already (A207)", () => {
    const context = { deliberateTurn: false, gentle: false, ply: 30, blatant: "d4e5", chapterMove: "h2h3" };
    assert.equal(tutor.chooseTutorMove([scored("d4e5", 250, true), scored("h2h3", 0)], [], context).move, "d4e5");
    assert.notEqual(tutor.chooseTutorMove([scored("d4e5", 900, true), scored("x", 50)], [], context).move, "d4e5");
});

test("after move 25 the tutor prefers a trade among equal moves (A205)", () => {
    const scores = [scored("q", 10), scored("x", 5, true)];
    assert.equal(tutor.chooseTutorMove(scores, [], { deliberateTurn: false, gentle: false, ply: 60 }).move, "x");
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
    assert.deepEqual(choice, { move: "h", deliberate: true, theme: "fork", reply: "c3d5", loss: 250, reason: "deliberate" });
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
        const late = tutor.isDeliberateTurn(gameId, 6, 90) || tutor.isDeliberateTurn(gameId, 7, 90);
        assert.ok(late, "from move 40 every 2 or 3 (A205)");
    }
});

test("a hanging piece is a blatant mistake (engine, A207)", () => {
    // Black's knight on e4 hangs to the white queen; with nothing to take, nothing is blatant.
    assert.equal(tutor.findBlatantMove("r3k3/8/8/8/4n3/8/4Q3/4K3 w - - 0 1"), "e2e4");
    assert.equal(tutor.findBlatantMove("r3k3/8/8/8/8/8/3Q4/4K3 w - - 0 1"), "");
});

test("resigning and draws: the student may win an ending (A208)", () => {
    const middlegame = "r1bqkbnr/pppp1ppp/2n5/4p3/4P3/5N2/PPPP1PPP/RNBQKB1R w KQkq - 0 1";
    const ending = "4k3/8/8/8/8/8/4PPP1/R3K3 w - - 0 1";
    assert.equal(tutor.isEnding(ending), true);
    assert.equal(tutor.isEnding(middlegame), false);
    assert.equal(tutor.tutorEnding([scored("a", -600)], 30, middlegame), "resign");
    assert.equal(tutor.tutorEnding([scored("a", -600)], 30, ending), "", "the student learns to win the ending");
    assert.equal(tutor.tutorEnding([scored("a", -600)], 150, ending), "", "past move 70 too");
    assert.equal(tutor.tutorEnding([scored("a", 0, false, -3)], 30, middlegame), "resign");
    assert.equal(tutor.tutorEnding([scored("a", 100)], 130, middlegame), "draw");
    assert.equal(tutor.tutorEnding([scored("a", 400)], 130, middlegame), "");
    assert.equal(tutor.tutorEnding([scored("a", 400)], 150, middlegame), "draw", "from move 70");
    assert.equal(tutor.tutorEnding([scored("a", -600)], 200, ending), "draw", "move 100");
    assert.equal(tutor.tutorEnding([scored("a", 10)], 60, middlegame), "");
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
