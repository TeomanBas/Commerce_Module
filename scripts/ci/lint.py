"""Lint tracked first-party PHP, not bundled vendor dependencies."""
from pathlib import Path
import subprocess
import sys


def main() -> int:
    tracked = subprocess.check_output(["git", "ls-files", "-z", "--", "upload"])
    paths = [
        Path(p.decode("utf-8")) for p in tracked.split(b"\0")
        if p.endswith(b".php") and not p.startswith(b"upload/system/storage/vendor/")
    ]
    if not paths:
        print("No tracked PHP files found.", file=sys.stderr)
        return 1
    failures = 0
    for path in paths:
        result = subprocess.run(["php", "-l", str(path)], capture_output=True, text=True)
        if result.returncode:
            print(f"PHP lint failed: {path}", file=sys.stderr)
            print(result.stdout + result.stderr, file=sys.stderr)
            failures += 1
    print(f"Checked {len(paths)} PHP files; {failures} failures.")
    return int(failures > 0)


if __name__ == "__main__":
    sys.exit(main())
