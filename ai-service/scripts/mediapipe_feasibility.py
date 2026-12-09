"""Controlled MediaPipe FaceLandmarker feasibility experiment.

Usage:
  python -m scripts.mediapipe_feasibility --video <path> [--frames 30]
Model resolution order: --model, $MEDIAPIPE_FACE_MODEL_PATH,
ai-service/models/face_landmarker.task, %TEMP%/face_landmarker.task.
The model file is never committed to the repository.
"""

import argparse
import json
import os
import platform
import sys
import time

sys.path.insert(0, os.path.join(os.path.dirname(__file__), ".."))

import cv2  # noqa: E402

from app.orientation.mediapipe_headpose import MediaPipeHeadPoseEstimator  # noqa: E402


def resolve_model(arg: str | None) -> str | None:
    candidates = [
        arg,
        os.environ.get("MEDIAPIPE_FACE_MODEL_PATH"),
        os.path.join(os.path.dirname(__file__), "..", "models", "face_landmarker.task"),
        os.path.expandvars(r"%TEMP%\face_landmarker.task"),
    ]
    for path in candidates:
        if path and os.path.isfile(path):
            return path
    return None


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--video", required=True)
    parser.add_argument("--model", default=None)
    parser.add_argument("--frames", type=int, default=30)
    args = parser.parse_args()

    import mediapipe

    model = resolve_model(args.model)
    result = {
        "python": platform.python_version(),
        "mediapipe_version": getattr(mediapipe, "__version__", "unknown"),
        "model_present": bool(model),
        "video": os.path.basename(args.video),
    }
    if not model:
        result["status"] = "blocked:model_missing"
        print(json.dumps(result, indent=2))
        return 2

    estimator = MediaPipeHeadPoseEstimator(model_path=model)
    result["estimator_available"] = estimator.available
    if not estimator.available:
        result["status"] = f"blocked:{estimator._init_error}"
        print(json.dumps(result, indent=2))
        return 2

    cap = cv2.VideoCapture(args.video)
    if not cap.isOpened():
        result["status"] = "blocked:video_unopenable"
        print(json.dumps(result, indent=2))
        return 2
    times, face_counts, sampled = [], [], 0
    while sampled < args.frames:
        ok, frame = cap.read()
        if not ok:
            break
        frame = cv2.resize(frame, (640, 360))
        start = time.perf_counter()
        faces = estimator.detect_faces(frame)
        times.append((time.perf_counter() - start) * 1000.0)
        face_counts.append(len(faces))
        sampled += 1
    cap.release()
    result.update(
        {
            "status": "ok",
            "frames_sampled": sampled,
            "mean_ms_per_frame": round(sum(times) / len(times), 2) if times else None,
            "max_ms_per_frame": round(max(times), 2) if times else None,
            "frames_with_face_pct": (
                round(100.0 * sum(1 for c in face_counts if c > 0) / len(face_counts), 1)
                if face_counts
                else None
            ),
            "max_faces_in_frame": max(face_counts) if face_counts else 0,
            "note": "Feasibility only; no orientation accuracy claimed without labeled ground truth.",
        }
    )
    print(json.dumps(result, indent=2))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
