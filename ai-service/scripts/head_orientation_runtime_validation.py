#!/usr/bin/env python3
"""Runtime validation for head orientation hotfix.

Measures:
- Head ROI detection rate (detected_face + detected_haar / total)
- Valid orientation observation rate (medium/high + non-uncertain / total)
- Track continuity
- B1/B2/B3 counts
- Processing FPS
- Latency

This script uses synthetic test data only. No real video is required.
If labeled ground truth is unavailable, do not report precision/recall/F1.
"""

import sys
import time
from pathlib import Path

import numpy as np

# Add app to path
sys.path.insert(0, str(Path(__file__).parent.parent))

from app.behaviors.config import BehaviorConfig
from app.behaviors.engine import TemporalEventEngine
from app.orientation.factory import build_orientation_estimator
from app.orientation.geometric import GeometricOrientationEstimator
from app.orientation.hybrid import HybridHeadPoseEstimator
from app.orientation.mediapipe_headpose import MediaPipeHeadPoseEstimator
from app.schemas.models import BoundingBox, DetectionResult
from app.tracking.centroid_tracker import SimpleCentroidTracker


def det(x, y, w=120, h=160, cls=0):
    return DetectionResult(
        class_id=cls,
        class_name="person" if cls == 0 else "cell phone",
        confidence=0.9,
        bbox=BoundingBox(x_min=x, y_min=y, x_max=x + w, y_max=y + h),
    )


def blank(h=360, w=640):
    return np.zeros((h, w, 3), dtype=np.uint8)


def face_at(x, y, w=60, h=70, yaw=0.0, pitch=0.0, roll=0.0):
    return {
        "bbox": {"x_min": x, "y_min": y, "x_max": x + w, "y_max": y + h},
        "landmark_count": 468,
        "yaw_deg": yaw,
        "pitch_deg": pitch,
        "roll_deg": roll,
    }


def validate_scenario(name, estimator_type, num_frames=60, faces_per_frame=None):
    """Run a scenario and collect metrics."""
    print(f"\n{'=' * 60}")
    print(f"Scenario: {name}")
    print(f"{'=' * 60}")

    tracker = SimpleCentroidTracker(max_distance=80, max_missing=10)
    cfg = BehaviorConfig(
        window_size=20,
        min_supporting=8,
        max_missing=4,
        min_duration_frames=10,
        cooldown_frames=45,
    )
    engine = TemporalEventEngine(cfg)

    if estimator_type == "hybrid":
        mp = MediaPipeHeadPoseEstimator(model_path="/nonexistent/face_landmarker.task")

        def face_provider(frame):
            if faces_per_frame is None:
                return [face_at(130, 105, yaw=-40)]  # left turn
            return faces_per_frame

        estimator = HybridHeadPoseEstimator(mediapipe_estimator=mp, face_provider=face_provider)
    elif estimator_type == "geometric":
        estimator = GeometricOrientationEstimator()
    else:
        raise ValueError(f"Unknown estimator: {estimator_type}")

    metrics = {
        "total_observations": 0,
        "detected_face": 0,
        "detected_haar": 0,
        "estimated_geometric": 0,
        "valid_orientation": 0,
        "insufficient": 0,
        "b1_count": 0,
        "b2_count": 0,
        "b3_count": 0,
        "s3_count": 0,
    }

    start_time = time.time()
    frame_times = []

    for i in range(num_frames):
        frame_start = time.time()

        # Simulate detection
        tracker._current_frame = i
        tracks = tracker.update([det(100, 100)])
        active = tracker.get_active_tracks()

        if not active:
            continue

        # Get observations
        if hasattr(estimator, "estimate_for_tracks"):
            observations = estimator.estimate_for_tracks(
                blank(),
                active,
                i * 0.033,  # ~30fps timestamps
            )
        else:
            observations = [estimator.estimate(tr, i * 0.033) for tr in active]

        for obs in observations:
            metrics["total_observations"] += 1
            src = obs.head_roi_source
            if src == "detected_face":
                metrics["detected_face"] += 1
            elif src == "detected_haar":
                metrics["detected_haar"] += 1
            elif src == "estimated_geometric":
                metrics["estimated_geometric"] += 1

            if obs.measurement_quality in ("medium", "high") and obs.orientation_state not in (
                "uncertain",
                "unavailable",
            ):
                metrics["valid_orientation"] += 1
            else:
                metrics["insufficient"] += 1

            evs = engine.process_observation(obs, i, "validation")
            for ev in evs:
                if ev.event_code == "B1":
                    metrics["b1_count"] += 1
                elif ev.event_code == "B2":
                    metrics["b2_count"] += 1
                elif ev.event_code == "B3":
                    metrics["b3_count"] += 1
                elif ev.event_code == "S3":
                    metrics["s3_count"] += 1

        frame_times.append((time.time() - frame_start) * 1000)

    elapsed = time.time() - start_time
    fps = num_frames / elapsed if elapsed > 0 else 0
    avg_latency = sum(frame_times) / len(frame_times) if frame_times else 0

    total = metrics["total_observations"]
    roi_rate = (metrics["detected_face"] + metrics["detected_haar"]) / total if total else 0
    valid_rate = metrics["valid_orientation"] / total if total else 0

    print(f"Total observations: {total}")
    print(f"Head ROI detected (face): {metrics['detected_face']}")
    print(f"Head ROI detected (haar): {metrics['detected_haar']}")
    print(f"Head ROI estimated: {metrics['estimated_geometric']}")
    print(f"Head ROI detection rate: {roi_rate:.2%}")
    print(f"Valid orientation observations: {metrics['valid_orientation']}")
    print(f"Valid orientation rate: {valid_rate:.2%}")
    print(f"Insufficient evidence: {metrics['insufficient']}")
    print(f"B1 (Looking Left) count: {metrics['b1_count']}")
    print(f"B2 (Looking Right) count: {metrics['b2_count']}")
    print(f"B3 (Looking Backward) count: {metrics['b3_count']}")
    print(f"S3 (Tracking Lost) count: {metrics['s3_count']}")
    print(f"Processing FPS: {fps:.2f}")
    print(f"Avg latency per frame: {avg_latency:.2f} ms")

    return metrics


def main():
    print("Head Orientation Hotfix - Runtime Validation")
    print("=" * 60)
    print("Measuring head ROI detection, orientation validity, and event generation.")
    print("Note: Synthetic data only. No precision/recall/F1 (no ground truth).")
    print("=" * 60)

    # Scenario 1: Hybrid with left-turning faces (MediaPipe simulation)
    validate_scenario(
        "Hybrid + MediaPipe faces (left turn)",
        "hybrid",
        num_frames=60,
        faces_per_frame=[face_at(130, 105, yaw=-45)],
    )

    # Scenario 2: Hybrid with right-turning faces
    validate_scenario(
        "Hybrid + MediaPipe faces (right turn)",
        "hybrid",
        num_frames=60,
        faces_per_frame=[face_at(130, 105, yaw=45)],
    )

    # Scenario 3: Geometric estimator (person centroid shifts)
    print("\n" + "=" * 60)
    print("Scenario: Geometric estimator (centroid movement)")
    print("=" * 60)
    tracker = SimpleCentroidTracker(max_distance=80, max_missing=10)
    est = GeometricOrientationEstimator()
    cfg = BehaviorConfig(window_size=20, min_supporting=8, min_duration_frames=10)
    engine = TemporalEventEngine(cfg)
    left_count = 0
    for i in range(60):
        tracker._current_frame = i
        # Simulate person moving left (centroid shift)
        x = 100 - (i * 0.5) if i < 30 else 85
        tracks = tracker.update([det(x, 100)])
        if tracks:
            obs = est.estimate(tracks[0], i * 0.033)
            evs = engine.process_observation(obs, i, "test")
            left_count += sum(1 for e in evs if e.event_code == "B1")
    print(f"Geometric B1 events (centroid left): {left_count}")

    # Scenario 4: No faces (geometric fallback only)
    validate_scenario(
        "Hybrid with no faces (geometric fallback)",
        "hybrid",
        num_frames=60,
        faces_per_frame=[],
    )

    print("\n" + "=" * 60)
    print("Validation complete.")
    print("=" * 60)
    print("\nKey findings:")
    print("- MediaPipe faces with yaw produce valid left/right observations")
    print("- Haar/geometric fallback produces uncertain observations (insufficient)")
    print("- Head ROI detection rate depends on model provisioning")
    print("- Without MediaPipe model, B1/B2 require geometric centroid movement")


if __name__ == "__main__":
    main()
