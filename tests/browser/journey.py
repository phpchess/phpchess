# ********************************************
# * JOURNEYS: WHAT A JOURNEY IS AND GETS     *
# ********************************************
#
# Used by run.py and every file in journeys/. A journey is one thing a
# person does on the site from start to end ("two players play a short
# game"). It is a plain function that gets a JourneyContext and drives one
# or more Pages; it fails by raising JourneyFailed.
#
# The context hands out pages (a fresh browser for each person, logged in
# as one of the seeded accounts or not at all) and remembers them, so the
# runner can collect their errors and pictures and close them afterwards.
#
# Each account logs in through the form once per run; later pages get a
# copy of that login's cookies. The site counts every login try (5 per
# name in 15 minutes), so logging in for every page would lock it out.

from browser import JourneyFailed, Page


class Journey:
    """One journey: its name, its function and whether it is in the quick set."""

    def __init__(self, name, function, quick=False):
        self.name = name            # short and unique, e.g. "play: game between two players"
        self.function = function    # function(context), raises JourneyFailed when something is wrong
        self.quick = quick          # True: also in the quick set; every journey is in the full set


# Screen sizes: a phone first, as most players use one; a desktop in the full set.
SCREEN_SIZES = {
    "phone": {"name": "phone", "width": 390, "height": 844, "pointer": "touch"},
    "desktop": {"name": "desktop", "width": 1280, "height": 800, "pointer": "mouse"},
}


class JourneyContext:
    """What one journey gets: pages, the seeded accounts and a unique word for names it creates."""

    def __init__(self, backend, site_url, screen, accounts, new_account_password, unique_word, login_cookies):
        self.backend = backend                              # the browser backend (FirefoxBidi)
        self.site_url = site_url                            # the site under test
        self.screen = screen                                # one of SCREEN_SIZES
        self.accounts = accounts                            # seed.json's accounts, by key ("player1")
        self.new_account_password = new_account_password    # for accounts a journey registers itself
        self.unique_word = unique_word                      # e.g. "1225t1430", so names never clash between runs
        self.login_cookies = login_cookies                  # account key -> cookies of its login, shared by the whole run
        self.pages = []                                     # every page handed out, closed by the runner

    # ********************************************
    # * JOURNEYS: A PAGE FOR ONE PERSON          *
    # ********************************************

    def open_page(self, account_key=None):
        """Returns a fresh page (own cookies); logged in when an account key such as "player1" is given."""
        page = Page(self.backend, self.site_url, self.screen["width"], self.screen["height"], self.screen["pointer"])
        self.pages.append(page)
        if account_key is not None:
            self.log_in(page, account_key)
        return page

    def account(self, account_key):
        """Returns one seeded account: username, password, role."""
        if account_key not in self.accounts:
            raise JourneyFailed(f"No account {account_key!r} in seed.json")
        return self.accounts[account_key]

    # ********************************************
    # * JOURNEYS: LOG IN                         *
    # ********************************************

    def log_in(self, page, account_key):
        """Logs the page in: with the cookies of this run's earlier login, else through the login form."""
        account = self.account(account_key)
        if account_key in self.login_cookies:
            page.add_cookies(self.login_cookies[account_key])
            page.go("/")
            return
        page.go("/login")
        login_form = 'form:has(input[name="password"])'
        page.fill(f'{login_form} input[name="name_or_email"]', account["username"])
        page.fill(f'{login_form} input[name="password"]', account["password"])
        page.submit(f'{login_form} button[type="submit"]')
        if page.path().startswith("/login"):
            raise JourneyFailed(f"Login refused for {account['username']}: {page.text('[role=alert]')!r} (run seed.php first?)")
        self.login_cookies[account_key] = page.cookies()
