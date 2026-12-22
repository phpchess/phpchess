/**********************************************
 * THE PRINCIPLES THE TUTOR ASKS ABOUT (TEST) *
 **********************************************/

/**
 * The principles the tutor asks about: each check on a
 * fixed position, the question moment and the three answers.
 * Run with: node --test tests/js/
 */

import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { dirname, join } from "node:path";

const projectFolder = join(dirname(fileURLToPath(import.meta.url)), "../..");

// The detectors, the tutor's rules (tutorValue) and the principles, joined as the worker loads them.
const FILES = [
    "public/assets/js/review/detectors.js",
    "public/assets/js/engine/tutor-chooser.js",
    "public/assets/js/engine/principles.js",
];
const code = FILES.map((file) => readFileSync(join(projectFolder, file), "utf8")).join("\n;\n");
const principles = new Function(code
    + "\nreturn { findPrinciple, isQuestionMoment, principleChoices, principlesForChapter, principleLetter };")();

function scored(move, centipawns) {
    return { move: move, centipawns: centipawns, mateIn: null };
}

// ===== When the tutor asks =====

test("a clear swing with one good move is a question moment", () => {
    const scores = [scored("a", 200), scored("b", 0), scored("c", -10)];
    assert.equal(principles.isQuestionMoment(scores, "c"), true);
});

test("no question when another move was nearly as good", () => {
    const scores = [scored("a", 200), scored("b", 180), scored("c", -10)];
    assert.equal(principles.isQuestionMoment(scores, "c"), false);
});

test("no question for a small difference", () => {
    const scores = [scored("a", 100), scored("b", 0)];
    assert.equal(principles.isQuestionMoment(scores, "b"), false);
});

test("no question for the best move", () => {
    assert.equal(principles.isQuestionMoment([scored("a", 300), scored("b", 0)], "a"), false);
});

// ===== The bands =====

test("principles grow with the chapters", () => {
    const early = principles.principlesForChapter(1);
    const late = principles.principlesForChapter(18);
    assert.ok(early.includes("square_rule"));
    assert.ok(!early.includes("castle"));
    assert.ok(late.includes("castle") && late.includes("rook_behind") && late.includes("square_rule"));
});

test("three different answers, the right one among them", () => {
    const choices = principles.principleChoices("opposition", 3, 11);
    assert.equal(choices.length, 3);
    assert.equal(new Set(choices).size, 3);
    assert.ok(choices.includes("opposition"));
});

test("protect, threat and tactic light S, T and O", () => {
    assert.equal(principles.principleLetter("protect"), "S");
    assert.equal(principles.principleLetter("threat"), "T");
    assert.equal(principles.principleLetter("tactic"), "O");
    assert.equal(principles.principleLetter("race"), "P");
});

// ===== The checks, on fixed positions =====

test("the rule of the square: the king must step into the pawn's square", () => {
    // Black pawn on a5 runs to a1; White's king on e3: Kd3 stays in the square, Kf3 leaves it.
    const found = principles.findPrinciple("8/8/8/p7/8/4K3/8/7k w - - 0 1", "e3d3", "e3f3", 1, 0);
    assert.equal(found.id, "square_rule");
    assert.ok(found.drawings.some((drawing) => drawing.type === "area"));
});

test("win the race: push the passed pawn", () => {
    // White's free pawn on h4; both kings far away.
    const found = principles.findPrinciple("k7/8/8/8/7P/8/8/K7 w - - 0 1", "h4h5", "a1b1", 1, 0);
    assert.equal(found.id, "race");
});

test("the king walks to the centre in the ending", () => {
    // Pawns locked; the best king move goes to the centre, the move played goes to the edge.
    const found = principles.findPrinciple("4k3/8/3p4/3P4/8/8/8/K7 w - - 0 1", "a1b2", "a1a2", 1, 0);
    assert.equal(found.id, "king_centre");
});

test("protect: the move played leaves a piece loose", () => {
    // White's bishop on c4 is guarded by the pawn on b3; moving that pawn leaves it loose to the black rook on c8.
    const found = principles.findPrinciple("2r1k3/8/8/8/2B5/1P6/8/4K3 w - - 0 1", "e1d2", "b3b4", 1, 0);
    assert.equal(found.id, "protect");
    assert.ok(found.drawings.some((drawing) => drawing.type === "ring" && drawing.square === "c4"));
});

test("castle early: from chapter 7", () => {
    const fen = "r1bqk2r/pppp1ppp/2n2n2/2b1p3/2B1P3/5N2/PPPP1PPP/RNBQK2R w KQkq - 0 1";
    assert.equal(principles.findPrinciple(fen, "e1g1", "h2h3", 7, 8).id, "castle");
    assert.equal(principles.findPrinciple(fen, "e1g1", "h2h3", 3, 8), null, "not asked before its band");
});

test("no principle when no check proves one", () => {
    assert.equal(principles.findPrinciple("4k3/8/8/8/8/8/PPPP4/4K3 w - - 0 1", "a2a3", "b2b3", 1, 0), null);
});
