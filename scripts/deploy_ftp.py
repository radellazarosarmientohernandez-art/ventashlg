#!/usr/bin/env python3
"""Upload the website to InfinityFree with per-file FTP retries.

Uploads every eligible local file. It never deletes remote files.
Each file gets one initial attempt plus two immediate retries.
"""
import os
import sys
import time
from ftplib import FTP, error_perm
from pathlib import Path

LOCAL_ROOT = Path("website-main/website")
REMOTE_ROOT = "/htdocs"
MAX_ATTEMPTS = 3  # initial attempt + 2 retries
FTP_TIMEOUT = 180


def connect():
    ftp = FTP()
    ftp.connect(os.environ["FTP_SERVER"], int(os.environ.get("FTP_PORT", "21")), timeout=FTP_TIMEOUT)
    ftp.login(os.environ["FTP_USERNAME"], os.environ["FTP_PASSWORD"])
    ftp.set_pasv(True)
    ftp.cwd(REMOTE_ROOT)
    return ftp


def ensure_remote_dir(ftp, relative_dir):
    ftp.cwd(REMOTE_ROOT)
    if not relative_dir:
        return
    for part in relative_dir.replace("\\", "/").split("/"):
        if not part or part == ".":
            continue
        try:
            ftp.cwd(part)
        except error_perm:
            ftp.mkd(part)
            ftp.cwd(part)


def eligible_files():
    for path in sorted(LOCAL_ROOT.rglob("*")):
        if not path.is_file():
            continue
        rel = path.relative_to(LOCAL_ROOT)
        if any(part == ".git" or part == "node_modules" for part in rel.parts):
            continue
        yield path, rel


def upload_one(ftp, path, relative_path):
    remote_dir = relative_path.parent.as_posix()
    remote_name = relative_path.name
    last_error = None

    for attempt in range(1, MAX_ATTEMPTS + 1):
        try:
            if ftp is None:
                ftp = connect()
            ensure_remote_dir(ftp, "" if remote_dir == "." else remote_dir)
            with path.open("rb") as source:
                ftp.storbinary(f"STOR {remote_name}", source, blocksize=128 * 1024)
            print(f"OK: {relative_path} (attempt {attempt}/{MAX_ATTEMPTS})", flush=True)
            return ftp
        except Exception as exc:
            last_error = exc
            print(
                f"ERROR: {relative_path} (attempt {attempt}/{MAX_ATTEMPTS}): {exc}",
                file=sys.stderr,
                flush=True,
            )
            try:
                ftp.close()
            except Exception:
                pass
            if attempt < MAX_ATTEMPTS:
                # Reconnect immediately; the retry applies to this file only.
                try:
                    ftp = connect()
                except Exception as reconnect_error:
                    last_error = reconnect_error
                    print(f"Reconnect failed: {reconnect_error}", file=sys.stderr, flush=True)
    raise RuntimeError(f"Could not upload {relative_path} after {MAX_ATTEMPTS} attempts: {last_error}")


def main():
    if not LOCAL_ROOT.is_dir():
        raise SystemExit(f"Local website directory not found: {LOCAL_ROOT}")

    files = list(eligible_files())
    print(f"Uploading {len(files)} files to {REMOTE_ROOT}; up to 2 retries per file.", flush=True)

    ftp = connect()
    try:
        for path, relative_path in files:
            ftp = upload_one(ftp, path, relative_path)
    finally:
        try:
            ftp.quit()
        except Exception:
            ftp.close()

    print("FTP deployment completed. Remote files were not deleted.", flush=True)


if __name__ == "__main__":
    main()
