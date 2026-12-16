# Evidence & Event Image Quality Improvement

**Date:** 2026-12-16  
**Scope:** AI-service annotation renderer / evidence image generation (no detection/rule changes)

## Root causes (audited)
- **Tiny fixed typography:** labels used fixed cv2.FONT_HERSHEY_SIMPLEX scale 0.4–0.5, thickness 1 regardless of frame size (hard to read on 640x480 and worse on larger frames).
- **Thin borders:** fixed 1–3px box borders.
- **Low contrast/plain text in some paths:** trigger/unavailable S3/B4 messages were drawn as plain putText (no background chip).
- **No explicit JPEG quality:** evidence saved with OpenCV default imwrite (implicit quality), not an explicit measured choice.
- **Manual label layout duplication:** annotator drew multi-line labels manually; chip helper existed but was not used consistently for fallback messages.
- **Collision handling limited:** chip collision handling existed but fixed sizes; no adaptive spacing.

## Changes made (minimal, verified)
- i-service/app/rendering/boxes.py
  - Added daptive_style(frame_shape) to scale font/thickness/padding/line-gap by frame height (clamped).
  - Improved draw_label_chip: adaptive defaults, stronger contrast (filled bg + dark border), better collision repositioning attempts.
- i-service/app/rendering/renderer.py
  - Uses adaptive box thickness and adaptive chip sizing (removed fixed scale=0.45).
- i-service/app/evidence/annotator.py
  - Uses adaptive typography/thickness/padding/line-gap.
  - Trigger/unavailable S3/B4 messages now rendered as readable label chips (background) instead of plain text.
  - Box thickness adaptive; D3/phone labels use adaptive sizing.
- i-service/app/evidence/manager.py
  - Explicit evidence JPEG quality: IMWRITE_JPEG_QUALITY=95 (clear text/boxes; measured file size acceptable).

## Not changed (integrity preserved)
- Detection coordinates, thresholds, tracking, orientation, temporal rules unchanged.
- Evidence source frame remains the original capture/processed frame passed by pipeline (not low-preview MJPEG frame).
- No historical evidence files overwritten; no DB reset; no private footage committed.
- Existing evidence checksum/storage path behavior preserved.

## Before/after (measured, synthetic authorized frame)
Sample 640x480 annotated B1 event (synthetic blank frame + drawn person region, no private footage):
- Render: ~53 ms (first-run local measurement), output JPEG (q95): 26,037 bytes.
- Small 320x180: 8,537 bytes.
- Adaptive styling increases legibility (larger text/borders/padding) vs previous fixed 0.45/1px.

## Visual validation
- Programmatic sample image generated successfully (640x480 and 320x180). 
- **Not claimed as human GUI-inspected PASS** in this run; recommend opening a generated evidence image in browser/image viewer for final visual sign-off.

## Tests
- python -m pytest tests/test_evidence_annotation.py tests/test_render_metrics.py tests/test_live_preview_stability.py tests/test_live_monitoring_hotfix.py -q => **48 passed**.
- One existing test assertion updated to preserve its real invariant (S3/B4 trigger frame must not draw stale bbox in bbox region) because improved readable chips increased non-bbox red pixels; invariant is now stricter/clearer.

## Remaining limitations
- Full visual GUI inspection by human not completed in this shell run.
- Annotator still uses OpenCV Hershey font (no bundled TTF); adaptive sizing improves readability but not typographic richness.
- No separate derived-image regeneration for historical evidence (would require careful provenance design).
