# ********************************************
# * BROWSER: PAGES THE JOURNEYS DRIVE        *
# ********************************************
#
# Used by run.py and every journey. Two parts:
#
# FirefoxBidi   the only part that speaks to a browser. It offers a few
#               plain steps (open a tab, go to an address, run a line of
#               JavaScript, tap an element, type, screenshot, errors). A
#               backend for another browser (Safari through WebDriver
#               classic) offers the same steps and nothing else changes.
# Page          what a journey uses: go("/login"), fill(...), tap(...),
#               wait_for_text(...), each step written as a person does it.
#
# Each Page lives in its own "user context": its own cookies and storage,
# like a separate browser. Two players in one game are two Pages.
#
# The one rule: a step either works or raises JourneyFailed with a sentence
# saying what was expected; it never carries on silently.

import base64
import json
import time

from bidi_connection import BidiError
from firefox import Firefox


# The one browser message that is not counted as an error. A game page
# reloads itself when the game changes; when the reload cuts off the tab
# icon while it loads through the site's service worker, Firefox reports
# that load as failed. Nobody waits for that icon any more, and the site
# can't prevent it (tried 2026-12-28: catching the failure in the worker
# did not stop the message).
IGNORED_MESSAGE = {
    "start": "/assets/icons/icon-192.png",
    "end": "A ServiceWorker intercepted the request and encountered an unexpected error.",
}


class JourneyFailed(Exception):
    """A step of a journey did not do what was expected."""


class JourneySkipped(Exception):
    """The journey can't run on this site as it is set up (a switch is off); not a failure."""


# ********************************************
# * BROWSER: FIREFOX OVER WEBDRIVER BIDI     *
# ********************************************

class FirefoxBidi:
    """One Firefox; each tab is a separate, clean browser (own cookies)."""

    def __init__(self, headless=True):
        self.firefox = Firefox(headless=headless)   # starts and stops the Firefox process
        self.connection = None                      # the BiDi connection, once started
        self.errors_by_tab = {}                     # tab id -> list of error sentences seen in that tab
        self.user_context_of_tab = {}               # tab id -> its user context, removed with the tab

    def start(self):
        """Starts Firefox and listens for errors, dialogs and failed requests in every tab."""
        self.connection = self.firefox.start()
        self.connection.send_command("session.subscribe", {"events": [
            "log.entryAdded",
            "network.responseCompleted",
            "browsingContext.userPromptOpened",
        ]})
        self.connection.on_event("log.entryAdded", self._note_console_entry)
        self.connection.on_event("network.responseCompleted", self._note_server_error)
        self.connection.on_event("browsingContext.userPromptOpened", self._answer_dialog)

    def stop(self):
        """Closes Firefox and deletes its profile. Never raises."""
        self.firefox.stop()

    # ********************************************
    # * BROWSER: TABS                            *
    # ********************************************

    def open_tab(self, width, height):
        """Opens a tab in a new, empty user context with the given screen size; returns the tab id."""
        user_context = self.connection.send_command("browser.createUserContext")["userContext"]
        tab = self.connection.send_command("browsingContext.create", {"type": "tab", "userContext": user_context})["context"]
        self.connection.send_command("browsingContext.setViewport", {
            "context": tab,
            "viewport": {"width": width, "height": height},
        })
        self.errors_by_tab[tab] = []
        self.user_context_of_tab[tab] = user_context
        return tab

    def close_tab(self, tab):
        """Closes the tab and throws its cookies away."""
        try:
            self.connection.send_command("browsingContext.close", {"context": tab})
            self.connection.send_command("browser.removeUserContext", {"userContext": self.user_context_of_tab.pop(tab)})
        except (BidiError, KeyError):
            pass

    def cookies_of(self, tab):
        """Returns the tab's cookies (its own user context), so another tab can be given the same login."""
        return self.connection.send_command("storage.getCookies", {
            "partition": {"type": "storageKey", "userContext": self.user_context_of_tab[tab]},
        })["cookies"]

    def add_cookies(self, tab, cookies):
        """Puts cookies read with cookies_of into the tab's user context."""
        for cookie in cookies:
            new_cookie = {"name": cookie["name"], "value": cookie["value"], "domain": cookie["domain"]}
            for field in ("path", "httpOnly", "secure", "sameSite", "expiry"):
                if field in cookie:
                    new_cookie[field] = cookie[field]
            self.connection.send_command("storage.setCookie", {
                "cookie": new_cookie,
                "partition": {"type": "storageKey", "userContext": self.user_context_of_tab[tab]},
            })

    # ********************************************
    # * BROWSER: GO, RUN, TAP, TYPE, PICTURE     *
    # ********************************************

    def go(self, tab, url):
        """Opens the address and waits until the page has loaded."""
        self.connection.send_command("browsingContext.navigate", {"context": tab, "url": url, "wait": "complete"})

    def run_script(self, tab, expression):
        """Runs a JavaScript expression in the page and returns its value (anything JSON can carry)."""
        answer = self.connection.send_command("script.evaluate", {
            "expression": f"Promise.resolve({expression}).then((value) => JSON.stringify(value ?? null))",
            "target": {"context": tab},
            "awaitPromise": True,
        })
        if answer.get("type") == "exception":
            raise JourneyFailed(f"Script failed in the page: {answer['exceptionDetails'].get('text')} ({expression})")
        return json.loads(answer["result"]["value"])

    def tap(self, tab, css, index, pointer):
        """Scrolls the element into view and taps it: a real press and release with a finger or the mouse."""
        nodes = self.connection.send_command("browsingContext.locateNodes", {
            "context": tab,
            "locator": {"type": "css", "value": css},
        })["nodes"]
        if len(nodes) <= index:
            raise JourneyFailed(f"Nothing to tap: no element {css!r} on the page")
        element = {"sharedId": nodes[index]["sharedId"]}
        self.connection.send_command("script.callFunction", {
            "functionDeclaration": "(element) => element.scrollIntoView({block: 'center', inline: 'center', behavior: 'instant'})",
            "arguments": [element],
            "target": {"context": tab},
            "awaitPromise": False,
        })
        self.connection.send_command("input.performActions", {
            "context": tab,
            "actions": [{
                "type": "pointer",
                "id": pointer,
                "parameters": {"pointerType": pointer},
                "actions": [
                    {"type": "pointerMove", "x": 0, "y": 0, "origin": {"type": "element", "element": element}},
                    {"type": "pointerDown", "button": 0},
                    {"type": "pause", "duration": 50},
                    {"type": "pointerUp", "button": 0},
                ],
            }],
        })
        self.connection.send_command("input.releaseActions", {"context": tab})

    def type_keys(self, tab, text):
        """Types the text into whatever has the focus, one key at a time."""
        key_actions = []
        for character in text:
            key_actions.append({"type": "keyDown", "value": character})
            key_actions.append({"type": "keyUp", "value": character})
        self.connection.send_command("input.performActions", {
            "context": tab,
            "actions": [{"type": "key", "id": "keyboard", "actions": key_actions}],
        })
        self.connection.send_command("input.releaseActions", {"context": tab})

    def screenshot(self, tab):
        """Returns a PNG picture of what the tab shows."""
        answer = self.connection.send_command("browsingContext.captureScreenshot", {"context": tab})
        return base64.b64decode(answer["data"])

    def take_errors(self, tab):
        """Returns the errors seen in the tab since the last call, and forgets them."""
        errors = self.errors_by_tab.get(tab, [])
        self.errors_by_tab[tab] = []
        return errors

    # ********************************************
    # * BROWSER: WHAT THE TABS REPORT            *
    # ********************************************

    def _note_console_entry(self, params):
        """Keeps every console error and every uncaught JavaScript error, except the one in IGNORED_MESSAGE."""
        if params.get("level") != "error":
            return
        text = params.get("text") or ""
        if IGNORED_MESSAGE["start"] in text and IGNORED_MESSAGE["end"] in text:
            return
        tab = params.get("source", {}).get("context")
        if tab in self.errors_by_tab:
            self.errors_by_tab[tab].append(f"JavaScript: {params.get('text')}")

    def _note_server_error(self, params):
        """Keeps every answer from the server with status 500 or higher."""
        status = params.get("response", {}).get("status", 0)
        tab = params.get("context")
        if status >= 500 and tab in self.errors_by_tab:
            self.errors_by_tab[tab].append(f"Server error {status}: {params.get('request', {}).get('url')}")

    def _answer_dialog(self, params):
        """A browser dialog (alert, confirm) would block the page: note it and answer yes."""
        tab = params.get("context")
        if tab in self.errors_by_tab:
            self.errors_by_tab[tab].append(f"Browser dialog ({params.get('type')}): {params.get('message')}")
        self.connection.send_command("browsingContext.handleUserPrompt", {"context": tab, "accept": True})


# ********************************************
# * BROWSER: ONE PAGE A JOURNEY DRIVES       *
# ********************************************

class Page:
    """One tab as one person sees it: a phone or a desktop, logged in or not."""

    def __init__(self, backend, site_url, width, height, pointer):
        self.backend = backend                # FirefoxBidi (or another backend with the same steps)
        self.site_url = site_url.rstrip("/")  # the site under test, without a trailing slash
        self.pointer = pointer                # "touch" on a phone, "mouse" on a desktop
        self.tab = backend.open_tab(width, height)

    def close(self):
        """Closes the tab and its cookies."""
        self.backend.close_tab(self.tab)

    def cookies(self):
        """Returns this page's cookies (for example its login)."""
        return self.backend.cookies_of(self.tab)

    def add_cookies(self, cookies):
        """Gives this page cookies read from another page."""
        self.backend.add_cookies(self.tab, cookies)

    # ********************************************
    # * BROWSER: MOVING AROUND THE SITE          *
    # ********************************************

    def go(self, path):
        """Opens a page of the site ("/play") and fails on a server error."""
        self.backend.go(self.tab, self.site_url + path)
        self.expect_no_server_error_page()

    def go_if_there(self, path):
        """Opens a page of the site; returns False instead of failing when the site has no such page (a switch is off)."""
        self.backend.go(self.tab, self.site_url + path)
        return self.count(".site-footer") > 0

    def path(self):
        """Returns the address of the current page without the site part, e.g. "/games/12"."""
        url = self.backend.run_script(self.tab, "location.href")
        return url[len(self.site_url):] if url.startswith(self.site_url) else url

    def tap(self, css, index=0):
        """Taps an element (a button, a link, a square) and does not wait for anything."""
        self.backend.tap(self.tab, css, index, self.pointer)

    def tap_and_wait_for_page(self, css, index=0, seconds=15):
        """Taps an element that loads another page (a link, a form button without a pop-up) and waits until that page has loaded."""
        self._mark_current_page()
        self.tap(css, index)
        self._wait_for_new_page(seconds)

    def submit(self, button_css, seconds=15):
        """
        Taps a form's button and waits for the page it leads to. When the site
        asks "are you sure?" in its own pop-up first, answers yes.
        """
        self._mark_current_page()
        self.tap(button_css)
        self.wait_until(
            "window.playTestOldPage !== true || document.querySelector('#confirm-pop-up[open]') !== null",
            seconds, f"the page after {button_css!r}",
        )
        if self.count("#confirm-pop-up[open]") > 0:
            self.tap('#confirm-pop-up button[value="yes"]')
        self._wait_for_new_page(seconds)

    # ********************************************
    # * BROWSER: FILLING IN FORMS                *
    # ********************************************

    def fill(self, css, text):
        """Taps a text field, clears it and types the text, as a person does."""
        self.tap(css)
        self.backend.run_script(self.tab, f"document.querySelector({json.dumps(css)}).select()")
        self.backend.type_keys(self.tab, text)

    def choose(self, css, value):
        """Picks an option in a drop-down list by its value."""
        found = self.backend.run_script(self.tab, f"""(() => {{
            const list = document.querySelector({json.dumps(css)});
            if (list === null || ![...list.options].some((option) => option.value === {json.dumps(value)})) return false;
            list.value = {json.dumps(value)};
            list.dispatchEvent(new Event('change', {{bubbles: true}}));
            return true;
        }})()""")
        if not found:
            raise JourneyFailed(f"No option {value!r} in {css!r}")

    # ********************************************
    # * BROWSER: READING AND WAITING             *
    # ********************************************

    def text(self, css="body"):
        """Returns the visible text of the first element that matches, or "" when there is none."""
        return self.backend.run_script(self.tab, f"document.querySelector({json.dumps(css)})?.innerText ?? ''")

    def count(self, css):
        """Returns how many elements match."""
        return self.backend.run_script(self.tab, f"document.querySelectorAll({json.dumps(css)}).length")

    def attribute(self, css, name):
        """Returns an attribute of the first element that matches, or None."""
        return self.backend.run_script(self.tab, f"document.querySelector({json.dumps(css)})?.getAttribute({json.dumps(name)}) ?? null")

    def run_script(self, expression):
        """Runs a JavaScript expression in the page and returns its value. Only for reading, never to act for the person."""
        return self.backend.run_script(self.tab, expression)

    def wait_for(self, css, seconds=10):
        """Waits until an element is on the page and visible."""
        self.wait_until(
            f"(() => {{ const element = document.querySelector({json.dumps(css)}); "
            "return element !== null && element.getClientRects().length > 0; })()",
            seconds, f"element {css!r} to show",
        )

    def wait_for_text(self, text, css="body", seconds=10):
        """Waits until the element's visible text contains the text."""
        self.wait_until(
            f"(document.querySelector({json.dumps(css)})?.innerText ?? '').includes({json.dumps(text)})",
            seconds, f"text {text!r} in {css!r}",
        )

    def wait_until(self, expression, seconds, what):
        """Asks the page again and again until the expression is true; fails after the given seconds."""
        deadline = time.monotonic() + seconds
        while True:
            try:
                if self.backend.run_script(self.tab, expression):
                    return
            except BidiError:
                pass  # the page is between two loads: ask again
            if time.monotonic() >= deadline:
                raise JourneyFailed(f"Waited {seconds} s for {what} on {self.path()}")
            time.sleep(0.2)

    def expect_text(self, text, css="body"):
        """Fails at once unless the element's visible text contains the text."""
        if text not in self.text(css):
            raise JourneyFailed(f"Expected {text!r} in {css!r} on {self.path()}")

    def expect_no_server_error_page(self):
        """
        Fails on the site's error page or the server's own error answer. Both
        are pages without the site's footer, which every normal page has.
        A page that reloads itself (a game) can be caught half-drawn, so the
        footer gets a few seconds to show before the page counts as an error.
        """
        deadline = time.monotonic() + 5
        while time.monotonic() < deadline:
            try:
                if self.count(".site-footer") > 0:
                    return
            except BidiError:
                pass  # the page was being replaced just then
            time.sleep(0.2)
        if self.count(".site-footer") == 0:
            title = self.backend.run_script(self.tab, "document.title")
            raise JourneyFailed(f"Error page at {self.path()}: {title!r}: {self.text()[:200]!r}")

    # ********************************************
    # * BROWSER: ERRORS AND PICTURES             *
    # ********************************************

    def take_errors(self):
        """Returns the JavaScript errors, server errors and browser dialogs seen since the last call."""
        return self.backend.take_errors(self.tab)

    def save_screenshot(self, file_path):
        """Saves a picture of what the page shows."""
        with open(file_path, "wb") as file:
            file.write(self.backend.screenshot(self.tab))

    # ********************************************
    # * BROWSER: PAGE-LOAD HELPERS               *
    # ********************************************

    def _mark_current_page(self):
        """Puts a mark on the current page; a newly loaded page does not have it."""
        self.backend.run_script(self.tab, "window.playTestOldPage = true")

    def _wait_for_new_page(self, seconds):
        """Waits until the marked page is gone and the new one has loaded."""
        self.wait_until(
            "window.playTestOldPage !== true && document.readyState === 'complete'",
            seconds, "the next page to load",
        )
        self.expect_no_server_error_page()
