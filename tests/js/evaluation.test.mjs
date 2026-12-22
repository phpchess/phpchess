/********************************
 * THE EVALUATION BAR'S NUMBERS *
 ********************************/

/**
 * The evaluation bar's numbers: White's share and the score text.
 * Run with: node --test "tests/js/*.test.mjs"
 */

import { test } from "node:test";
import assert from "node:assert/strict";
import { whiteShare, scoreText } from "../../public/assets/js/board/evaluation.js";

test("a level game fills half the bar", () => {
    assert.equal(whiteShare({ cp: 0, mate: null }), 50);
});

test("big scores and mates nearly fill the bar, never completely", () => {
    assert.equal(whiteShare({ cp: 5000, mate: null }), 98);
    assert.equal(whiteShare({ cp: 0, mate: -3 }), 2);
});

test("the score text is from White's side", () => {
    assert.equal(scoreText({ cp: 140, mate: null }), "+1.4");
    assert.equal(scoreText({ cp: -30, mate: null }), "−0.3");
    assert.equal(scoreText({ cp: 0, mate: 3 }), "M3");
    assert.equal(scoreText({ cp: 0, mate: -2 }), "−M2");
});
