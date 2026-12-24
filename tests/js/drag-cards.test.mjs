/****************************
 * TESTS FOR DRAGGING CARDS *
 ****************************/

/**
 * Tests for dragging cards: which place a card gets, and how fast the page
 * scrolls along near its edges.
 *
 * Run with: node --test "tests/js/*.test.mjs"
 */

import { test } from "node:test";
import assert from "node:assert/strict";
import { scrollSpeed, slotFor } from "../../public/assets/js/drag-and-drop/drag-cards.js";

// Three other cards of 40 pixels, at 0, 40 and 80.
const middles = [20, 60, 100];

test("a card changes places after half its height", () => {
    assert.equal(slotFor(0, middles), 0);
    assert.equal(slotFor(19, middles), 0);
    assert.equal(slotFor(21, middles), 1);
    assert.equal(slotFor(59, middles), 1);
    assert.equal(slotFor(61, middles), 2);
});

test("far above is the first place, far below the last, and an empty list has one place", () => {
    assert.equal(slotFor(-500, middles), 0);
    assert.equal(slotFor(500, middles), 3);
    assert.equal(slotFor(500, []), 0);
});

test("the page scrolls only near its edges, and faster towards them", () => {
    assert.equal(scrollSpeed(400, 800), 0);
    assert.ok(scrollSpeed(80, 800) < 0);
    assert.ok(scrollSpeed(10, 800) < scrollSpeed(80, 800));
    assert.ok(scrollSpeed(790, 800) > scrollSpeed(720, 800));
    assert.equal(scrollSpeed(-300, 800), -scrollSpeed(1100, 800));
});
