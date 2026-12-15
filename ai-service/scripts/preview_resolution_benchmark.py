"""Measure preview encode cost per profile on this machine (no fabrication).

Synthetic capture-sized frames are letterboxed+JPEG-encoded at full speed
for --seconds per profile (or --frames if given). Reports encode latency,
achievable encode FPS, JPEG bytes/frame, process CPU time and peak RSS
when available. This measures the preview derivation only, not YOLO
inference or a physical camera; run the live session for end-to-end FPS.
"""

import argparse
import json
import sys
import time
from pathlib import Path

import numpy as np

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from app.live.preview import PREVIEW_PROFILES, encode_preview_jpeg  # noqa: E402


def _rss_mb() -> float | None:
    try:
        import resource

        return resource.getrusage(resource.RUSAGE_SELF).ru_maxrss / 1024.0
    except Exception:
        try:
            import psutil

            return psutil.Process().memory_info().rss / 1048576.0
        except Exception:
            return None


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument(
        "--seconds", type=float, default=10.0, help="per profile (ignored with --frames)"
    )
    ap.add_argument("--frames", type=int, default=0)
    ap.add_argument("--width", type=int, default=1280)
    ap.add_argument("--height", type=int, default=720)
    ap.add_argument("--profiles", default="low,medium,high")
    args = ap.parse_args()

    rng = np.random.default_rng(42)
    results = []
    for name in [p.strip() for p in args.profiles.split(",") if p.strip()]:
        profile = PREVIEW_PROFILES[name]
        frame = rng.integers(0, 255, (args.height, args.width, 3), dtype=np.uint8)
        latencies, total_bytes, n = [], 0, 0
        cpu0, t0 = time.process_time(), time.perf_counter()
        deadline = t0 + args.seconds
        while True:
            jpeg, ms = encode_preview_jpeg(frame, profile)
            latencies.append(ms)
            total_bytes += len(jpeg)
            n += 1
            # Refresh frame content occasionally so file-size is not degenerate.
            if n % 30 == 0:
                frame = rng.integers(0, 255, (args.height, args.width, 3), dtype=np.uint8)
            if args.frames:
                if n >= args.frames:
                    break
            elif time.perf_counter() >= deadline:
                break
        wall = time.perf_counter() - t0
        latencies.sort()
        row = {
            "profile": name,
            "resolution": profile.label,
            "jpeg_quality": profile.jpeg_quality,
            "capture": f"{args.width}x{args.height}",
            "frames": n,
            "wall_seconds": round(wall, 3),
            "encode_fps_capacity": round(n / wall, 2) if wall > 0 else None,
            "encode_latency_ms_mean": round(sum(latencies) / n, 3),
            "encode_latency_ms_p50": round(latencies[n // 2], 3),
            "encode_latency_ms_p95": round(latencies[min(n - 1, int(0.95 * n))], 3),
            "jpeg_bytes_per_frame_mean": round(total_bytes / n, 1),
            "cpu_seconds": round(time.process_time() - cpu0, 3),
            "peak_rss_mb": _rss_mb(),
        }
        results.append(row)
        print(json.dumps(row))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
