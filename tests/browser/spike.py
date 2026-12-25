# ********************************************
# * BIDI SPIKE: DOES FIREFOX ANSWER?         *
# ********************************************
#
# Run by hand once, to prove that WebDriver BiDi works on this machine:
# start Firefox (headless, fresh profile), open the local site, print the
# page title, save one screenshot, close Firefox.
#
# Run:   python tests/browser/spike.py [--url=http://127.0.0.1/pc6sub/phpchess/] [--visible]
# Needs: Apache and MySQL running (XAMPP), Firefox installed.
# Output: build/browser-tests/spike.png

import base64
import os
import sys

from bidi_connection import BidiError
from firefox import Firefox, read_server_login


def main():
    """Runs the spike and returns the exit code: 0 when every step worked."""
    url = "http://127.0.0.1/pc6sub/phpchess/"
    headless = True
    for argument in sys.argv[1:]:
        if argument.startswith("--url="):
            url = argument[len("--url="):]
        elif argument == "--visible":
            headless = False

    repository = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
    output_folder = os.path.join(repository, "build", "browser-tests")
    os.makedirs(output_folder, exist_ok=True)

    firefox = Firefox(headless=headless)
    try:
        connection = firefox.start()
        found = "found" if read_server_login() is not None else "none (a 401 page will show if the server asks)"
        print(f"1. Firefox started, BiDi session open; web server login: {found}")

        tree = connection.send_command("browsingContext.getTree")
        context = tree["contexts"][0]["context"]
        connection.send_command("browsingContext.navigate", {"context": context, "url": url, "wait": "complete"})
        print(f"2. Opened {url}")

        answer = connection.send_command("script.evaluate", {
            "expression": "document.title",
            "target": {"context": context},
            "awaitPromise": False,
        })
        print(f"3. Page title: {answer['result'].get('value')!r}")

        picture = connection.send_command("browsingContext.captureScreenshot", {"context": context})
        screenshot_path = os.path.join(output_folder, "spike.png")
        with open(screenshot_path, "wb") as file:
            file.write(base64.b64decode(picture["data"]))
        print(f"4. Screenshot saved: {screenshot_path}")
        return 0
    except BidiError as error:
        print(f"FAILED: {error}")
        return 1
    finally:
        firefox.stop()
        print("5. Firefox closed, profile deleted")


if __name__ == "__main__":
    sys.exit(main())
