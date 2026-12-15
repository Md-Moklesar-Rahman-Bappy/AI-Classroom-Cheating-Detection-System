"""Configurable MJPEG preview profiles (aspect-preserving, AI-isolated).

Preview is derived *after* detection/tracking/orientation/rendering on the
full-resolution annotated frame. Changing a profile never touches the
capture source, detector input, thresholds, tracker or head-ROI geometry:
boxes are drawn at capture resolution first, then the finished frame is
letterboxed into the profile canvas, so box/ROI/track-label positions stay
aligned under a single uniform scale + offset.
"""

import time
from dataclasses import dataclass

import cv2
import numpy as np

DEFAULT_PREVIEW_PROFILE = "low"


@dataclass(frozen=True)
class PreviewProfile:
    name: str
    width: int
    height: int
    jpeg_quality: int

    @property
    def label(self) -> str:
        return f"{self.width}x{self.height}"

    def as_dict(self) -> dict:
        return {
            "name": self.name,
            "width": self.width,
            "height": self.height,
            "resolution": self.label,
            "jpeg_quality": self.jpeg_quality,
        }


PREVIEW_PROFILES: dict[str, PreviewProfile] = {
    "low": PreviewProfile("low", 320, 180, 80),
    "medium": PreviewProfile("medium", 480, 360, 82),
    "high": PreviewProfile("high", 640, 480, 85),
}

_PROFILE_ALIASES = {
    "": "low",
    "default": "low",
    "320x180": "low",
    "480x360": "medium",
    "640x480": "high",
}


def resolve_preview_profile(value=None) -> PreviewProfile:
    """Lenient resolver for stored/default values: unknown -> default low."""
    if value is None:
        return PREVIEW_PROFILES[DEFAULT_PREVIEW_PROFILE]
    if isinstance(value, PreviewProfile):
        return value
    key = str(value).strip().lower()
    key = _PROFILE_ALIASES.get(key, key)
    return PREVIEW_PROFILES.get(key, PREVIEW_PROFILES[DEFAULT_PREVIEW_PROFILE])


def normalize_preview_profile(value) -> PreviewProfile:
    """Strict resolver for API input: invalid values raise ValueError."""
    if value is None or (isinstance(value, str) and not value.strip()):
        raise ValueError("preview_profile is required")
    if isinstance(value, PreviewProfile):
        return value
    key = str(value).strip().lower()
    key = _PROFILE_ALIASES.get(key, key)
    profile = PREVIEW_PROFILES.get(key)
    if profile is None:
        raise ValueError("preview_profile must be one of: low, medium, high")
    return profile


def letterbox_transform(src_w: int, src_h: int, profile: PreviewProfile | str):
    """(scale, offset_x, offset_y, scaled_w, scaled_h) preserving aspect."""
    p = resolve_preview_profile(profile)
    src_w, src_h = max(1, int(src_w)), max(1, int(src_h))
    scale = min(p.width / src_w, p.height / src_h)
    scaled_w = max(1, int(round(src_w * scale)))
    scaled_h = max(1, int(round(src_h * scale)))
    offset_x = (p.width - scaled_w) // 2
    offset_y = (p.height - scaled_h) // 2
    return scale, offset_x, offset_y, scaled_w, scaled_h


def letterbox_resize(frame: np.ndarray, profile: PreviewProfile | str) -> np.ndarray:
    """Resize into exactly the profile canvas with black letterbox bars."""
    p = resolve_preview_profile(profile)
    if frame is None or getattr(frame, "size", 0) == 0:
        raise ValueError("frame is empty")
    src_h, src_w = int(frame.shape[0]), int(frame.shape[1])
    _, off_x, off_y, scaled_w, scaled_h = letterbox_transform(src_w, src_h, p)
    interp = cv2.INTER_AREA if (scaled_w < src_w or scaled_h < src_h) else cv2.INTER_LINEAR
    resized = cv2.resize(frame, (scaled_w, scaled_h), interpolation=interp)
    if resized.ndim == 2:
        resized = cv2.cvtColor(resized, cv2.COLOR_GRAY2BGR)
    canvas = np.zeros((p.height, p.width, 3), dtype=np.uint8)
    canvas[off_y : off_y + scaled_h, off_x : off_x + scaled_w] = resized[:, :, :3]
    return canvas


def map_point_to_preview(
    x: float, y: float, src_w: int, src_h: int, profile
) -> tuple[float, float]:
    scale, off_x, off_y, _, _ = letterbox_transform(src_w, src_h, profile)
    return (float(x) * scale + off_x, float(y) * scale + off_y)


def map_bbox_to_preview(bbox, src_w: int, src_h: int, profile) -> dict:
    """Map capture-space bbox (dict or x_min.. object) into preview space."""
    p = resolve_preview_profile(profile)
    if isinstance(bbox, dict):
        x1, y1, x2, y2 = bbox["x_min"], bbox["y_min"], bbox["x_max"], bbox["y_max"]
    else:
        x1, y1, x2, y2 = bbox.x_min, bbox.y_min, bbox.x_max, bbox.y_max
    mx1, my1 = map_point_to_preview(x1, y1, src_w, src_h, p)
    mx2, my2 = map_point_to_preview(x2, y2, src_w, src_h, p)
    return {
        "x_min": min(max(0.0, mx1), float(p.width)),
        "y_min": min(max(0.0, my1), float(p.height)),
        "x_max": min(max(0.0, mx2), float(p.width)),
        "y_max": min(max(0.0, my2), float(p.height)),
    }


def encode_preview_jpeg(frame: np.ndarray, profile) -> tuple[bytes, float]:
    """Letterbox + JPEG-encode. Returns (bytes, encode_latency_ms incl. resize)."""
    p = resolve_preview_profile(profile)
    t0 = time.perf_counter()
    canvas = letterbox_resize(frame, p)
    ok, jpeg = cv2.imencode(".jpg", canvas, [int(cv2.IMWRITE_JPEG_QUALITY), int(p.jpeg_quality)])
    latency_ms = (time.perf_counter() - t0) * 1000.0
    if not ok or jpeg is None:
        raise ValueError("preview_encode_failed")
    return jpeg.tobytes(), latency_ms
