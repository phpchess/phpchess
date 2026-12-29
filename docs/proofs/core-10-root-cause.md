# Root cause: Host header poisoning (Core-10)

Date: 2026-12-29. Reported privately by Ugur Celik (ucsurf), with thanks (CONTRIBUTORS.md). Fixed in commit 53c9441 (A249). This note says why the flaw was there, why nothing caught it, and what stops the same kind of flaw from coming back (A251).

## What was wrong

- `Request::baseUrl()` built the site's address from the request's Host header. Any visitor can send any Host header.
- The links in emails (password reset, email verification), invitations, PGN Site tags and calendar files used that address.
- The Kernel also stored any visitor's address as `site.base_url` on every page request, and the background jobs (move emails, pushes, the admin summary) used the stored value.
- So a forged Host on the "forgot password" form could mail a real reset link pointing at another domain. If the member clicked it, the reset token went to that domain.

## How long it was there

From Core-3 (2026-11-22, the application core and installer) until the fix on 2026-12-29. We know of no use of it.

## Why it was built that way

The installer and the site were meant to need no skills (A17): nobody should have to type the site's address. Reading it from the request looked like the friendly way to do that. The address is right for the visitor's own page, but a link that is mailed to someone else needs an address that a visitor cannot choose.

## Why nothing caught it

1. **No contract named the request as untrusted input.** K5 (SQL) and K6 (escaping) protect the database and the page from form values. Nothing said that headers, the Host header included, are input too, or which values a link may be built from.
2. **No check looked for it.** The CI checks look for unsafe SQL, unescaped output and outside URLs. None looked at where a link's address comes from.
3. **The tests checked that links work, not that a forged Host is refused.** A test with a normal Host passes either way.
4. **The foundation security review (2026-11-23) could not see it.** The ZAP quick scan only reads the site's answers; the poisoned link is in an email, which a scanner never sees. The ASVS table had no line for "headers are input" or "where does each value in an outgoing link come from".
5. **No review question asked it.** The definition of done asked for readable code, tests and checks, but not for the question: "who controls each value that leaves the server (links, emails, redirects)?"

## What changes (A251)

1. **Contract K16** in ARCHITECTURE.md: everything the browser sends is untrusted, headers included. Only `Request.php` reads the raw request; links that leave the page use `SiteAddress`; no Host or proxy header is trusted.
2. **`tools/check-trusted-input.php`**, in CI and the definition of done. It fails when code reads the raw request outside `Request.php`, uses the request's own address outside the installer and the admin's own visit, uses the request's Host, or reads a Host or proxy header.
3. **A review question in the definition of done** (BUILD_PLAN.md): for every new value that leaves the server, say where it comes from and who can change it.
4. **A security sweep, Code-4**, before Release-1: every place a visitor's data enters (headers, cookies, redirect targets, file names and uploads, the IP address behind proxies, the install and update screens, email and push text) is read against K16, with the ASVS level 2 table brought up to date. Each finding gets its own work id; a real flaw is fixed at once, as this one was.
