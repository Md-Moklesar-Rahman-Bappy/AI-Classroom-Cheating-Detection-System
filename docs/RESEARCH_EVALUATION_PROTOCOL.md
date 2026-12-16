# Research Evaluation Protocol — 2026-12-13

How this system may and may not be evaluated. Written to prevent unsupported
accuracy claims: **the repository contains no labeled ground-truth dataset**
(`research/` holds protocols, templates, and checker scripts — no annotated
frames), so no precision/recall/F1/mAP number is reported anywhere until
ground truth exists under the split policy in `research/DATASET_SPLIT_POLICY.md`.

## Evaluation layers (keep separate)

1. **Functional correctness** — does the pipeline run end-to-end and persist
   what it claims? Verified by automated tests and scripted runtime runs
   (e.g., `docs/FINAL_REAL_WORLD_VALIDATION.md`). PASS/FAIL per behaviour.
2. **Detection quality** (person/phone YOLO) — requires per-frame bounding-box
   ground truth on held-out footage. **NOT EVALUATED**: no labeled frames, so
   only functional evidence exists (detections occur on authorized footage;
   latencies measured). Any future claim must name the dataset version, split,
   and annotation protocol (`research/ANNOTATION_GUIDE.md`).
3. **Tracking quality** — requires identity ground truth over time. **NOT
   EVALUATED**: tracker ID counts were observed without fragmentation in
   sampled windows, but ID-switch/IDF1 claims need labeled tracks.
4. **Head-pose / orientation quality** — requires angle or discrete-direction
   ground truth per face. **NOT EVALUATED**: MediaPipe availability rates were
   measured on footage (angle-dependent; see master audit), and the estimator
   correctly reports `uncertain` instead of guessing when no face/pose is
   found, but yaw/pitch error is unmeasured.
5. **Temporal behaviour rules (B1–B4)** — require event-level ground truth
   (start/end times + type). **NOT EVALUATED**. Rules are unit-tested for
   state-machine behaviour on synthetic observation streams; firing on real
   footage is reported as system output, never as correctness.
6. **Runtime performance** — measured on the named host, reported with the
   host: live ~13–14.6 FPS processing/preview, 69–88 ms latency (i5-14500,
   7.7 GB RAM, CPU-only); recorded YOLO median 55–76 ms/frame depending on
   footage. These are environment-specific observations, not guarantees.
7. **Human review** — the system's outputs are *observations for a human
   reviewer*, not misconduct determinations. Review decisions are recorded
   with audit trail; inter-rater agreement would be needed before any
   human-vs-system accuracy statement, and none is claimed.

## Model and configuration under evaluation

- Detector: `yolo11n.pt` (local SHA-256 `0ebbc80d…`; verify per install —
  downloads may vary), COCO classes restricted at runtime (person = 0,
  phone = 67), confidence 0.25 (phone-specific threshold 0.40 in settings),
  NMS IoU 0.45.
- Preprocessing (recorded): aspect-preserving letterbox to 640x360 since
  2026-12-13 (`6a6cf48`); live path separate (320x180 preview).
- Head pose: MediaPipe Face Landmarker `face_landmarker.task` (SHA-pinned,
  gitignored under `ai-service/models/`, see
  `docs/MEDIAPIPE_RUNTIME_VALIDATION.md`); geometric fallback when absent.
- Temporal rules: `hybrid-v1` behaviour config versioned in job metadata
  (`config_version`/`method_version` persisted per job in Laravel
  `remote_output_metadata`), so future evaluations can segment results by
  configuration.

## 2026-12-16 validation note
- Live inference fix was validated on real webcam for **functional** processing (frames processed/preview/person detections/stop/restart). This is not accuracy evaluation.
- Browser visual authenticated live-monitoring and MediaPipe head-pose accuracy remain unevaluated (no credentials/consenting participant/ground truth). Torch/torchvision permanent package compatibility not installation-validated.

## Datasets actually used so far (provenance)

| Footage | Use | Limits |
|---|---|---|
| Repository test videos (`ai-service/storage/`, student-exam 1080p; classroom-e2e portrait) | Pipeline/component smoke validation, runtime E2E | No labels; unknown consent/collection provenance beyond project authorization; never used for accuracy |
| Webcam (AiO PC, DSHOW #0) | Live pipeline validation | Near-black during probes; no subject; detection untested in this condition |

Future evaluation footage must follow `research/DATA_COLLECTION_PROTOCOL.md`
(consent, camera conditions recorded: device, resolution, lighting, angle,
distance, subject count) and be registered in `research/manifests/` with a
dataset card before any metric is computed.

## Reporting rules

- Report sample sizes with every rate (e.g., "MediaPipe face in 10/284
  observations", never bare percentages).
- Separate "system emitted X" from "X is correct" — the former is measured,
  the latter requires ground truth.
- Head movement alone is an observation, never a misconduct finding.
- State host, model checksum, thresholds, and config versions with results.
- Mark untested areas **NOT TESTED** rather than omitting them.

## Current status (2026-12-13)

Functional/runtime validation: complete (see
`docs/FINAL_REAL_WORLD_VALIDATION.md`). Detection/tracking/pose/event accuracy:
**NOT TESTED** (no ground truth exists yet). Runtime performance: measured on
the i5-14500 AiO host (above). Classification: Research Prototype.
