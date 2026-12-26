#!/usr/bin/env python3
"""Download the live InfinityFree /htdocs tree into website-main/website.

The remote host is authoritative for this one-way pull. Downloads are staged
completely before the local repository folder is replaced. The remote host is
never modified. The deployment manifest is intentionally excluded.
"""
import os
import shutil
import tempfile
from ftplib import FTP, error_perm
from pathlib import Path, PurePosixPath

LOCAL_ROOT = Path("website-main/website")
REMOTE_ROOT = "/htdocs"
EXCLUDED_ROOT_FILES = {".ventashlg-manifest.json"}
BLOCK_SIZE = 128 * 1024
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


def safe_relative_path(name):
    path = PurePosixPath(name)
    if path.is_absolute() or not path.parts or any(part in ("", ".", "..") for part in path.parts):
        raise RuntimeError(f"Unsafe path returned by FTP server: {name!r}")
    return Path(*path.parts)


def is_directory(ftp, name, facts):
    kind = (facts or {}).get("type", "").lower()
    if kind == "dir":
        return True
    if kind == "file":
        return False
    if kind in ("cdir", "pdir"):
        return None

    current = ftp.pwd()
    try:
        ftp.cwd(name)
        ftp.cwd(current)
        return True
    except error_perm:
        try:
            ftp.cwd(current)
        except Exception:
            pass
        return False


def list_entries(ftp):
    """Prefer MLSD; fall back to NLST for hosts without MLSD support."""
    try:
        return list(ftp.mlsd())
    except (error_perm, AttributeError, NotImplementedError):
        names = ftp.nlst()
        entries = []
        for name in names:
            clean = name.rstrip("/").split("/")[-1]
            if clean in ("", ".", ".."):
                continue
            entries.append((clean, {}))
        return entries


def download_tree(ftp, staging_root):
    downloaded = []
    directories = [REMOTE_ROOT]

    def walk(remote_dir, relative_dir):
        ftp.cwd(remote_dir)
        entries = list_entries(ftp)

        for name, facts in entries:
            if name in ("", ".", ".."):
                continue
            if not relative_dir.parts and name in EXCLUDED_ROOT_FILES:
                print(f"Excluded deployment metadata: {name}", flush=True)
                continue

            relative = relative_dir / safe_relative_path(name)
            if relative.is_absolute() or ".." in relative.parts:
                raise RuntimeError(f"Unsafe remote path: {relative}")

            if is_directory(ftp, name, facts):
                local_dir = staging_root / relative
                local_dir.mkdir(parents=True, exist_ok=True)
                walk(f"{remote_dir.rstrip('/')}/{name}", relative)
                ftp.cwd(remote_dir)
            else:
                local_path = staging_root / relative
                local_path.parent.mkdir(parents=True, exist_ok=True)
                with local_path.open("wb") as destination:
                    ftp.retrbinary(f"RETR {name}", destination.write, blocksize=BLOCK_SIZE)
                downloaded.append(relative.as_posix())
                print(f"DOWNLOADED: {relative.as_posix()}", flush=True)

    walk(REMOTE_ROOT, Path())
    return downloaded


def replace_local_folder(staging_root):
    LOCAL_ROOT.parent.mkdir(parents=True, exist_ok=True)
    backup = LOCAL_ROOT.with_name(LOCAL_ROOT.name + ".pre-webhost-sync")

    if backup.exists():
        shutil.rmtree(backup)

    had_original = LOCAL_ROOT.exists()
    if had_original:
        LOCAL_ROOT.rename(backup)

    try:
        staging_root.rename(LOCAL_ROOT)
    except Exception:
        if had_original and backup.exists() and not LOCAL_ROOT.exists():
            backup.rename(LOCAL_ROOT)
        raise

    if backup.exists():
        shutil.rmtree(backup)


def main():
    if not os.environ.get("FTP_SERVER") or not os.environ.get("FTP_USERNAME") or not os.environ.get("FTP_PASSWORD"):
        raise SystemExit("FTP_SERVER, FTP_USERNAME and FTP_PASSWORD secrets are required.")

    LOCAL_ROOT.parent.mkdir(parents=True, exist_ok=True)
    ftp = connect()
    try:
        with tempfile.TemporaryDirectory(prefix="ventashlg-webhost-", dir=LOCAL_ROOT.parent) as temp_dir:
            staging_root = Path(temp_dir) / "website"
            staging_root.mkdir()
            downloaded = download_tree(ftp, staging_root)

            if not downloaded:
                raise RuntimeError(
                    "The FTP listing produced no files. Local repository folder was left unchanged."
                )

            print(
                f"Download complete: {len(downloaded)} file(s) retrieved. "
                "Replacing the repository website folder with the staged webhost copy.",
                flush=True,
            )
            replace_local_folder(staging_root)

        print(
            f"SUCCESS: {LOCAL_ROOT} now mirrors {REMOTE_ROOT} "
            f"({len(downloaded)} file(s)). The FTP server was not modified.",
            flush=True,
        )
    finally:
        try:
            ftp.quit()
        except Exception:
            ftp.close()


if __name__ == "__main__":
    main()
