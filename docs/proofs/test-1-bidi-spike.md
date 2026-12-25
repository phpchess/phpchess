# Test-1: WebDriver BiDi works on Firefox without a driver (2026-12-25)

**Question:** can plain Python (standard library only) drive Firefox over WebDriver BiDi, with no geckodriver and nothing installed?

**Setup:** Windows 11, Firefox 162, Python 3.13, the local test install at http://127.0.0.1/pc6sub/phpchess/ (XAMPP).

**Run:** `python tests/browser/spike.py` starts Firefox headless with a fresh temporary profile and remote debugging on 127.0.0.1:9222, opens a BiDi session over a hand-written WebSocket (`bidi_connection.py`), opens the site, reads the title, takes a screenshot and closes Firefox.

**Result:**

```
1. Firefox started, BiDi session open
2. Opened http://127.0.0.1/pc6sub/phpchess/
3. Page title: 'Welcome - phpChess'
4. Screenshot saved: build/browser-tests/spike.png
5. Firefox closed, profile deleted
```

**What came up:** the first attempt hung on the page load: XAMPP asked every request for a basic-auth login, and headless Firefox waited at its login prompt. The harness can now answer such a login over BiDi (`network.authRequired`, for the password-protected phpctest folder later); locally the XAMPP login was removed, keeping local-only access (A247).

## IONOS terms, read for phpctest (2026-12-25)

Read: ionos.de/terms-gtc/ (AGB, as of 12/2024) and ionos.com/terms-gtc/ (US entity). The hosting sections 9–10 of the German AGB were only available as a PDF that could not be read here: **check them by hand before phpctest**.

- Automated access, bots, browser tests and load tests: the terms say nothing about them. Denial-of-service attacks are banned.
- Load: webspace is for normal websites; scripts with high CPU or memory use are to be avoided, and excessive load can lead to suspension (sections 10.6 de / 8.16 com, unverified).
- No CPU, memory, process or connection limits in the terms; those come from the package specification (needed for the throttled local stress test).
- Cron jobs and long-running processes: not mentioned.

**Conclusion:** a short functional run with one browser on phpctest is normal website use. Load and stress tests stay local, as planned.
