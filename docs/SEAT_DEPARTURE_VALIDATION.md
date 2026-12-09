# Seat Departure (B4) Validation

## Previous behavior (bug)
`LeavingSeatRule`: absence ≥45 processed frames ⇒ B4. Temporary occlusion,
missed detections, ID switches, leaning out of frame, and detector failure
all produced "Possible Seat Departure" review alerts.

## Corrected behavior (`LeavingSeatRule` + settings)
B4 requires **all** of:
1. A configured seat ROI (`SEAT_REGION_X_MIN/Y_MIN/X_MAX/Y_MAX`, processed-frame px;
   null by default ⇒ B4 never fires).
2. Established occupancy: ≥10 observations with bbox centroid inside the ROI
   (`SEAT_OCCUPANCY_MIN_OBSERVATIONS`).
3. Observed departure: ≥1 later observation with centroid outside the ROI
   after inside observations (`SEAT_DEPARTURE_MIN_OUTSIDE_OBSERVATIONS`).
4. Absence ≥45 processed frames (`LEAVING_ABSENCE_FRAMES`).
5. Not occluded (another track's last bbox IoU >0.25 with this track's),
   no camera-move heuristic trigger, no recent detector failure.

Every B4 carries `seat_validation` counts + `experimental=true`; Laravel caps
B4 priority at **medium**. Return-to-seat resets seat counters. Track loss
without this evidence is S3 (diagnostic) only.

## Validation
Unit: `test_b4_state_machine.py` (missing-alone ⇒ S3 only; ROI path ⇒ exactly
one B4; return resets; occlusion blocks), `test_evidence_annotation.py::test_b4_uses_last_known_position`,
runtime run: **0 B4 events** on footage with no seat ROI configured (previously
such footage produced B4s from tracking loss alone).

## Limitations (honest)
- Single rectangular ROI for all seats; per-seat ROIs not implemented.
- Centroid-in-ROI is a proxy; a person standing beside the seat can satisfy it.
- Occlusion/camera heuristics are simple (IoU overlap; mean-frame-diff >25).
- Legacy B4 rows already in a database predate ROI gating and must be read as
  unvalidated (they still group at capped medium priority).
B4 remains experimental until validated on labeled departure footage.
