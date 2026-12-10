"""Provision the official MediaPipe Face Landmarker model (gitignored weights).

Source: Google's official ``mediapipe-models`` GCS bucket (the distribution
used by MediaPipe model bundles):
https://storage.googleapis.com/mediapipe-models/face_landmarker/face_landmarker/float16/1/face_landmarker.task
The same file is linked as the Face Landmarker model bundle from Google's
Face Landmarker documentation. On 2026-12-10 the downloaded bytes were
verified byte-identical to the litert-community/MediaPipe-FaceLandmarker
copy (same SHA-256).

Integrity pins below were taken from the GCS object metadata (size 3758596,
md5Hash ``sOcnSQehZEQE/vZrKN1thQ==`` = hex ``b0e72749...``) and from the
downloaded file's SHA-256. Re-downloads must match all three or the file is
rejected. Model weights are never committed: ``ai-service/models/*.task``
is gitignored and a ``.gitkeep`` preserves the directory in fresh clones.

Usage:
    python -m scripts.provision_mediapipe_model [--check-only] [--force]
"""

import argparse
import hashlib
import json
import os
import sys
import urllib.request
from pathlib import Path

sys.path.insert(0, os.path.join(os.path.dirname(__file__), ".."))

MODEL_URL = (
    "https://storage.googleapis.com/mediapipe-models/face_landmarker/"
    "face_landmarker/float16/1/face_landmarker.task"
)
MODEL_FILENAME = "face_landmarker.task"
EXPECTED_SIZE = 3758596
EXPECTED_MD5 = "b0e7274907a1644404fef66b28dd6d85"
EXPECTED_SHA256 = "64184e229b263107bc2b804c6625db1341ff2bb731874b0bcc2fe6544e0bc9ff"
ALLOWED_DOWNLOAD_HOST = "storage.googleapis.com"

AI_SERVICE_DIR = Path(__file__).resolve().parent.parent
DEFAULT_DEST = AI_SERVICE_DIR / "models" / MODEL_FILENAME


def _hash_file(path: Path, algorithm: str) -> str:
    digest = hashlib.new(algorithm)
    with open(path, "rb") as fh:
        for chunk in iter(lambda: fh.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def verify_model_file(path: Path) -> dict:
    """Return size/md5/sha256 and whether all three pins match."""
    result = {
        "path": str(path),
        "exists": path.is_file(),
        "size": None,
        "md5": None,
        "sha256": None,
        "verified": False,
    }
    if not result["exists"]:
        return result
    result["size"] = path.stat().st_size
    result["md5"] = _hash_file(path, "md5")
    result["sha256"] = _hash_file(path, "sha256")
    result["verified"] = (
        result["size"] == EXPECTED_SIZE
        and result["md5"] == EXPECTED_MD5
        and result["sha256"] == EXPECTED_SHA256
    )
    return result


def download_model(url: str, dest_dir: Path) -> Path:
    """Download via HTTPS to a temp file in dest_dir, verify, atomically move."""
    if not url.startswith("https://"):
        raise ValueError("model download URL must use HTTPS")
    host = url.split("/")[2]
    if host != ALLOWED_DOWNLOAD_HOST:
        raise ValueError(f"refusing non-official download host: {host}")
    dest_dir.mkdir(parents=True, exist_ok=True)
    tmp = dest_dir / (MODEL_FILENAME + ".download")
    try:
        urllib.request.urlretrieve(url, tmp)  # noqa: S310 - host allowlisted above
        check = verify_model_file(tmp)
        if not check["verified"]:
            raise ValueError(f"downloaded model failed checksum verification: {check}")
        dest = dest_dir / MODEL_FILENAME
        os.replace(tmp, dest)
        return dest
    finally:
        if tmp.exists():
            tmp.unlink()


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--check-only", action="store_true", help="verify only, no download")
    parser.add_argument("--force", action="store_true", help="re-download even if verified")
    args = parser.parse_args()

    dest = DEFAULT_DEST
    current = verify_model_file(dest)
    if current["verified"] and not args.force:
        print(json.dumps({"status": "ok", "action": "already_present", **current}, indent=2))
        return 0
    if args.check_only:
        print(json.dumps({"status": "blocked:model_missing_or_invalid", **current}, indent=2))
        return 2
    download_model(MODEL_URL, dest.parent)
    final = verify_model_file(dest)
    status = "ok" if final["verified"] else "blocked:checksum_mismatch"
    print(
        json.dumps({"status": status, "action": "downloaded", "url": MODEL_URL, **final}, indent=2)
    )
    return 0 if final["verified"] else 2


if __name__ == "__main__":
    raise SystemExit(main())
