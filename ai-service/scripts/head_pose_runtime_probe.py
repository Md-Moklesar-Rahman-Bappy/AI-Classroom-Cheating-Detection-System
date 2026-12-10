"""Head-pose runtime probe (Step 8 of the head-orientation hotfix).

Samples processed frames from an authorized local video with the real
YOLO detector + anonymous tracker + hybrid-v1 estimator + temporal
engine and reports detection/orientation rates, event counts, FPS and
latency. No ground truth is assumed: no precision/recall/F1 is reported.

Usage:
    python -m scripts.head_pose_runtime_probe --video <path> [--frames 300]
"""

import argparse
import json
import os
import statistics
import sys
import time

sys.path.insert(0, os.path.join(os.path.dirname(__file__), ".."))

import cv2  # noqa: E402

from app.behaviors.config import BehaviorConfig  # noqa: E402
from app.behaviors.engine import TemporalEventEngine  # noqa: E402
from app.config.settings import settings  # noqa: E402
from app.detection.yolo_detector import UltralyticsDetector  # noqa: E402
from app.orientation.factory import build_orientation_estimator  # noqa: E402
from app.tracking.centroid_tracker import SimpleCentroidTracker  # noqa: E402


def observations_for(estimator, frame, tracks, ts):
    """Frame-aware estimators batch per frame; geometric-v1 is per-track only."""
    if hasattr(estimator, "estimate_for_tracks"):
        return estimator.estimate_for_tracks(frame, tracks, ts)
    return [estimator.estimate(tr, ts) for tr in tracks]


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--video", required=True)
    parser.add_argument("--frames", type=int, default=300, help="processed frames to sample")
    parser.add_argument("--every", type=int, default=settings.process_every_n_frames)
    parser.add_argument(
        "--start-frame",
        type=int,
        default=0,
        help="source frame to seek to before sampling (segment benchmark)",
    )
    args = parser.parse_args()

    cap = cv2.VideoCapture(args.video)
    if not cap.isOpened():
        print(json.dumps({"status": "blocked:video_unopenable"}))
        return 2
    source_fps = cap.get(cv2.CAP_PROP_FPS) or 0
    if args.start_frame > 0:
        cap.set(cv2.CAP_PROP_POS_FRAMES, args.start_frame)

    detector = UltralyticsDetector(
        model_path=settings.model_path,
        conf=settings.model_conf_threshold,
        iou=settings.model_iou_threshold,
        imgsz=settings.model_image_size,
        allowed_classes=settings.allowed_classes,
    )
    estimator = build_orientation_estimator(
        method_version=settings.orientation_method_version,
        face_model_path=settings.mediapipe_face_model_path or None,
    )
    tracker = SimpleCentroidTracker(
        max_distance=settings.tracking_max_distance,
        max_missing=settings.tracking_max_missing,
    )
    config = BehaviorConfig(
        window_size=settings.behavior_window_size,
        min_supporting=settings.behavior_min_supporting,
        max_missing=settings.behavior_max_missing,
        min_duration_frames=settings.behavior_min_duration,
        cooldown_frames=settings.behavior_cooldown_frames,
        leaving_absence_frames=settings.behavior_leaving_absence,
        cooldown_seconds=settings.behavior_cooldown_seconds,
        leaving_absence_seconds=settings.leaving_absence_seconds,
        tracking_lost_seconds=settings.tracking_lost_seconds,
        tracking_lost_cooldown_seconds=settings.tracking_lost_cooldown_seconds,
        buffer_max_gap_seconds=settings.buffer_max_gap_seconds,
        min_support_duration_seconds=settings.behavior_min_support_duration_seconds,
    )
    engine = TemporalEventEngine(config)

    total = detected_face = detected_haar = estimated = 0
    reliable = insufficient = 0
    events: list[str] = []
    latencies: list[float] = []
    track_ids_seen: set[int] = set()
    processed = idx = 0
    t_start = time.perf_counter()
    while processed < args.frames:
        ok, frame = cap.read()
        if not ok:
            break
        idx += 1
        if args.every > 1 and (idx - 1) % args.every != 0:
            continue
        frame = cv2.resize(frame, (settings.input_width, settings.input_height))
        ts = (idx - 1) / source_fps if source_fps else idx / 30.0
        t0 = time.perf_counter()
        dets = detector.detect(frame)
        tracker._current_frame = idx
        tracker.update(dets)
        tracks = tracker.get_active_tracks()
        observations = observations_for(estimator, frame, tracks, ts)
        for o in observations:
            total += 1
            track_ids_seen.add(o.track_id)
            if o.head_roi_source == "detected_face":
                detected_face += 1
            elif o.head_roi_source == "detected_haar":
                detected_haar += 1
            elif o.head_roi_source == "estimated_geometric":
                estimated += 1
            if o.measurement_quality in ("medium", "high") and o.orientation_state not in (
                "uncertain",
                "unavailable",
            ):
                reliable += 1
            else:
                insufficient += 1
            for ev in engine.process_observation(o, idx, "probe"):
                events.append(ev.event_code)
        latencies.append((time.perf_counter() - t0) * 1000.0)
        processed += 1
    elapsed = time.perf_counter() - t_start
    cap.release()

    def rate(n):
        return round(n / total, 4) if total else 0.0

    result = {
        "status": "ok",
        "video": os.path.basename(args.video),
        "source_fps": source_fps,
        "processed_frames_sampled": processed,
        "start_frame": args.start_frame,
        "every_n_frames": args.every,
        "method_version": settings.orientation_method_version,
        "mediapipe_available": bool(
            getattr(estimator, "mediapipe_available", False)
            or getattr(estimator, "available", False)
        ),
        "orientation_observations": total,
        "head_roi_detected_face_count": detected_face,
        "head_roi_detected_haar_count": detected_haar,
        "head_roi_estimated_count": estimated,
        "head_roi_detection_rate": rate(detected_face + detected_haar),
        "valid_orientation_observation_count": reliable,
        "valid_orientation_rate": rate(reliable),
        "insufficient_evidence_observation_count": insufficient,
        "distinct_track_ids": len(track_ids_seen),
        "deleted_track_count": len(getattr(tracker, "history", {})),
        "event_counts": {c: events.count(c) for c in sorted(set(events))},
        "processing_fps": round(processed / elapsed, 2) if elapsed else 0,
        "mean_latency_ms": round(statistics.mean(latencies), 1) if latencies else None,
        "p95_latency_ms": (
            round(statistics.quantiles(latencies, n=20)[-1], 1) if len(latencies) >= 20 else None
        ),
        "note": "No labeled ground truth available; precision/recall/F1 not reported.",
    }
    print(json.dumps(result, indent=2))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
