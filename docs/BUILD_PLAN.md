# phpChess 6 — Build plan

The plan is a set of large chunks, grouped by area.
- **Work ids**: every chunk and every backlog item has one id, an area tag and a number, e.g. Play-3 or Tutor-10. Numbers follow the order of work within the area: finished items first, then planned chunks, then open backlog items. An id never changes; a new item takes the next free number in its area.
- **Areas**: Core (ground work, install, server), Login, Play, Engine (the computer opponent), Club (community, school classes), Look, Tour (tournaments), Lichess, Tutor, Admin, Code (readability, documentation), Lang (languages), Test, Release.
- **A chunk** is one distinct building block: it ends in software that works and is tested, and it stops for review before the next one starts.
- **What each chunk names**: its scope as feature ids from [FEATURES.md](FEATURES.md), the contracts it touches from [ARCHITECTURE.md](ARCHITECTURE.md#4-contracts-rules-every-part-keeps), and the tests that prove it.
- **Order**: a chunk starts only after the one before it is done. The one exception is Lichess-1, which can run alongside the tournaments. The Tutor chunks run before Tour-2 (A130): keeping club members matters more than tournaments.

**Definition of done, for every chunk:**
- its scope is built, and its tests and the automated checks pass;
- PHPStan reports no errors at max level;
- for every new value that leaves the server (a link, an email, a push, a redirect), the review says where it comes from and who can change it; nothing a visitor sends is trusted (K16, A251);
- every new or changed file meets the code conventions (ARCHITECTURE.md §11, contract K15): header comment, clear names and segments, method descriptions, plain code;
- `composer audit` and the JavaScript audit are clean;
- the feature status is flipped in FEATURES.md, in the same session;
- ARCHITECTURE.md is updated wherever the chunk changed the shape;
- the review is done and the user has approved it.

| Area | Chunk | Builds | Status |
|---|---|---|---|
| Core | Core-1 Definition | this plan, the functionality list, the architecture | done (2026-11-22) |
| | Core-2 Proofs | the library check, the engine proof, the development environment finished | done (2026-11-22) |
| | Core-3 Application core and install | kernel, router, database, migrations, installer, release zip, job runner | done (2026-11-22) |
| | Core-4 Identity, admin and look | accounts, roles, admin, feature switches, skins, languages (Appearance editor: backlog Look-7) | done |
| | Core-7 Updates | update check and automatic update of signed releases when online (A161) | planned |
| Login | Login-3 School login | login without a long password, and login through the school's own system (A169) | planned |
| Play | Play-1 Correspondence chess | rules, the move and game-end functions, challenges, board, ratings, notifications | done (2026-11-23) |
| | Play-2 Timed play | clock, lobby, polling transport, limits, measurements | done (2026-11-24, 5+3 games played on the local install) |
| | Play-3 Fixes and the strength test | Login-2, Tutor-1, Club-2, Core-5, Play-4, Play-5, Engine-2 (A59–A65) | done for review (2026-11-25): all checks pass |
| | Play-10 Board facts | material count, turn arrow, own side at the bottom on every board screen (A144) | built 2026-11-29, in review |
| Engine | Engine-1 Computer opponent | engine in the browser, selection layer, characters, calibration | done (2026-11-25, tuned to real players, A55–A58); reviewed and play-tested 2026-11-25 |
| Club | Club-1 Community, school and API | messages, profiles, content, school mode, API v1, PWA and Web Push, archive (Docker moved to backlog, A40) | done (2026-11-23); Web Push phone test (A18) pending |
| Look | Look-1 UI overhaul | Look-2, Look-3, new Play page (A66–A73, A82–A86) | done (2026-11-26), reviewed by the user |
| | Look-5 Look and admin menu | UI review, skin and look configurator with school logo upload (Look-7, UI-02), admin menu redesign (A168), page title in the header without back buttons (A184) | planned |
| Tour | Tour-1 Tournament core | model, Round Robin, Swiss, knockout, League with drag-and-drop, tie-breaks (A97–A110) | built (2026-11-26); all checks pass, review pending |
| | Tour-2 Special formats | Team vs Team, Arena, voting, class tournaments | planned |
| Lichess | Lichess-1 Lichess | puzzles, study games, Lichess TV, content scanner (A74–A88; login dropped, A77) | done (2026-11-26, reviewed) |
| Tutor | Tutor-2 Study board | PGN with variations, annotation symbols and drawings (A121, A131–A136) | done 2026-11-27, reviewed |
| | Tutor-3 Game review and commentary | analysis of any own game on request, positive commentary from proven detectors (A122, A126, A137–A143) | built 2026-11-29, in review |
| | Tutor-4 Deeper analysis | lines, depth by device, evaluation bar and graph, comments on most moves, pressure, review from swings (A150–A157) | built 2026-11-29, in review |
| | Tutor-5 Review screen and tutors | Review on its own screen with the shared replay, tighter moments, Look deeper, the four tutors, the evaluation bar as a thermometer (A145–A149, Tutor-7, A178–A183) | built 2026-11-30, waiting for review |
| | Tutor-9 Ladder | 20 chapters, 0 to 2000, map, lessons, puzzles, final game, progress (A123, A185–A190) | built 2026-11-30, waiting for review |
| | Tutor-10 Tutor games | the teaching game: tutor plays to teach on the chapter's theme, live STOP panel, ends with the review (A188, A197–A204) | built 2026-12-10, waiting for review |
| | Tutor-11 Teacher and lesson games | teacher role for classes and 1:1, lesson games with annotation by both sides, logged chat (A124, A125) | planned |
| | Tutor-12 Ladder content | the lessons, chapter by chapter (A123) | planned |
| Admin | Admin-1 Admin work list | the technical admin's workflow: safety and updates, backups, errors, guide and manual, messages, performance and archive, bug reports (A160, A165-A167, A170-A177) | done 2026-11-30, reviewed |
| | Admin-2 Support and bug reports | links from the admin area to the support place; where it lives is open (A159) | planned |
| Release | Release-1 Pre-release fixes | chosen backlog items, end-to-end test Test-2 | planned |
| | Release-2 Four reviews | security, functionality, performance, readability; one session each, each approved (A162) | planned |
| | Release-3 Demo site | static click-through demo, no database or server, on the-other-way.de and GitHub (A163) | planned |

Release 6.0 is every chunk above (A127, A158), plus a check on a real shared host before release.

**Order to release (A158)**: Web Push phone test (A18) -> review pass of the built chunks -> Tutor-5 -> Tutor-9 -> Tutor-10 -> Tutor-11 -> Tutor-12 -> Tour-2 -> Admin-1 -> Admin-2 -> Core-7 -> Look-5 -> Login-3 -> Release-1 -> Release-2 -> Release-3 -> shared-host check.

---

## Core-1 Definition
- **Scope**: FEATURES.md, ARCHITECTURE.md, BUILD_PLAN.md and DECISIONS.md in `docs/`.
- **Contracts**: defines K1–K15.
- **Done**: the user has reviewed the four documents, and every 4.4 concept in the analysis §11.5 is either a feature id or a recorded drop.

## Core-2 Proofs
- **Scope**:
  - **Library check (A16)**, giving a library table with licence, version, audit result and "no network calls" checked. It covers cm-chessboard, chess.js, the drag-and-drop library, Stockfish.js and PHPMailer.
  - **Engine proof**: Stockfish.js (single thread) in a Web Worker returns several candidate moves at a fixed node budget, on a desktop and on a slow phone, with timings written down.
  - **Development environment finished**:
    - MariaDB strict mode and the local database (LOCAL_SETUP.md §4; named `phpchess` and `phpchess_support` since A22);
    - development mail goes to a log file, not to a mail catcher (decided 2026-11-22; built with the mailer in Core-4);
    - JavaScript without a build step (decided 2026-11-22, LIBRARIES.md);
    - a CI workflow on GitHub running the tests, PHPStan and the audits.
- **Contracts**: K9 and K10, prepared.
- **Done**: the library table is complete, with no blockers; the engine proof is measured; CI is green on the current skeleton.

## Core-3 Application core and install
- **Scope**: INS-01 to INS-08, INS-10, API-01 (skeleton), API-04.
  - **Application core**: the kernel, router, request and response objects, the security headers, the session and CSRF.
  - **Database**: the repository base class on PDO, the migration runner and the core migrations (System module).
  - **Install**: the installer with pre-flight checks and the protection self-test, and the root and per-folder `.htaccess` files.
  - **Background work**: the job runner and the rate limiter.
  - **Packaging**: the release zip build in CI, with an install test into a web root and into a subfolder.
- **Contracts**: K5, K7, K9, K10, K11, K13.
- **Tests**:
  - routing and method refusal;
  - CSRF;
  - migrations run, interrupted and resumed, on a database holding other tables;
  - the installer, start to finish, with a refusal when protection fails;
  - the job runner lock;
  - the CI checks for K5, K9 and K10.
- **Done**: a release zip installs into a subfolder of the local XAMPP by following the installer alone, with no command line.
- **Result (2026-11-22)**: done. The release zip installed into `htdocs/pc6sub/phpchess` in a normal browser, with the database found by the installer (A23); the installer then removed itself. The installer also creates the database when allowed and deletes its own files (A23). A first `users` table (migration 0002) lets it create the admin; Core-4 extends it. The CI install test (`release.yml`) runs on the first push.

## Core-4 Identity, admin and look
- **Scope**: ID-01 to ID-09, ID-13, SCH-01, UI-01, UI-03, UI-04, UI-06, UI-07, UI-09, ADM-01 to ADM-03. UI-02 (the skin editor) moved to the backlog (A25, Look-7); the skin format is built ready for it.
  - **Accounts**: registration, approval, verification, login, remember-me, reset, account states and roles.
  - **Admin**: re-authentication, the user administration, settings and mail, the feature switches page and the audit log.
  - **Look**: mobile-first layout (A18), the drag-and-drop base used by later chunks, the default skin (in the editor-ready format of A25), the responsive layout with dark mode, accessibility, the language files, and the reuse of the 4.4 English strings.
- **Contracts**: K6, K8, K13, K14.
- **Tests**:
  - each account flow, including the abuse cases: wrong token, expired token, reuse, throttling;
  - each role against each admin page;
  - each feature switch, refused when off;
  - the escaping check.
- **Done**: an OWASP ASVS level 2 review of the foundation (Core-3 and Core-4) and a ZAP scan, with no open Critical or High findings.
- **Result (2026-11-23)**: done. 112 tests, all checks green. ZAP 2.17.0 found no Critical, High or Medium issues; the two Low ones are fixed. ASVS level 2 review in [proofs/security-review-foundation.md](proofs/security-review-foundation.md); one open point moved to backlog Login-1 (common-password list). SortableJS vendored for the drag-and-drop base.

## Play-1 Correspondence chess
- **Scope**: G-01 to G-11, G-13, G-20 to G-22, N-01, N-02, ID-12, R-01 to R-05, API-02, ADM-04.
  - **Rules and game logic**: the Rules module, the move function and the game-end function.
  - **Play**: one game model for every pace (A19), one-tap start, invites by link or QR code, rematch, challenges (open and direct), custom start positions, days-per-move clocks, vacation, offers, resignation and abort.
  - **Presence and delivery**: live moves while both players are there, in-app notices otherwise, a move email when offline.
  - **On the page**: the board, move notifications, the archive, the viewer, PGN export and watching games.
  - **Ratings**: Elo per speed with history, and the rating list.
  - **Admin**: adjudication and FEN game setup.
- **Contracts**: K1, K2, K3, K4, K12, K14.
- **Tests**:
  - the rules suite: perft counts and the positions for each ending;
  - every way a game ends in the analysis §12.1 goes through `end()` exactly once;
  - double submit and concurrent moves;
  - an open challenge can't be accepted twice;
  - a rating is never applied twice;
  - the outsider tests: S24 (resigning someone else's game) is impossible.
- **Done**: two users play a full correspondence game to each kind of ending, on the local install; ratings and history are correct.

## Club-1 Community, school and API
- **Scope**: C-01 to C-10, G-12, N-03, N-04, SCH-02 to SCH-07, ID-10, ID-11, API-01 (complete), UI-05, UI-08, ADM-05, ADM-07. (INS-09 Docker left the chunk: A40, backlog Core-9.)
  - **Community**: profiles, avatars and uploads, buddies, messages, the word filter, content and who's online.
  - **School mode**: classes, bulk student accounts, login cards (A41), class limits, teacher views. Retention by performance, not age: a daily speed check and an archive file the admin keeps (A42, A43).
  - **Start page**: the dashboard; notices leave the player's view (A44).
  - **Users' own data**: export and deletion.
  - **Clients**: API v1 with tokens; the PWA with offline viewing; Web Push to iPhone, Android and desktop, with quiet hours.
  - **Decision point (A18)**: Web Push tested on a real iPhone and an Android phone. If it isn't good enough, a native app becomes its own chunk.
- **Contracts**: K6, K8, K9, K14.
- **Tests**:
  - every school switch;
  - a student can't reach anyone outside the class when limited;
  - upload validation;
  - the API token life cycle;
  - an export contains all of the user's data, and deletion removes it;
  - with the push switch off, the server makes no outgoing connection.
- **Done**: a school scenario (a teacher, a class of 25 students, messaging off) runs end to end; the security review is repeated.
- **Status (2026-11-23)**: built and tested (tests/Community, tests/School, tests/Clients, tests/Identity/OwnDataTest, tests/Infra/ArchiveTest; the scenario is SchoolTest::testASchoolScenarioWithAClassOf25AndMessagingOff). Open: the Web Push test on a real iPhone and Android phone (A18).

## Play-2 Timed play
- **Scope**: G-14 to G-18, G-23, API-03.
  - **Clock**: base plus increment, flag fall, lag compensation.
  - **Changing pace**: a game switches between live and correspondence when both players agree.
  - **Lobby**: game offers, abort when no first move is made, disconnects, premoves.
  - **Transport**: the short-poll client.
  - **Limits**: the minimum time control and the maximum number of live games.
  - **Measurements**: move delivery time, the cost per poll, a load test, and the shared-host estimate.
- **Contracts**: K2, K3, K12.
- **Tests**:
  - clock arithmetic and lag compensation;
  - a flag decided inside the move lock;
  - the load test results written down.
- **Done**: 5+3 games on the local install, with no time lost to polling; measurements and the estimate are recorded.

## Engine-1 Computer opponent
- **Scope**: CP-01 to CP-07.
  - **Engine**: the engine Worker and its interface.
  - **Choosing moves**: the selection layer and the characters.
  - **Games**: computer games are stored, unrated.
  - **Admin**: the engine page.
  - **Calibration**: the ladder, with its anchors and number of games fixed before it runs.
  - **Cleanup**: remove the temporary engine proof page `public/proof/` (from Core-2).
- **Contracts**: K1 (the computer's moves go through the server like any other), K9.
- **Tests**:
  - the selection layer with fixed engine outputs;
  - the same move choice on every device at the same budget;
  - the calibration run.
- **Done**: the calibration result lands in the target band (about 600 and below), its confidence range is published, and no random blunders are seen in the sample games.
- **Changed during the chunk (2026-11-25)**: the players are tuned against real players of each rating (Lichess profile, A55) instead of an Elo range; results in `docs/proofs/engine-1-human-profile.md`. The "no random blunders" proof is dropped (user): human-like giveaways are now intended (A56), and A57–A58 replace random blunders with noise, blind spots and threat blindness. Check run of the final adjustment: backlog Engine-4.

## Play-3 Fixes and the strength test
- **Scope**: backlog Login-2, Tutor-1, Club-2 (plus no chat in games against the computer), Core-5, Play-4, Play-5, Engine-2; decisions A59–A65.
  - **Tutor-1 strength test** (A59, A60): 10 adaptive Lichess puzzles (CC0), pop-up on first login, offered next to the rating until the strength is known.
  - **Club-2**: review of Club-1; chat closed on finished and computer games, no colour reset after posting (A61).
  - **Login-2** admin login without "register"; **Core-5** service worker cache name from the release (A62).
  - **Play-4** site-wide poll with challenge pop-up (A63); **Play-5** no flicker in live games (A64); **Engine-2** computer move delay (A65).
- **Tests**: puzzle selection and band result; chat refused on finished/computer games; cache name changes with the version; site-wide poll answer; a poll with news but no move leaves the board alone; delay settings.
- **Done**: as every chunk (tests, PHPStan max, composer audit, header check), each run with the user's go.
- **Status (2026-11-25)**: built, committed locally. Club-1 review: docs/proofs/club-2-review.md (teacher takeover fixed; Club-6, Club-7 to the backlog). Push for direct challenges already comes from the notices (Club-1). A new pace still reloads the game page once (clocks change). Checks 2026-11-25: PHPUnit 295 tests OK, Node 48 OK, PHPStan max OK, composer audit OK, header/SQL/escaping/URL checks OK; load test: /news 2.5 ms median (docs/proofs/play-2-load-test.md). Open: the user's review on the local site.

## Play-10 Board facts (2026-11-29, A144)
- Every board screen (game page, shared replay, Lichess TV, study board) shows each side's material difference (+N/−N) by the names and an arrow in the theme colour for the side to move (left of the clock for White, right for Black).
- The player's own colour is at the bottom: game page (already), own imported games, and study, analysis and review boards when the owner played Black.
- Files: `public/assets/js/board/position-facts.js`, `templates/partials/board_names.php`.

## Look-1 UI overhaul
- **Scope**: backlog Look-2, Look-3 and a new Play page; decisions A66–A73, A82, A83.
  - **Look** (A66, A72): one design system, button-centred, full width on every device, portrait phone first; bottom tab bar on phones (A68).
  - **Icons** (A67): inline SVG from a PHP helper, coloured by the theme.
  - **Play page** (A69, A70): "New game" pop-up (opponent, time, strength range, colour, all buttons); boxes for open challenges, received challenges, running games, admin messages, statistics later; live refresh through the site-wide poll.
  - **Admin** (A71): full width, grouped side menu, sticky table headers, switch buttons.
  - **Login** (A73): empty slot for the optional Lichess button of Lichess-1.
- **Tests**: icon helper output and escaping; new-game choices map to the right challenge or computer game; poll answer carries the Play page boxes; every page renders with the new layout; no external URLs (K9).
- **Done**: as every chunk (tests, PHPStan max, composer audit, header check), each run with the user's go.
- **Status (2026-11-26)**: built, committed locally. Checks 2026-11-26: PHPUnit 305 OK (with -d extension=gd -d file_uploads=1, about 4 min), Node OK, PHPStan max OK, composer audit OK, header/SQL/escaping/URL checks OK. Icons: templates/partials/icon.php (an icon partial instead of a helper class, so the escaping check K6 needs no change). Play page: tiles open the new game pop-up (POST /play/start); boxes swap in from GET /play/boxes when /play/news reports a new boxes_version (the Play page keeps its own poll every 3 s). Text size and pop-up (A82), strength choices (A83). The rarer challenges (one player, invite link, start position) moved to GET /play/challenge. Tests: tests/Play/NewPlayPageTest.php, tests/Look/DesignSystemTest.php. Open: checks with the user's go; a look on phone, tablet and laptop on the local site.

## Tour-1 Tournament core
- **Scope**: T-01 to T-08, ADM-06.
  - **Model**: one tournament model with organisers.
  - **Formats**: Round Robin, Swiss, knockout, and League with divisions, promotion and relegation, plus a drag-and-drop interface.
  - **Results**: tie-breaks, standings, crosstables and PGN export.
  - **Rounds**: scheduled by the job runner, with forfeit rules.
- **Contracts**: K3 (tournament results come from games), K4, K14.
- **Tests**:
  - pairing tables for each format, including odd player counts;
  - Swiss checked against published examples;
  - tie-break values;
  - a round closing with unfinished games under each forfeit rule;
  - drag-and-drop changes saved and checked on the server.
- **Done**: one tournament of each format runs to the end on the local install with real games.
- **Result (2026-11-26)**: built; all checks pass (448 tests, PHPStan max, composer audit, header/SQL/escaping/URL checks); the review and the run on the local install are still to do.
  - Migration 12; module `src/Domain/Tournament` (Tournaments, TournamentRounds, TournamentDesk, LeagueDivisions, DutchPairing, BergerTables, KnockoutBracket, TieBreaks, TournamentResults); job `TournamentRoundJob`.
  - Pages: `/tournaments` (list, page with five views, PGN), `/tournaments/{id}/manage` (the organiser's desk), `/tournaments/{id}/league` (editor), `/admin/tournaments`.
  - Games::end() tells TournamentResults (K3); Games::correctResult() for corrections; Games::startForTournament() for guests (A109).
  - Tests: `tests/Tournament/` (pairing tables, Dutch, tie-breaks, whole tournaments on the database).
  - Swiss: full FIDE Dutch 2026 (A112: completion by maximum matching, C5–C21, floats, topscorers); checked against bbpPairings reference cases: Dutch 2025 C5 and C9 exact, a 60-player final round 26 of 30 boards (the rest hinges on C8's exact measure), shown as incomplete.
- **Additions (2026-11-27, A113–A117)**: built, checks not run yet.
  - Rule options per tournament with the A110 defaults (A113); calendar with planned start, round days, break, rest weekdays and blocked dates, proposed from start and finish dates, a Calendar view and an .ics download (A114, A117); rounds wait for their planned time unless "early rounds" is on (A115).
  - "Find players" pop-up: query members by rating, place in the field, games, member since, activity, class and name; add all or ticked (A116).
  - Check-in for timed Swiss and tournament notices: starts in an hour, round paired, deadline in 24 hours (A117).
  - Migration 13; `TournamentCalendar`, `PlayerQuery`, `TournamentReminders`, `IcsCalendar`; tests `TournamentCalendarTest` and new cases in `TournamentFlowTest`.

## Tour-2 Special formats
- **Scope**: T-09 to T-13.
  - **Team vs Team**.
  - **Arena**, for timed play.
  - **Voting tournaments**: the server resolves the vote, with a stated tie rule; organisers, spectators and chat.
  - **Class tournaments** run by teachers.
  - Added 2026-11-27 (A118): manual board swap before a round starts (logged), FIDE TRF export, Arena as above.
- **Contracts**: K2 (a vote result is played through the move function), K3, K8.
- **Tests**:
  - vote resolution on time with nobody online;
  - ties;
  - team scoring;
  - Arena pairing and scoring.
- **Done**: one tournament of each format runs on the local install, followed by the release check on a real shared host.

## Lichess-1 Lichess
- **Scope**: L-01 to L-03.
- **Contracts**: K9, which is opened only by the "external content" switch; K8.
- **Tests**:
  - with the switch off, there are no outside requests at all;
  - the OAuth flow, including state and PKCE checks (dropped with L-02, A77);
  - the content scanner keeps poisoned PGN out (A81).
- **Done**: works with the switch on, is silent with it off, and the scanner passes security review.
- **Result (2026-11-26)**: built, checked and reviewed (closed by the user 2026-11-26). Login with Lichess was dropped (A77), no iframes (A75).
  - **Learn** in the main menu (`/learn`): puzzles, study themes, my own Lichess games, Lichess TV.
  - **Puzzles** (L-01): 3,334 bundled Lichess puzzles (CC0, `src/Domain/Puzzles/puzzle-set.csv`, built by `tools/build-puzzle-set.php`), 16 motifs × 5 levels, on our own board; no switch, works offline.
  - **Study games** (L-03): admins make themes and fill them from PGN uploads (offline) or Lichess (one game, or a player's newest up to 50); players import one game at a time into a private list (A88). Replay on our own board.
  - **Lichess TV** (L-01): our server asks lichess.org at most every 10 s per channel; the browser asks only our server (CSP stays `'self'`).
  - **Content scanner** (A81): `ContentScanner` + strict `PgnReader`; rejected games go to the audit log.
  - **Safety of the door**: `LichessClient` refuses unless the switch is on; https://lichess.org only, no redirects, one request at a time, 60 s rest after 429, 1 MB reply cap. The switch can only be turned on after "Test connection" passed (A80); it needs curl (ServerSupport).
  - Migration 10 (`study_themes`, `study_games`).
  - Tests: `tests/Lichess/` (ContentScanner, LichessClient with a fake transport, PuzzleSet, Learn pages).
  - **Review round (2026-11-26, A89–A92)**: word filter modes and a starter list (Club-3), PGN paste in and copy out, players' limits as admin settings (Lichess-2), plain-text comments kept (Lichess-3), the viewer reports a move it can't follow (Lichess-4), own games removed after 30 days unless kept (A92).
  - **Review round 2 (2026-11-26, A93–A96)**: the installer checks lichess.org and says so; Internet connection through a proxy with an encrypted login (SecretBox, config/secret.key); themes picked from Lichess sections and topics plus Openings and Famous games (migration 11); one Lichess page for admins (switch and content kinds) and players (live games, broadcasts, daily puzzle); study import. TV channel keys fixed after checking the live API.
  - **Replay overhaul (2026-11-26, Play-6, Play-7, Play-8, Play-9)**: one shared replay (`partials/replay.php`, `assets/js/learn/replay.js`) for study, own and broadcast games and Lichess TV: move table, seven controls (|<< << < = > >> >>|, < and > play backwards and forward), last move marked; TV gets the whole game and plays new moves spread over the 10 s until the next update. Also: the content scanner drops a long lichess.org Site address instead of the game.
  - **Not verified**: real requests to lichess.org (TV, game import, player import) were never sent; the first real check is the admin's "Test connection" on the test site.

## Tutor (planned; detailed scope at each chunk's Q&A)
- **Tutor-2 Study board**:
  - PGN with variations: store, edit, view, import and export.
  - Annotation symbols (!, ?, !!, ±) and drawings (arrows, circles, highlighted squares), kept in the PGN comment format that Lichess and ChessBase read.
  - It is the base for Tutor-3 to Tutor-11.
  - Built 2026-11-27 (A131–A136), feature TU-01: `Domain/Study` (MoveTree, StudyPgn, StudyScanner, Symbols, Drawings, StudyBoards), `Infra/Study/StudyBoardRepository`, `StudyBoardController`, `templates/study/`, `public/assets/js/study/study-board.js`.
  - Migration 14 (`study_boards`, `study_moves`): kind (study, review, ladder, lesson), visibility (private, class, public), and an author per move, ready for Tutor-3 to Tutor-11.
  - Tests: `tests/Study/StudyBoardTest.php` (tree, PGN round trip, poisoned PGN).
  - "Analysis challenge" and "Teaching request" game modes go to Tutor-11 (A136).
- **Tutor-3 Game review and commentary**:
  - The player asks for a review of their own finished game; nothing comments during play (A126).
  - A small set of proven, deterministic detectors: hanging piece, fork, pin, skewer, mate threat, material.
  - Positive commentary built from them (A122, A128).
  - Built 2026-11-29 (A137–A143), feature TU-02: Analysis first (engine pass in the browser, symbols and "also possible" notes), Review on top (about 5 moments, one per phase plus the biggest swing, episodes said once). `Domain/Review` (Detectors, AnalysisFacts, GameLine, ReviewMoments, Commentary, GameReviews), `Infra/Review/GameAnalysisRepository`, `ReviewController`, `templates/review/progress.php`, `public/assets/js/review/` (analysis.worker.js, detectors.js, review-page.js), icons `analysis` and `review` on the game page.
  - Migration 15 (`game_analyses`): facts per ply, resumable, the two board ids; done once per player and game.
  - Tests: `tests/Review/` (DetectorsTest on the shared fixture, ReviewTest, ReviewPagesTest), `tests/js/review-detectors.test.mjs` (same fixture).
  - **Not verified**: speed on a real phone (A141: first ten moves in 5–6 s at depth 3).
- **Tutor-4 Deeper analysis** (A150–A157, built 2026-11-29):
  - Worker: the engine's line after the best and the played move (`lineAfterMove`), a depth probe per device (`probeMilliseconds`, tiers 4/5/6), a second pass 2 plies deeper on the biggest swings and mates.
  - `Domain/Review`: `LineReading` (what a line wins or loses, delayed captures too), `MoveFacts` (develops, castles, open file, capture, recapture, check, attacks, defends, opens a line, no defender, leaves a piece; king-zone pressure; pieces under pressure), `AnalysisWriter` (a comment on most moves; no praise on a move losing a pawn or more; the balance in words). Review: turning points first (`ReviewMoments`), the closing mate always kept.
  - Evaluation bar and graph on analysis and review boards (`public/assets/js/board/evaluation.js`).
  - Analyses made before Tutor-4 are redone once, free of the daily limit (A147).
  - Tests: `tests/Review/AnalysisTest.php`, `tests/js/evaluation.test.mjs`.
  - **Not verified**: the probe and the time budget on a real phone.
- **Tutor-5 Review screen and tutors** (A178–A183, built 2026-11-30; waiting for review):
  - Review on its own screen, built on the shared replay (learn/replay.js), with a teacher panel and the moments as stops (A145).
  - Tighter moments (A146), Look deeper (A148), the four tutors (A149).
  - The evaluation bar becomes a narrow vertical thermometer beside the board, White at the bottom, showing each move's swing; it replaces the balance line (Tutor-7).
  - Also: the real-phone speed check still open for Tutor-3 and Tutor-4.
  - **As built**: `GET /games/{id}/review/screen` (ReviewController::screen, templates/review/screen.php, js/review/review-screen.js) on the shared replay with its seven controls and the evaluation bar; moments as stops; the tutor's face by mood (`Domain/Review/Tutor.php`, faces in assets/faces/computer/tutors); play buttons for the moment's lines and Look deeper (worker messages "positions" and "deeper"); warm mate texts (`Commentary::closingKeyFor`); tutor choice on the admin Lichess page and on "Me"; the bar shows each move's swing; balance words dropped from comments; progress bar counts the second pass and writing (Tutor-8).
  - **Not done**: the live game page keeps its own replay bar (A145's "one replay" for the game page is left for Tutor-5's review).
  - Tests: `tests/Review/TutorTest.php`, ReviewPagesTest (screen).
- **Tutor-9 Ladder**:
  - 20 chapters of 100 rating points each, from 0 to 2000.
  - Each chapter has 20 lessons, 100 puzzles (Lichess, CC0, by theme and rating), 10 tutor games and a final game against a computer player at the chapter's level.
  - Progress and unlocking (A123).
  - **As built (2026-11-30, A185–A190, TU-05)**: migration 17 (`ladder_puzzles`, `ladder_lessons`, `ladder_progress`). `Domain/Ladder`: `Ladder` (chapters, levels, puzzle bands and themes, `pickPuzzles`, `highestOpen`, `startChapter`), `ChapterProgress`, `LadderMap` (41 dots per chapter on a winding path), `LadderBook` (first fill from the bundled set and the sample lessons in `sample-lessons.pgn`, re-pick, own puzzles checked with our rules, lesson import, final opponent and result). `Infra/Ladder/LadderRepository`. `LadderController` (`/learn/ladder`, chapter, lessons, puzzles, final game) and `Admin/LadderAdminController` (`/admin/ladder`). Templates `learn/ladder*.php`, `admin/ladder.php`; `learn/puzzles.js` has a ladder mode (reports a solve without "Show me"). Switch `ladder` (on). Ladder lessons (kind `ladder`) are readable by every member.
  - **Second look (A191–A194)**: the map shows one chapter (41 dots, rows of 10, small dots with icons: tutor face, puzzle squares, queen), the list on the right has all 20 chapters; back and "Finished" on puzzles lead to the map. Chapters 1–6: pawn and king, bishop, knight, rook, queen, STOP. The piece trainer (`Domain/Ladder/PieceTrainer.php`, `templates/learn/ladder_trainer.php`, `js/learn/piece-trainer.js`) is a lesson type; migration 18 adds `ladder_lessons.trainer` and clears the first samples.
  - **Third look (A195)**: dots 1.5× with the squares filling the dot, line widths fixed in screen pixels; no puzzles in chapters 1–5, mate in 1 only in chapter 6 (migration 19); the final game counts against the chapter's own lessons and puzzles. One board size, `--board-size` in play.css, for every single-board page (`.board-standard`).
  - Tests: `tests/Ladder/LadderTest.php`, `tests/Ladder/LadderPagesTest.php`.
  - **Not done**: tutor games (built in Tutor-10); lesson content beyond chapter 1's three samples (Tutor-12); easier puzzles below 600 (Tutor-27). A lesson counts as done when opened. The final game's "no take-backs" relies on computer games having none today; nothing extra blocks hints.
- **Tutor-10 Tutor games** (A188, A197–A204, TU-06, migration 20): built 2026-12-10, waiting for review.
  - **Built**: `ladder_tutor_games` marks a game as a tutor game (unrated, no clock, the computer answers at once). The tutor plays from the strongest computer account but chooses its own moves in the browser: `tutor.worker.js` (depth by device tier, at most 5) with `tutor-chooser.js` (keeps the score level, every 4–6 moves a deliberate move on `Ladder::tutorThemes()`, checked with the review's detectors; gentle games 1–3 up to chapter 10). Tuning round (A205–A208): about 40 moves a game (trades preferred from move 25, deliberate moves every 2–3 from move 40); behind, it plays like the chapter's computer player (`LadderBook::chapterPlayer`), so an earned lead is kept, but takes blatant mistakes (depth 2); from move 60 draws within 1.5 pawns, endings the student leads are played out. `tools/tune-tutor.mjs` tries the numbers. `tutor-opponent.js` shows the STOP panel with the tutor's face, "See it from my side" (board turned, idea as an arrow), "You found …", and a blunder with "Try that move again" (`Games::takeBack`) or "Play on". A dot counts once its game is finished and its review written; the final game asks for 5. Chapters 1–6 start from kings and pawns plus the chapter's piece.
  - **Tests**: `tests/Ladder/TutorGamesPagesTest.php`, `LadderTest::testTheTutorGamesRules`, `tests/js/tutor-chooser.test.mjs`.
  - **Not done**: not seen in a browser or on a phone; the tutor's strength and the rhythm of deliberate moves are not tuned by playing; "avoid early trades" is only a tie-break in the opening.
- **Tutor-11 Teacher and lesson games**:
  - One teacher role with two scopes, class and 1:1 (A124).
  - Lesson games against a person or the computer, where both sides annotate.
  - Stronger students may teach lower-rated ones.
  - Text chat only: an admin can switch it off, and it is always logged (A125).
- **Tutor-12 Ladder content**: chapters 1–5 checked by hand first, the rest in parts.

## Admin-1 Admin work list (built 2026-11-30, migration 16; waiting for review)
- **For whom**: the main (technical) admin first (A165). Club and teacher admins come later (backlog Admin-6).
- **The work list**, by action type with counts, due dates and links:
  1. **Is the server safe**: the update check, applying updates (Core-7), and the unsafe-state warnings.
  2. **Backups**: when the last backup was made, plus a database backup the admin downloads from the console.
  3. **Errors**: where errors occur and what to do about each one (the plain-language action of Admin-3).
  4. **FAQ and good-practice guide.**
  5. **Admin manual**: how to run phpChess.
  6. **Playing**: whether the technical admin may also play. Default: no (A166).
  7. **Messages**: players and teachers can contact the admin; at most one summary email a day.
  8. **Performance**: whether to archive or to ask for more resources, and how players view their archived games (view only).
  9. **Bug reports** about phpChess itself (Admin-2).
- **Schedules and reminders (A167)**:
  - recurring tasks get due dates and can be ticked off, e.g. "news not updated for a week" or the weekly chat review;
  - reminders are switched on or off in their own panel;
  - an email or push summary goes out when items wait longer than 14 days (default; switchable).
- **As built (A170-A177)**: the admin start page is the work list (`Domain/Admin/WorkList.php`), by area with counts and links. Backup: `.sql.gz` written in PHP and streamed (`Domain/System/Backup.php`, `BackupFormat.php`), password asked again, nothing written to disk; restore reads our own format only and inserts with prepared statements, in one transaction, after checking the whole file. Restore self-test at install and on the Backups page. Errors: `storage/logs` grouped (`ErrorReport`, `ErrorAdvice`), "mark handled" and "ignore this kind". Messages: `/contact-admin`, admin inbox, one summary a day. Tasks per role (`admin_tasks`), teachers' `/tasks` page; reminder panel; tournament reminders (`TournamentReminderSource`), session slot (`SessionReminderSource`, filled by Tutor-11); `AdminSummaryJob` hourly (reminders once, messages daily, waiting summary weekly after 14 days). `Access::PLAYERS` keeps the technical admin from starting or joining games unless "may play" is on. Archived games, view only, at `/archived-games`. Update check (Core-7) and bug reports (Admin-2) have their slots only.
- **Tests**: `tests/Admin/BackupFormatTest.php`, `tests/Admin/WorkListTest.php`.
