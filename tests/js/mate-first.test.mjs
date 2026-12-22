/********************************************************************************
 * A MATE IS ALWAYS THE BEST MOVE, AND A QUEEN PROMOTION COMES BEFORE THE OTHER *
 ********************************************************************************/

/**
 * A mate is always the best move, and a queen promotion comes before the
 * other promotions that score the same (g8=Q# was hidden under g8=R#).
 * Run with: node --test tests/js/
 */

import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { dirname, join } from "node:path";

const projectFolder = join(dirname(fileURLToPath(import.meta.url)), "../..");
const FILES = [
    "public/assets/vendor/garbochess/garbochess.js",
    "public/assets/js/engine/move-chooser.js",
    "public/assets/js/engine/garbochess-engine.js",
];
const code = FILES.map((file) => readFileSync(join(projectFolder, file), "utf8")).join("\n;\n");
const engine = new Function("self", "postMessage", "importScripts", code + "\nreturn { scoreAllMoves };")({}, () => {}, () => {});

test("g8=Q# comes first, before g8=R# and a slower mate", () => {
    for (const depth of [2, 4, 6]) {
        const scores = engine.scoreAllMoves("k7/6P1/1K6/8/2P5/8/8/8 w - - 0 1", depth);
        assert.equal(scores[0].move, "g7g8q", "depth " + depth);
        assert.equal(scores[0].mateIn, 1);
    }
});
