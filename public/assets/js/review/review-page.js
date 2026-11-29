/**
 * The analysis and review progress page (Tutor-3, A137, A141).
 *
 * Runs analysis.worker.js one ply at a time, from where the stored facts
 * end, and sends the facts in batches of data-batch plies (the first batch
 * is the first ten moves, so the first notes show after a few seconds).
 * The server checks the facts and answers with the notes of those plies,
 * which are added to the list (analysis), and, after the last ply, with
 * the finished board's address, where the page then goes.
 *
 * Closing the page loses at most the current batch: the next visit
 * continues from the stored plies.
 */

"use strict";

(function () {
    const root = document.getElementById("review-page");
    if (!root) {
        return;
    }
    const moves = JSON.parse(root.dataset.moves);
    const fens = JSON.parse(root.dataset.fens);
    const startFen = root.dataset.startFen;
    const isFromStart = startFen === "rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1";
    const depth = Number(root.dataset.depth);
    const batchSize = Number(root.dataset.batch);
    const progress = document.getElementById("review-progress");
    const status = document.getElementById("review-status");
    const notesList = document.getElementById("review-notes");
    const symbolSigns = { 1: "!", 2: "?", 4: "??", 6: "?!" };

    let pliesDone = Number(root.dataset.pliesDone);
    let waiting = [];

    function showProgress() {
        progress.value = pliesDone + waiting.length;
        status.textContent = root.dataset.textProgress
            .replace("{done}", String(pliesDone + waiting.length))
            .replace("{total}", String(moves.length));
    }

    function showNotes(notes) {
        for (const note of notes) {
            if (note.comment === "" && note.symbols.length === 0) {
                continue;
            }
            const item = document.createElement("li");
            const moveNumber = Math.floor(note.ply / 2) + 1;
            const sign = note.symbols.map((code) => symbolSigns[code] || "").join("");
            const label = document.createElement("strong");
            label.textContent = moveNumber + (note.ply % 2 === 0 ? ". " : "... ") + note.san + sign;
            item.appendChild(label);
            if (note.comment !== "") {
                item.appendChild(document.createTextNode(" " + note.comment));
            }
            notesList.appendChild(item);
        }
    }

    function fail() {
        status.textContent = root.dataset.textFailed;
    }

    /** Sends the waiting facts; the answer says how far the server got. */
    function sendBatch() {
        const form = new FormData();
        form.append("_csrf", root.dataset.csrf);
        form.append("mode", root.dataset.mode);
        form.append("facts", JSON.stringify(waiting));
        return fetch(root.dataset.factsUrl, { method: "POST", body: form, credentials: "same-origin" })
            .then((response) => response.ok ? response.json() : Promise.reject(new Error("HTTP " + response.status)))
            .then((answer) => {
                waiting = [];
                pliesDone = answer.pliesDone;
                showNotes(answer.notes || []);
                showProgress();
                if (answer.boardUrl) {
                    status.textContent = root.dataset.textDone;
                    window.location.href = answer.boardUrl;
                    return false;
                }
                return true;
            });
    }

    // ===== The worker =====

    const worker = new Worker(root.dataset.workerUrl);
    worker.onerror = fail;

    function analyseNext() {
        const ply = pliesDone + waiting.length;
        if (ply >= moves.length || waiting.length >= batchSize) {
            sendBatch().then((goOn) => {
                if (goOn && pliesDone < moves.length) {
                    analyseNext();
                } else if (goOn) {
                    // Every ply is stored but no board came back: ask the server to open it.
                    const form = document.createElement("form");
                    form.method = "post";
                    form.action = root.dataset.startUrl;
                    for (const [name, value] of [["_csrf", root.dataset.csrf], ["mode", root.dataset.mode]]) {
                        const field = document.createElement("input");
                        field.type = "hidden";
                        field.name = name;
                        field.value = value;
                        form.appendChild(field);
                    }
                    document.body.appendChild(form);
                    form.submit();
                }
            }).catch(fail);
            return;
        }
        worker.postMessage({
            type: "analyse",
            ply: ply,
            fen: fens[ply],
            played: moves[ply],
            movesSoFar: isFromStart ? moves.slice(0, ply) : null,
            depth: depth,
        });
    }

    worker.onmessage = function (event) {
        const message = event.data || {};
        if (message.type === "facts") {
            waiting.push(message.facts);
            showProgress();
            analyseNext();
        } else {
            fail();
        }
    };

    showProgress();
    analyseNext();
})();
