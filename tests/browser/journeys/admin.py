# ********************************************
# * ADMIN JOURNEYS: THE ADMIN AREA           *
# ********************************************
#
# The admin logs in, confirms the password once more (the admin area asks
# for it) and opens the admin pages. Nothing is changed: the site's settings
# stay as they are.

from browser import JourneyFailed
from journey import Journey


def admin_opens_the_admin_pages(context):
    """The admin confirms the password and opens every main admin page; each loads without errors."""
    page = context.open_page("admin")
    page.go("/admin")
    if page.path().startswith("/admin/confirm"):
        page.fill('form[action$="/admin/confirm"] input[name="password"]', context.account("admin")["password"])
        page.submit('form[action$="/admin/confirm"] button[type="submit"]')
    if not page.path().startswith("/admin"):
        raise JourneyFailed(f"The admin area led to {page.path()}")

    for path in ["/admin", "/admin/users", "/admin/settings", "/admin/switches", "/admin/play",
                 "/admin/games", "/admin/audit", "/admin/errors", "/admin/tasks", "/admin/tournaments",
                 "/admin/ladder", "/admin/engine", "/admin/backup", "/admin/guide/manual"]:
        page.go(path)
        if page.path().startswith("/admin/confirm"):
            raise JourneyFailed(f"{path} asked for the password again")


JOURNEYS = [
    Journey("admin: admin pages", admin_opens_the_admin_pages, quick=True),
]
