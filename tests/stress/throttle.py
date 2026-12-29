# ********************************************
# * STRESS TEST: THROTTLE THE LOCAL XAMPP    *
# ********************************************
#
# Makes the local XAMPP as small as a hosting package, so the stress test
# (stress.py) measures what a real shared host would do, and puts the
# normal settings back afterwards. The limits come from the package's
# specification and are written in hosting-limits.json:
#
#   cpu_cores                 CPU cores the server may use
#   apache_workers            requests worked on at the same time (Apache's ThreadsPerChild;
#                             on a shared host this is the limit on PHP processes)
#   mariadb_max_connections   database connections at the same time
#   php_memory_limit          memory per PHP request, e.g. "256M"
#   php_max_execution_time    seconds a PHP request may run
#   package, source           the package's name and where the numbers come from
#
# Every step needs the user's go (docs/BACKLOG.md Test-1):
#     python tests/stress/throttle.py show    --xampp=C:/path/to/xampp   shows the current and the package's values
#     python tests/stress/throttle.py apply   --xampp=C:/path/to/xampp   writes the limits (keeps a copy of each file)
#         then restart Apache and MySQL in the XAMPP control panel
#     python tests/stress/throttle.py cores                              limits Apache and MySQL to the package's cores
#         (Windows; lasts until they are restarted)
#     python tests/stress/throttle.py restore --xampp=C:/path/to/xampp   puts the copies back
#         then restart Apache and MySQL again: that also gives back every core
#
# The copies are the files with ".before-stress" added. apply never
# overwrites an existing copy, so the original settings stay safe even when
# apply runs twice.

import argparse
import ctypes
import json
import os
import re
import shutil
import subprocess
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
COPY_ENDING = ".before-stress"
LIMIT_NAMES = ["cpu_cores", "apache_workers", "mariadb_max_connections", "php_memory_limit", "php_max_execution_time"]


# ********************************************
# * THROTTLE: START HERE                     *
# ********************************************

def main():
    """Runs the chosen step. Returns the exit code."""
    parser = argparse.ArgumentParser(description="Throttle the local XAMPP to a hosting package's limits.")
    parser.add_argument("step", choices=["show", "apply", "cores", "restore"])
    parser.add_argument("--xampp", help="the XAMPP folder, e.g. C:/xampp")
    options = parser.parse_args()
    limits = read_limits()

    if options.step == "cores":
        return limit_cores(limits)
    if not options.xampp or not os.path.isdir(options.xampp):
        print("Give the XAMPP folder: --xampp=C:/path/to/xampp")
        return 1
    files = settings_files(options.xampp)
    if options.step == "show":
        return show(files, limits)
    if options.step == "apply":
        return apply(files, limits)
    return restore(files)


def read_limits():
    """The package's limits from hosting-limits.json."""
    with open(os.path.join(HERE, "hosting-limits.json"), encoding="utf-8") as file:
        return json.load(file)


def settings_files(xampp):
    """The three files that hold the limits."""
    return {
        "apache": os.path.join(xampp, "apache", "conf", "extra", "httpd-mpm.conf"),
        "mariadb": os.path.join(xampp, "mysql", "bin", "my.ini"),
        "php": os.path.join(xampp, "php", "php.ini"),
    }


# ********************************************
# * THROTTLE: SHOW                           *
# ********************************************

def show(files, limits):
    """Prints the current values next to the package's."""
    current = {
        "apache_workers": find_value(files["apache"], r"^\s*ThreadsPerChild\s+(\d+)"),
        "mariadb_max_connections": find_value(files["mariadb"], r"^max_connections\s*=\s*(\d+)") or "151 (MariaDB's default)",
        "php_memory_limit": find_value(files["php"], r"^memory_limit\s*=\s*(\S+)"),
        "php_max_execution_time": find_value(files["php"], r"^max_execution_time\s*=\s*(\d+)"),
        "cpu_cores": f"{os.cpu_count()} (all of this machine)",
    }
    print(f"Package: {limits.get('package') or '(not filled in)'}   source: {limits.get('source') or '(not filled in)'}")
    print(f"{'limit':<26}{'now':<28}package")
    for name in LIMIT_NAMES:
        print(f"{name:<26}{str(current[name]):<28}{limits.get(name)}")
    for path in files.values():
        if os.path.exists(path + COPY_ENDING):
            print(f"A copy from an earlier apply exists: {path + COPY_ENDING} (restore puts it back)")
    return 0


def find_value(path, pattern):
    """The first match of the pattern in the file, or None."""
    with open(path, encoding="utf-8", errors="replace") as file:
        found = re.search(pattern, file.read(), re.MULTILINE)
    return found.group(1) if found else None


# ********************************************
# * THROTTLE: APPLY                          *
# ********************************************

def apply(files, limits):
    """Keeps a copy of each file, then writes the package's limits into it."""
    missing = [name for name in LIMIT_NAMES if limits.get(name) in (None, "")]
    if missing:
        print("hosting-limits.json is not filled in yet: " + ", ".join(missing))
        return 1
    for path in files.values():
        if not os.path.exists(path + COPY_ENDING):
            shutil.copy2(path, path + COPY_ENDING)

    change_file(files["apache"], [
        (r"(<IfModule mpm_winnt_module>.*?ThreadsPerChild\s+)\d+", rf"\g<1>{int(limits['apache_workers'])}"),
    ])
    change_file(files["php"], [
        (r"^memory_limit\s*=.*$", f"memory_limit={limits['php_memory_limit']}"),
        (r"^max_execution_time\s*=.*$", f"max_execution_time={int(limits['php_max_execution_time'])}"),
    ])
    set_mariadb_connections(files["mariadb"], int(limits["mariadb_max_connections"]))
    print("The limits are written. Now restart Apache and MySQL in the XAMPP control panel,")
    print("then run: python tests/stress/throttle.py cores")
    return 0


def change_file(path, replacements):
    """Replaces each pattern once; stops when one is not found, so nothing is half changed silently."""
    with open(path, encoding="utf-8", errors="replace") as file:
        text = file.read()
    for pattern, replacement in replacements:
        text, count = re.subn(pattern, replacement, text, count=1, flags=re.MULTILINE | re.DOTALL)
        if count == 0:
            raise SystemExit(f"Not found in {path}: {pattern}  (run restore to undo the other files)")
    with open(path, "w", encoding="utf-8", newline="") as file:
        file.write(text)


def set_mariadb_connections(path, connections):
    """Sets max_connections in the [mysqld] section, adding the line when it is not there."""
    with open(path, encoding="utf-8", errors="replace") as file:
        text = file.read()
    if re.search(r"^max_connections\s*=", text, re.MULTILINE):
        text = re.sub(r"^max_connections\s*=.*$", f"max_connections={connections}", text, count=1, flags=re.MULTILINE)
    else:
        text, count = re.subn(r"^\[mysqld\]\s*$", f"[mysqld]\nmax_connections={connections}", text, count=1, flags=re.MULTILINE)
        if count == 0:
            raise SystemExit(f"No [mysqld] section in {path}  (run restore to undo the other files)")
    with open(path, "w", encoding="utf-8", newline="") as file:
        file.write(text)


# ********************************************
# * THROTTLE: CPU CORES                      *
# ********************************************

def limit_cores(limits):
    """Lets the running Apache and MySQL programs use only the first N cores (Windows; until they restart)."""
    cores = limits.get("cpu_cores")
    if not cores:
        print("hosting-limits.json has no cpu_cores yet.")
        return 1
    if sys.platform != "win32":
        print("Only on Windows. On Linux use: taskset -a -p -c 0-<cores - 1> <process id>")
        return 1
    mask = (1 << int(cores)) - 1  # one bit per core: 3 = cores 0 and 1
    changed = 0
    for program in ("httpd.exe", "mysqld.exe"):
        for process_id in process_ids(program):
            if set_affinity(process_id, mask):
                changed += 1
            else:
                print(f"Could not limit {program} ({process_id}).")
    print(f"{changed} processes now use {cores} cores. A restart of Apache and MySQL gives back every core.")
    return 0 if changed > 0 else 1


def process_ids(program):
    """The process ids of a running program, from Windows' tasklist."""
    listing = subprocess.run(["tasklist", "/FO", "CSV", "/NH", "/FI", f"IMAGENAME eq {program}"],
                             capture_output=True, text=True).stdout
    return [int(row.split('","')[1]) for row in listing.splitlines() if row.startswith(f'"{program}"')]


def set_affinity(process_id, mask):
    """Windows' SetProcessAffinityMask on one process; True when it worked."""
    process_set_information, process_query_information = 0x0200, 0x0400
    kernel32 = ctypes.windll.kernel32
    # A process handle is pointer-sized on 64-bit Windows: say so, or Python cuts it to 32 bits.
    kernel32.OpenProcess.restype = ctypes.c_void_p
    kernel32.SetProcessAffinityMask.argtypes = [ctypes.c_void_p, ctypes.c_size_t]
    kernel32.CloseHandle.argtypes = [ctypes.c_void_p]
    handle = kernel32.OpenProcess(process_set_information | process_query_information, False, process_id)
    if not handle:
        return False
    worked = bool(kernel32.SetProcessAffinityMask(handle, mask))
    kernel32.CloseHandle(handle)
    return worked


# ********************************************
# * THROTTLE: RESTORE                        *
# ********************************************

def restore(files):
    """Puts back each copy made by apply and removes it."""
    restored = 0
    for path in files.values():
        if os.path.exists(path + COPY_ENDING):
            shutil.copy2(path + COPY_ENDING, path)
            os.remove(path + COPY_ENDING)
            restored += 1
    print(f"{restored} files put back. Now restart Apache and MySQL in the XAMPP control panel.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
