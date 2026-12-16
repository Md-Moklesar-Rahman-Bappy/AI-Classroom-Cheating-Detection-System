import cv2

PERSON_COLOR = (0, 200, 0)
ORIENTATION_COLOR = (255, 128, 0)
# BGR azure-blue used for the head ROI in both renderers.
HEAD_ROI_COLOR = (255, 128, 0)
HEAD_ROI_DETECTED_SOURCES = ("detected_face", "detected_haar")
ACCUMULATING_COLOR = (0, 215, 255)
INCIDENT_COLOR = (0, 0, 255)
TRACKING_LOST_COLOR = (160, 160, 160)
PHONE_COLOR = (255, 0, 255)
UNCERTAIN_COLOR = (180, 180, 180)
SCENE_COLOR = (0, 255, 255)
FONT = cv2.FONT_HERSHEY_SIMPLEX


def adaptive_style(frame_shape, base_scale=0.5, base_thickness=1):
    """Return (scale, thickness, pad, line_gap) tuned to frame size for readability."""
    h = int(frame_shape[0]) if frame_shape is not None else 360
    # Reference 360p; scale up for larger frames, clamp for very small.
    factor = max(0.75, min(2.2, h / 360.0))
    scale = max(0.42, min(1.1, base_scale * factor))
    thickness = max(1, min(3, int(round(base_thickness * factor))))
    pad = max(4, int(round(4 * factor)))
    line_gap = max(2, int(round(3 * factor)))
    return scale, thickness, pad, line_gap


def draw_dashed_rectangle(frame, x1, y1, x2, y2, color, thickness=2, dash=9, gap=6):
    h, w = frame.shape[:2]
    x1, y1 = max(0, int(x1)), max(0, int(y1))
    x2, y2 = min(w - 1, int(x2)), min(h - 1, int(y2))
    if x2 <= x1 or y2 <= y1:
        return frame

    def _segment(p1, p2):
        cv2.line(frame, p1, p2, color, thickness, cv2.LINE_AA)

    x = x1
    while x < x2:
        _segment((x, y1), (min(x + dash, x2), y1))
        _segment((x, y2), (min(x + dash, x2), y2))
        x += dash + gap
    y = y1
    while y < y2:
        _segment((x1, y), (x1, min(y + dash, y2)))
        _segment((x2, y), (x2, min(y + dash, y2)))
        y += dash + gap
    return frame


def draw_head_roi(frame, bbox, source=None, thickness=2):
    """Draw head ROI: solid blue when detected, dashed blue when estimated.

    An estimated (geometric, top-of-person-box) ROI must never look like a
    confirmed detection, hence the dashed style.
    """
    if not isinstance(bbox, dict):
        return frame
    try:
        x1, y1 = int(float(bbox["x_min"])), int(float(bbox["y_min"]))
        x2, y2 = int(float(bbox["x_max"])), int(float(bbox["y_max"]))
    except Exception:
        return frame
    h, w = frame.shape[:2]
    x1, y1 = max(0, x1), max(0, y1)
    x2, y2 = min(w - 1, x2), min(h - 1, y2)
    if x2 <= x1 or y2 <= y1:
        return frame
    if source in HEAD_ROI_DETECTED_SOURCES:
        cv2.rectangle(frame, (x1, y1), (x2, y2), HEAD_ROI_COLOR, thickness)
    else:
        draw_dashed_rectangle(frame, x1, y1, x2, y2, HEAD_ROI_COLOR, thickness)
    return frame


def clamp_chip_origin(frame_shape, x, y_top, text_w, text_h, pad=4):
    h, w = frame_shape[:2]
    box_w = int(text_w + pad * 2)
    box_h = int(text_h + pad * 2)
    lx = max(0, min(int(x), max(0, w - box_w - 2)))
    ly = max(0, min(int(y_top), max(0, h - box_h - 2)))
    return lx, ly, box_w, box_h


def draw_label_chip(
    frame,
    x,
    y_top,
    label,
    color,
    scale=None,
    thickness=None,
    pad=None,
    occupied=None,
    text_color=(255, 255, 255),
):
    font = FONT
    if scale is None or thickness is None or pad is None:
        ds, dt, dp, _ = adaptive_style(frame.shape)
        scale = ds if scale is None else scale
        thickness = dt if thickness is None else thickness
        pad = dp if pad is None else pad
    (tw, th), baseline = cv2.getTextSize(label, font, scale, thickness)
    lx, ly, box_w, box_h = clamp_chip_origin(frame.shape, x, y_top, tw, th, pad)
    if occupied is not None:
        h = frame.shape[0]
        attempts = 0
        while (
            any(rects_overlap((lx, ly, lx + box_w, ly + box_h), o) for o in occupied)
            and attempts < 12
        ):
            ly += box_h + 2
            if ly + box_h > h - 2:
                # try above original position
                ly = max(0, int(y_top) - (attempts + 1) * (box_h + 2))
                if ly <= 0:
                    ly = max(0, h - box_h - 2)
                    break
            attempts += 1
    # filled background + dark border for contrast
    cv2.rectangle(frame, (lx, ly), (lx + box_w, ly + box_h), color, -1)
    cv2.rectangle(frame, (lx, ly), (lx + box_w, ly + box_h), (0, 0, 0), 1)
    cv2.putText(
        frame,
        label,
        (lx + pad, ly + pad + th),
        font,
        scale,
        text_color,
        thickness,
        cv2.LINE_AA,
    )
    return (lx, ly, lx + box_w, ly + box_h)


def rects_overlap(a, b) -> bool:
    return not (a[2] <= b[0] or b[2] <= a[0] or a[3] <= b[1] or b[3] <= a[1])


def place_label(frame_shape, x, y_top, text_w, text_h, occupied, pad=4):
    lx, ly, box_w, box_h = clamp_chip_origin(frame_shape, x, y_top, text_w, text_h, pad)
    h = frame_shape[0]
    candidate = (lx, ly, lx + box_w, ly + box_h)
    attempts = 0
    while any(rects_overlap(candidate, other) for other in occupied) and attempts < 8:
        ly += box_h + 2
        if ly + box_h > h - 2:
            ly = max(0, h - box_h - 2)
            candidate = (lx, ly, lx + box_w, ly + box_h)
            break
        candidate = (lx, ly, lx + box_w, ly + box_h)
        attempts += 1
    occupied.append(candidate)
    return lx, ly, box_w, box_h
