# ********************************************
# * START AND STOP FIREFOX FOR THE TESTS     *
# ********************************************
#
# Used by spike.py and run.py. Starts Firefox with a fresh, empty profile in
# a temporary folder and with remote debugging switched on, listening on
# 127.0.0.1 only, then opens a WebDriver BiDi session over bidi_connection.py.
# No geckodriver: Firefox speaks BiDi itself.
#
# The one rule: whatever happens, stop() ends Firefox and deletes the
# temporary profile, so a run never leaves a browser or files behind.

import os
import shutil
import socket
import subprocess
import tempfile
import time

from bidi_connection import BidiConnection, BidiError


FIREFOX_PATH = os.environ.get("PHPCHESS_FIREFOX", r"C:\Program Files\Mozilla Firefox\firefox.exe")
DEFAULT_PORT = 9222

# Settings written into the fresh profile: no first-run pages, no updates,
# no reports, and no connections to outside services. The tests only talk
# to the local site.
PROFILE_SETTINGS = {
    "browser.shell.checkDefaultBrowser": False,
    "browser.startup.homepage_override.mstone": "ignore",
    "browser.aboutwelcome.enabled": False,
    "browser.newtabpage.enabled": False,
    "browser.startup.page": 0,
    "app.update.disabledForTesting": True,
    "app.normandy.enabled": False,
    "datareporting.policy.dataSubmissionEnabled": False,
    "datareporting.healthreport.uploadEnabled": False,
    "toolkit.telemetry.enabled": False,
    "toolkit.telemetry.reportingpolicy.firstRun": False,
    "extensions.update.enabled": False,
    "browser.discovery.enabled": False,
    "browser.safebrowsing.malware.enabled": False,
    "browser.safebrowsing.phishing.enabled": False,
    "browser.safebrowsing.downloads.enabled": False,
    "network.captive-portal-service.enabled": False,
    "network.connectivity-service.enabled": False,
    "browser.search.update": False,
    "services.settings.server": "http://127.0.0.1:1/",
    "remote.prefs.recommended": True,
    # Touch events, so a phone-sized page can be tapped with a finger as on a real phone.
    "dom.w3c_touch_events.enabled": 1,
}


SERVER_LOGIN_FILE = os.environ.get(
    "PHPCHESS_TEST_SERVER_LOGIN_FILE",
    os.path.join(os.path.expanduser("~"), "phpchess-test-server-login.txt"),
)


def read_server_login():
    """
    Returns (username, password) for a web server that asks for a login, or
    None. Taken from PHPCHESS_TEST_SERVER_USER and PHPCHESS_TEST_SERVER_PASSWORD,
    else from SERVER_LOGIN_FILE (first line the username, second the password).
    This login belongs to the machine, not to phpChess: it is never in the repository.
    """
    username = os.environ.get("PHPCHESS_TEST_SERVER_USER")
    password = os.environ.get("PHPCHESS_TEST_SERVER_PASSWORD")
    if username and password:
        return username, password
    if not os.path.exists(SERVER_LOGIN_FILE):
        return None
    with open(SERVER_LOGIN_FILE, encoding="utf-8") as file:
        lines = file.read().splitlines()
    if len(lines) < 2:
        return None
    return lines[0].strip(), lines[1]


class Firefox:
    """One running Firefox with one BiDi session."""

    def __init__(self, headless=True, port=DEFAULT_PORT):
        self.headless = headless    # no window unless the person wants to watch
        self.port = port            # remote debugging port, bound to 127.0.0.1
        self.process = None         # the firefox.exe process we started
        self.profile_folder = None  # the temporary profile, deleted in stop()
        self.connection = None      # the BidiConnection, once the session is open

    # ********************************************
    # * FIREFOX: START                           *
    # ********************************************

    def start(self):
        """Starts Firefox, waits for its BiDi port and opens a session. Returns the BidiConnection."""
        if not os.path.exists(FIREFOX_PATH):
            raise BidiError(f"Firefox not found at {FIREFOX_PATH} (set PHPCHESS_FIREFOX to its path)")
        if self._port_is_open():
            raise BidiError(f"Port {self.port} is already in use; close the program using it first")

        self.profile_folder = tempfile.mkdtemp(prefix="phpchess-firefox-")
        self._write_profile_settings()

        command = [
            FIREFOX_PATH,
            "--no-remote",
            "--profile", self.profile_folder,
            "--remote-debugging-port", str(self.port),
            "--remote-allow-hosts", "127.0.0.1",
            "about:blank",
        ]
        if self.headless:
            command.insert(1, "--headless")
        self.process = subprocess.Popen(command, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)

        self._wait_for_port(seconds=30)
        self.connection = BidiConnection("127.0.0.1", self.port)
        self.connection.send_command("session.new", {"capabilities": {}})
        self._answer_server_login()
        return self.connection

    # ********************************************
    # * FIREFOX: THE WEB SERVER'S OWN LOGIN      *
    # ********************************************

    def _answer_server_login(self):
        """
        Some web servers ask for a login before any page (basic auth). Firefox
        would show a prompt and wait; here BiDi stops the request and we answer
        it with the login from read_server_login(). Without a login we cancel,
        so the page shows "401" and the test fails clearly instead of waiting.
        """
        login = read_server_login()
        connection = self.connection
        connection.send_command("session.subscribe", {"events": ["network.authRequired"]})
        connection.send_command("network.addIntercept", {"phases": ["authRequired"]})

        def answer(params):
            request_id = params["request"]["request"]
            if login is None:
                connection.send_command("network.continueWithAuth", {"request": request_id, "action": "cancel"})
                return
            connection.send_command("network.continueWithAuth", {
                "request": request_id,
                "action": "provideCredentials",
                "credentials": {"type": "password", "username": login[0], "password": login[1]},
            })

        connection.on_event("network.authRequired", answer)

    # ********************************************
    # * FIREFOX: STOP                            *
    # ********************************************

    def stop(self):
        """Ends the session, closes Firefox and deletes the profile. Safe to call twice; never raises."""
        if self.connection is not None:
            try:
                self.connection.send_command("browser.close")
            except BidiError:
                pass
            self.connection.close()
            self.connection = None

        if self.process is not None:
            try:
                self.process.wait(timeout=15)
            except subprocess.TimeoutExpired:
                self.process.kill()
                self.process.wait(timeout=15)
            self.process = None

        if self.profile_folder is not None:
            # Firefox may hold files a moment after it exits: try a few times.
            for _attempt in range(10):
                shutil.rmtree(self.profile_folder, ignore_errors=True)
                if not os.path.exists(self.profile_folder):
                    break
                time.sleep(0.5)
            self.profile_folder = None

    # ********************************************
    # * FIREFOX: PROFILE AND PORT HELPERS        *
    # ********************************************

    def _write_profile_settings(self):
        """Writes PROFILE_SETTINGS into user.js, the file Firefox reads at start."""
        lines = []
        for name, value in PROFILE_SETTINGS.items():
            if isinstance(value, bool):
                written = "true" if value else "false"
            elif isinstance(value, int):
                written = str(value)
            else:
                written = '"' + value + '"'
            lines.append(f'user_pref("{name}", {written});')
        with open(os.path.join(self.profile_folder, "user.js"), "w", encoding="utf-8") as file:
            file.write("\n".join(lines) + "\n")

    def _port_is_open(self):
        """True when something already listens on 127.0.0.1 at our port."""
        try:
            with socket.create_connection(("127.0.0.1", self.port), timeout=0.5):
                return True
        except OSError:
            return False

    def _wait_for_port(self, seconds):
        """Waits until Firefox listens on its port. Raises BidiError when it exits or takes too long."""
        deadline = time.monotonic() + seconds
        while time.monotonic() < deadline:
            if self.process.poll() is not None:
                raise BidiError(f"Firefox exited at start (exit code {self.process.returncode})")
            if self._port_is_open():
                return
            time.sleep(0.25)
        raise BidiError(f"Firefox did not open port {self.port} within {seconds} seconds")
