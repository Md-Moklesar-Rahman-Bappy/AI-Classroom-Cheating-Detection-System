# Bounding Box Correction

## Root cause
`create_d3_events` produced one union box `min(x_min)…max(x_max)` over all
persons — in classroom footage that is nearly the whole frame, mislabeled as
one person's box. D3's IoU overlap check was computed and then ignored.

## Fixes
- D3 event now stores `person_bboxes[]` + `person_count`; `bbox` is the
  box of the highest-confidence person only. The API exposes both fields.
- Evidence annotator draws **individual** person boxes for D3 plus a scene
  chip (`Scene: N persons (informational)`), top-left, never a union box.
- Dead IoU logic in the D3 rule removed; episode semantics instead.
- `_validate_bbox` rejects invalid/inverted boxes and boxes covering
  >85% of frame area (union-style boxes); coordinates clipped to frame.
- Shared rendering helpers (`app/rendering/boxes.py`): clamped label chips
  with collision avoidance, dashed rectangles for last-known/S3 positions,
  consistent colors across recorded evidence and live renderer.
- Renderer skips stale tracks (`missing>0`); stale positions are never drawn
  as active detections. S3 evidence always dashed gray "Last Known Position —
  not currently detected".

## Coordinates
Detections are in processed-frame pixels (default 640×360, xyxy) end-to-end;
no implicit rescaling is applied between detector, tracker, renderer, and
evidence. Laravel sync continues to validate boxes before persisting.

## Visual verification (recorded run, 2026-12-09)
D3 evidence frame inspected: 5 individual green person boxes, yellow scene
chip, no frame-covering box.
