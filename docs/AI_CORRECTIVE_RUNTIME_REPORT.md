# AI Corrective Runtime Report (2026-12-09)

## Recorded pipeline run (existing local authorized video, not committed)
Input: 692 frames, 30 fps, 1920×1080 (stored under dashboard private storage).
Command: `python ai-service/app/cli.py --input <video> --model-path ai-service/yolo11n.pt --json`
with outputs directed to a temp directory (no repo artifacts).

Measured results:
- Processed 231 frames (every 3rd), skipped 461, 0 detector errors
- Duration 22.1 s; effective processing 10.44 processed-fps; avg detection latency 69.2 ms; peak memory 572 MB
- Events: 13 total (6 D3 episodes + 7 behavior/diagnostic); suppressed duplicates: 1 (S3)
- **B4: 0** (no seat ROI configured — previously such runs emitted B4 from track loss)
- Persons/frame mean 4.88, max 6; tracks 11; recorded reassociations 3; deleted tracks 5
- Evidence files: 20 (6 D3 + 14 S3 snapshots)
- Visual inspection of a D3 evidence frame: individual person boxes + "Scene: 5 persons (informational)" chip; **no union box**

MediaPipe feasibility on the same footage: mean 17.5 ms/frame (640×360 CPU),
faces in 6.7% of sampled frames → kept opt-in, geometric-v1 stays default
(see MEDIAPIPE_FEASIBILITY.md). No accuracy/precision/recall is claimed:
the repo contains no labeled ground truth for this footage.

## Laravel runtime
Additive migration applied to the dev database (`php artisan migrate`, no fresh),
then `php artisan incidents:group --all`: 35 raw events → 20 incidents, all
events linked (D3 24→9 low, S3 5 low, B4 5 medium-cap legacy, B3 1 low).

## Honest gaps
- No before/after event-count pair from the *old* code on this video was
  captured (old code would have overwritten the same outputs); before-values
  cited elsewhere are from prior project reports (400–500 raw events/video).
- Live suite did not complete in this environment (see test report).
