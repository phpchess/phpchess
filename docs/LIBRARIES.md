# phpChess 6 — Third-party libraries

Every library phpChess 6 uses or plans to use, checked against A16 (client side) and the no-new-dependency rule. A library enters the code only once its row says **approved**. Re-check every row when its version changes.

**Last checked: 2026-11-22.**
- **Licence and version** come from the package registries (npm, Packagist).
- **Vulnerabilities** were checked against the OSV database (osv.dev) for the exact version.
- **"No network calls"** still has to be confirmed by reading the code when each library is first used. The registry check can't prove it.

## Browser (A16: permissive licence, local files only, no outside requests, offline)
| Library | Purpose | Feature | Version | Licence | Own dependencies | Known vulnerabilities | No network calls | Status |
|---|---|---|---|---|---|---|---|---|
| cm-chessboard | The board: drag-and-drop and tap moves, SVG pieces | G-04 | 8.15.8 | MIT | none | none | **yes**: the only request is the piece sprite, loaded from our own `assets/` path | **approved** (A32); vendored in `public/assets/vendor/cm-chessboard/` (Play-1), SHA-256 in its `SOURCE.md`. Arrows and markers extensions checked for Tutor-2 (A134, 2026-11-27): same package and licence, already vendored; they only draw SVG and load their sprites (`arrows.svg`, `markers.svg`) from our `assets/`, no other requests. Local change (2026-11-30): coordinate font size set without an inline style attribute, for the CSP; see its `SOURCE.md` |
| chess.js | Move rules in the browser, for instant feedback only (the server decides, K1) | G-04 | 1.4.0 | BSD-2-Clause | none | none | **yes**: no network calls in `dist/esm/chess.js` | **approved** (A32); vendored in `public/assets/vendor/chess.js/` (Play-1), SHA-256 in its `SOURCE.md` |
| qrcode-generator | QR codes for game invitations | G-21 | 2.0.4 | MIT | none | none | to confirm | candidate |
| stockfish (Stockfish.js) | Fallback engine, only if GarboChess falls short | CP-01 | 19.0.1 | GPL-3.0 (the engine exception in A16) | none | none | to confirm if used | fallback |
| GarboChess-JS | Computer opponent engine (first choice, CP-01), scored per move by our wrapper | CP-01 | file of commit 4ff0f9e (2012), SHA-256 recorded in its `SOURCE.md` | BSD-3-Clause | none | none known (dormant since 2012; we read and own the copy) | **yes**: no XMLHttpRequest, fetch, importScripts or WebSocket in the file | **approved for the proof**; vendored in `public/assets/vendor/garbochess/`; see [proofs/engine-proof.md](proofs/engine-proof.md) |
| Lichess chess-openings (data) | Opening book and opening names: `public/assets/engine/book/a.tsv`–`e.tsv` (ECO, name, moves) | CP-02 | files as supplied by the user, 2026-11-24 | CC0-1.0 | none | none (data, no code) | **yes**: plain text | **approved** (A52) |
| Opening traps sample (data) | `traps-sample.tsv`: popular losing opening moves from Lichess games with engine refutation, for low-level and teacher players | CP-03 | supplied by the user, 2026-11-24 (8 rows) | CC0-1.0 (Lichess database) | none | none (data) | **yes**: plain text | **approved** (A52) |
| Lichess puzzle database (data) | Strength test (Tutor-1): 68 puzzles, 4 per rating band 600–2200, in `src/Domain/Strength/strength-puzzles.csv`, picked by `tools/pick-puzzles.php` from https://database.lichess.org/ (`lichess_db_puzzle.csv.zst`, downloaded 2026-11-25; full file kept outside the repo) | Tutor-1 | 2026-11-25 download | CC0-1.0 | none | none (data) | **yes**: plain text | **approved** (A59) |
| Lichess puzzle database (data), puzzle set | Puzzle trainer (L-01): 3,334 puzzles, 521 KB, in `src/Domain/Puzzles/puzzle-set.csv`, picked by `tools/build-puzzle-set.php` from the same download (popularity ≥80, ≥1,000 plays, 25 motifs × 10 rating bands) | L-01 | 2026-11-25 download | CC0-1.0 | none | none (data) | **yes**: plain text | **approved** (A76, A80) |
| Profanity lists (data), starter word list | Word filter starter list (Club-3): `src/Domain/Community/starter-words.txt`, 955 entries, built by `tools/build-word-list.php` from dsojevic/profanity-list `en.json` and coffee-and-fun/google-profanity-words `data/en.txt` (mild, religious and ordinary words, chess words and names left out, A91); both licence notices are in the file | C-05 | 2026-11-26 download | MIT (both) | none | none (data) | **yes**: plain text | **approved** (A89, A91) |

## Server (Composer, runtime)
| Library | Purpose | Feature | Version | Licence | Own dependencies | Known vulnerabilities | Status |
|---|---|---|---|---|---|---|---|
| PHPMailer | Sending mail over SMTP | N-02, ID-02, ID-06 | v7.5.2 (exact pin) | LGPL-2.1-only | none (PHP extensions only) | none (composer audit, 2026-12-29); 7.5.0 had one (endless loop in header encoding with ISO-2022/JIS character sets; phpChess sends UTF-8 only), fixed in 7.5.1; 7.2.0 had 8 advisories (header and address injection, STARTTLS, html2text), fixed in 7.4.0 | **the only server package** (A246); approved (decision 2), added in Core-4. The release leaves out its POP3, OAuth, DSN and language files |

## Development only (never in a release, K10)
| Tool | Purpose | Version | Licence | Status |
|---|---|---|---|---|
| Composer | Package manager | 2.11.2 | MIT | approved, in use |
| PHPUnit | Tests | 12.5 | BSD-3-Clause | approved, in use |
| PHPStan | Static analysis | 2.x | MIT | approved, in use |

## Decisions (user, 2026-11-22)
1. **No JavaScript build step**: plain JavaScript modules loaded by the browser; libraries kept as plain files in `public/assets/vendor/<name>/`, each with its licence and a `SOURCE.md` (origin, version, checksum, changes, network check). No Node or npm needed. Vulnerabilities are checked against OSV by version.
2. **PHPMailer allowed** (LGPL-2.1), as a server-side exception.
3. **No push library any more** (A246, 2026-12-23): web-push and its 15 helper packages, allowed reluctantly in 2026-11, are replaced by our own sender on PHP's openssl and curl (`src/Infra/Notify/`: PushKeys, PushEncryption, VapidTicket, WebPushSender). SortableJS is replaced by `public/assets/js/drag-and-drop/drag-cards.js`.
4. **GarboChess is the engine** (A47); Stockfish only through the how-to, not shipped.
