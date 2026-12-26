#!/usr/bin/env python3
"""Upload the website to InfinityFree, then retry only files that failed.

Pass 1: each file gets exactly one attempt; failures are queued and do not
interrupt the upload of subsequent files.
Pass 2: after the first pass finishes, each pending file gets up to two
additional attempts. Remote files are never deleted.
"""
import os
import sys
import time
from ftplib import FTP, error_perm
from pathlib import Path

LOCAL_ROOT = Path("website-main/website")
REMOTE_ROOT = "/htdocs"
RETRY_ATTEMPTS = 2
RETRY_DELAY = 4
FTP_TIMEOUT = 180


def connect():
    ftp = FTP()
    ftp.connect(
        os.environ["FTP_SERVER"],
        int(os.environ.get("FTP_PORT", "21")),
        timeout=FTP_TIMEOUT,
    )
    ftp.login(os.environ["FTP_USERNAME"], os.environ["FTP_PASSWORD"])
    ftp.set_pasv(True)
    ftp.cwd(REMOTE_ROOT)
    return ftp


def close_quietly(ftp):
    if ftp is not None:
        try:
            ftp.close()
        except Exception:
            pass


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
        relative_path = path.relative_to(LOCAL_ROOT)
        if any(part in (".git", "node_modules") for part in relative_path.parts):
            continue
        yield path, relative_path


def upload_attempt(ftp, path, relative_path, label):
    """Try one file upload; return (usable_ftp_or_none, success, error)."""
    remote_dir = relative_path.parent.as_posix()
    try:
        if ftp is None:
            ftp = connect()

        ensure_remote_dir(ftp, "" if remote_dir == "." else remote_dir)
        with path.open("rb") as source:
            ftp.storbinary(
                f"STOR {relative_path.name}",
                source,
                blocksize=128 * 1024,
            )

        print(f"OK: {relative_path} ({label})", flush=True)
        return ftp, True, None

    except Exception as exc:
        print(f"ERROR: {relative_path} ({label}): {exc}", file=sys.stderr, flush=True)
        close_quietly(ftp)
        return None, False, exc


def main():
    if not LOCAL_ROOT.is_dir():
        raise SystemExit(f"Local website directory not found: {LOCAL_ROOT}")

    files = list(eligible_files())
    print(f"First pass: uploading {len(files)} files; one attempt per file.", flush=True)

    ftp = None
    pending = []

    # First pass: never stop on an individual file failure.
    for path, relative_path in files:
        ftp, success, error = upload_attempt(
            ftp, path, relative_path, "first pass"
        )
        if not success:
            pending.append((path, relative_path, error))

    print(
        f"First pass complete: {len(files) - len(pending)} succeeded, "
        f"{len(pending)} pending retry.",
        flush=True,
    )

    # Second pass: retry only the files that failed in the first pass.
    if pending:
        print(
            f"Retry pass: {len(pending)} pending files, "
            f"up to {RETRY_ATTEMPTS} attempts per file.",
            flush=True,
        )

    still_failed = []
    for path, relative_path, first_error in pending:
        last_error = first_error
        uploaded = False

        for retry_number in range(1, RETRY_ATTEMPTS + 1):
            print(
                f"Waiting {RETRY_DELAY} seconds before retry "
                f"{retry_number}/{RETRY_ATTEMPTS} for {relative_path}...",
                flush=True,
            )
            time.sleep(RETRY_DELAY)
            ftp, success, error = upload_attempt(
                ftp,
                path,
                relative_path,
                f"retry {retry_number}/{RETRY_ATTEMPTS}",
            )
            if success:
                uploaded = True
                break
            last_error = error

        if not uploaded:
            still_failed.append((relative_path, last_error))

    close_quietly(ftp)

    if still_failed:
        print(
            f"DEPLOYMENT FAILED: {len(still_failed)} file(s) could not be uploaded:",
            file=sys.stderr,
            flush=True,
        )
        for relative_path, error in still_failed:
            print(f" - {relative_path}: {error}", file=sys.stderr, flush=True)
        raise SystemExit(1)

    print(
        f"FTP deployment completed successfully. "
        f"{len(files)} files processed; remote files were not deleted.",
        flush=True,
    )


if __name__ == "__main__":
    main()
