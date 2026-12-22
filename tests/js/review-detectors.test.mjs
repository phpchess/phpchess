/********************************************************
 * THE BROWSER'S REVIEW DETECTORS ON THE SHARED FIXTURE *
 ********************************************************/

/**
 * The browser's review detectors on the shared fixture.
 *
 * tests/Review/fixtures/patterns.json holds fixed positions, at least two for
 * and two against each pattern. PHP (tests/Review/DetectorsTest.php) and this
 * test run the same cases, so the browser's candidates and the server's
 * checks agree. Mate and mate threats come from the engine.
 * Run with: node --test tests/js/
 */

import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { dirname, join } from "node:path";
import { loadEngine } from "../../tools/engine-in-node.mjs";

const projectFolder = join(dirname(fileURLToPath(import.meta.url)), "../..");
const fixture = JSON.parse(readFileSync(join(projectFolder, "tests/Review/fixtures/patterns.json"), "utf8"));

// detectors.js is a plain script: its functions are taken out of one wrapper function.
const detectorsCode = readFileSync(join(projectFolder, "public/assets/js/review/detectors.js"), "utf8");
const detectors = new Function(detectorsCode + "\nreturn { patternKindsOf, boardFromFen, isHanging, squareNumber };")();
const engine = loadEngine();

for (const testCase of fixture.cases) {
    test(testCase.kind + ": " + testCase.name, () => {
        let found;
        if (testCase.kind === "hanging") {
            found = detectors.isHanging(detectors.boardFromFen(testCase.fen).board, detectors.squareNumber(testCase.square));
        } else if (testCase.kind === "mate_threat") {
            found = engine.hasMateThreatAgainstSideToMove(testCase.fen);
        } else if (testCase.kind === "mate") {
            const scored = engine.scoreAllMoves(testCase.fen, 2).find((entry) => entry.move === testCase.move);
            found = scored !== undefined && scored.mateIn === 1;
        } else {
            found = detectors.patternKindsOf(testCase.fen, testCase.move).includes(testCase.kind);
        }
        assert.equal(found, testCase.expected);
    });
}
