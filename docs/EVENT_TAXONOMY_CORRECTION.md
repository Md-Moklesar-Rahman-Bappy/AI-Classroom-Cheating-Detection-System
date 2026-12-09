# Event Taxonomy Correction

No codes were added, removed, or renamed. Semantics were corrected and
documented. Layers: **D** = detection outputs, **B** = temporal behavior
events, **S** = system/diagnostic states. Reviewable incidents are produced
by Laravel grouping, not by emitting codes.

| Code | Name | Layer | Trigger | Min duration / support | Cooldown | Review |
|---|---|---|---|---|---|---|
| D1 | Person Detected | Detection | Person detection exists in taxonomy/rendering (`create_person`); **no emission path in recorded service** | n/a | n/a | Low (informational) |
| D2 | Mobile Phone Detected | Detection | YOLO class 67 passing size/aspect/confidence filters (≥0.40, ≥30×30, area ≥1200) | 1 frame | 30 frames | Grouped; priority by evidence quality |
| D3 | Multiple Persons Detected | Detection | ≥2 persons; emitted **once per episode** (count drops below threshold then rises, or count changes after cooldown) | 1 frame | 90 frames | **Informational — always low priority, `requires_review=False`** |
| B1 | Repeated Looking Left | Behavior | geometric/mediapipe `left` sustained in window | window 15, ≥8 supporting, ≥10 frames | 45 frames | Grouped; priority by quality |
| B2 | Repeated Looking Right | Behavior | `right` sustained | as B1 | 45 | as B1 |
| B3 | Looking Backward | Behavior | `backward` sustained (**weak heuristic**; see HEAD_POSE_METHOD.md) | window 15, ≥4 supporting (rule-specific), ≥10 frames | 45 | as B1 |
| B4 | Possible Seat Departure | Behavior (experimental) | Seat ROI configured **and** ≥10 inside-ROI observations **and** ≥1 observed outside-ROI observation **and** absence ≥45 frames; blocked by occlusion/camera-move/detector-failure flags | 10 occupancy obs | 45 | **Capped medium**; never "confirmed departure" |
| B5 | Excessive Head Movement | Behavior | ≥4 direction switches in 15-frame window | window 15 | 45 | Grouped; by quality |
| S1 | Normal | System | Taxonomy/rendering only; no emission path | n/a | n/a | Low |
| S2 | Insufficient Evidence | System | Taxonomy/rendering + `is_insufficient` predicate; no standalone emission | n/a | n/a | Low/diagnostic |
| S3 | Tracking Lost | System | Absence ≥15 frames | 15 frames | 30 | **Diagnostic — always low priority** |

Uncertainty: orientation `uncertain`/`unavailable` observations never force a
behavior label; temporal buffers reset after a >120-processed-frame gap so
unrelated observations are never combined. Confidence on an event is the
detector confidence where applicable — it is **not** a cheating probability
and not temporal evidence quality (Laravel computes those separately).
