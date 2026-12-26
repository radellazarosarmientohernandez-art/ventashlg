#!/usr/bin/env python3
"""Incrementally deploy the website to InfinityFree over FTP.

Manual full deployment trigger: remove the remote manifest to force a complete upload.

A remote JSON manifest stores SHA-256 hashes for files successfully uploaded
by this workflow. Matching files are skipped only when the remote file also
exists and its size matches. Changed/new files are uploaded with the existing
two-pass retry policy. Remote website files are never deleted.
"""
import hashlib
import io
import json
import os
import sys
import time
from ftplib import FTP, error_perm
from pathlib import Path

LOCAL_ROOT = Path("website-main/website")
REMOTE_ROOT = "/htdocs"
MANIFEST_NAME = ".ventashlg-manifest.json"
RETRY_ATTEMPTS = 2
RETRY_DELAY = 4
FTP_TIMEOUT = 180
BLOCK_SIZE = 128 * 1024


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


def sha256_file(path):
    digest = hashlib.sha256()
    with path.open("rb") as source:
        for chunk in iter(lambda: source.read(BLOCK_SIZE), b""):
            digest.update(chunk)
    return digest.hexdigest()


def load_manifest(ftp):
    """Read the remote manifest; a missing/invalid manifest triggers full sync."""
    ftp.cwd(REMOTE_ROOT)
    data = bytearray()
    try:
        ftp.retrbinary(f"RETR {MANIFEST_NAME}", data.extend)
    except error_perm as exc:
        # A missing manifest is normal on the first incremental deployment.
        if str(exc).startswith("550"):
            print("No previous manifest found; performing an initial full upload.", flush=True)
            return {}
        raise

    try:
        parsed = json.loads(data.decode("utf-8"))
        files = parsed.get("files", {})
        if parsed.get("version") != 1 or not isinstance(files, dict):
            raise ValueError("unsupported manifest format")
        return files
    except (UnicodeDecodeError, json.JSONDecodeError, AttributeError, ValueError) as exc:
        print(
            f"WARNING: remote manifest is invalid ({exc}); performing a full upload.",
            file=sys.stderr,
            flush=True,
        )
        return {}


def remote_file_has_expected_size(ftp, relative_path, expected_size):
    """Return True only if FTP SIZE confirms that the remote file exists and matches."""
    remote_dir = relative_path.parent.as_posix()
    try:
        ensure_remote_dir(ftp, "" if remote_dir == "." else remote_dir)
        remote_size = ftp.size(relative_path.name)
        return remote_size is not None and int(remote_size) == expected_size
    except Exception:
        # Missing file, unsupported SIZE, or a transient FTP issue: upload rather
        # than risk skipping. The upload routine will reconnect if needed.
        close_quietly(ftp)
        return False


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
                blocksize=BLOCK_SIZE,
            )

        print(f"UPLOADED: {relative_path} ({label})", flush=True)
        return ftp, True, None

    except Exception as exc:
        print(f"ERROR: {relative_path} ({label}): {exc}", file=sys.stderr, flush=True)
        close_quietly(ftp)
        return None, False, exc


def save_manifest(ftp, manifest):
    """Store the manifest only after file processing; never delete remote files."""
    payload = {
        "version": 1,
        "files": manifest,
    }
    encoded = json.dumps(payload, ensure_ascii=False, sort_keys=True, indent=2).encode("utf-8")
    last_error = None

    for attempt in range(1, RETRY_ATTEMPTS + 2):
        try:
            if ftp is None:
                ftp = connect()
            ftp.cwd(REMOTE_ROOT)
            ftp.storbinary(
                f"STOR {MANIFEST_NAME}",
                io.BytesIO(encoded),
                blocksize=BLOCK_SIZE,
            )
            print(f"Manifest updated: {MANIFEST_NAME}", flush=True)
            return ftp, True, None
        except Exception as exc:
            last_error = exc
            print(
                f"ERROR saving manifest (attempt {attempt}/{RETRY_ATTEMPTS + 1}): {exc}",
                file=sys.stderr,
                flush=True,
            )
            close_quietly(ftp)
            ftp = None
            if attempt < RETRY_ATTEMPTS + 1:
                print(f"Waiting {RETRY_DELAY} seconds before manifest retry...", flush=True)
                time.sleep(RETRY_DELAY)

    return None, False, last_error


def main():
    if not LOCAL_ROOT.is_dir():
        raise SystemExit(f"Local website directory not found: {LOCAL_ROOT}")

    files = list(eligible_files())
    print(f"Scanning {len(files)} local files and reading the remote manifest...", flush=True)

    ftp = connect()
    previous_manifest = load_manifest(ftp)
    next_manifest = dict(previous_manifest)
    pending = []
    skipped = 0
    unchanged_but_missing = 0

    # Build hashes once, then compare against the manifest and remote file size.
    changed_files = []
    for path, relative_path in files:
        relative_key = relative_path.as_posix()
        local_size = path.stat().st_size
        local_hash = sha256_file(path)
        old_record = previous_manifest.get(relative_key, {})
        if (
            isinstance(old_record, dict)
            and old_record.get("sha256") == local_hash
            and old_record.get("size") == local_size
        ):
            if remote_file_has_expected_size(ftp, relative_path, local_size):
                skipped += 1
                print(f"UNCHANGED (skipped): {relative_path}", flush=True)
                continue
            unchanged_but_missing += 1
            print(
                f"REMOTE MISSING/DIFFERENT SIZE; scheduling upload: {relative_path}",
                flush=True,
            )

        changed_files.append((path, relative_path, local_hash, local_size))

    print(
        f"Incremental scan complete: {skipped} unchanged file(s) skipped; "
        f"{len(changed_files)} file(s) need uploading.",
        flush=True,
    )

    # First pass: one attempt per changed/new file; continue after failures.
    for path, relative_path, local_hash, local_size in changed_files:
        ftp, success, error = upload_attempt(
            ftp, path, relative_path, "first pass"
        )
        if success:
            next_manifest[relative_path.as_posix()] = {
                "sha256": local_hash,
                "size": local_size,
            }
        else:
            pending.append((path, relative_path, local_hash, local_size, error))

    print(
        f"First pass complete: {len(changed_files) - len(pending)} succeeded, "
        f"{len(pending)} pending retry.",
        flush=True,
    )

    # Second pass: only pending files, with two additional attempts each.
    if pending:
        print(
            f"Retry pass: {len(pending)} pending files, "
            f"up to {RETRY_ATTEMPTS} additional attempts per file.",
            flush=True,
        )

    still_failed = []
    for path, relative_path, local_hash, local_size, first_error in pending:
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
                next_manifest[relative_path.as_posix()] = {
                    "sha256": local_hash,
                    "size": local_size,
                }
                uploaded = True
                break
            last_error = error

        if not uploaded:
            still_failed.append((relative_path, last_error))

    close_quietly(ftp)
    ftp = None

    # Keep old hashes for failed files; record new hashes only after successful uploads.
    ftp, manifest_saved, manifest_error = save_manifest(ftp, next_manifest)
    close_quietly(ftp)

    if not manifest_saved:
        print(
            f"DEPLOYMENT FAILED: could not save remote manifest: {manifest_error}",
            file=sys.stderr,
            flush=True,
        )
        raise SystemExit(1)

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
        f"{skipped} unchanged file(s) skipped; "
        f"{len(changed_files)} file(s) uploaded/processed; "
        f"{unchanged_but_missing} manifest match(es) required remote repair. "
        f"Remote website files were not deleted.",
        flush=True,
    )


if __name__ == "__main__":
    main()
