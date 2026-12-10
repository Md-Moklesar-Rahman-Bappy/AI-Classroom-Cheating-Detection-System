import sys
import threading
import time
from typing import Callable, Iterator

import cv2
import numpy as np

from ..core.logging import get_logger
from .base import FramePacket, InputSource, VideoMetadata

logger = get_logger(__name__)


class CameraOpenError(ValueError):
    """Webcam open failure carrying a safe, non-sensitive error code."""

    def __init__(self, message: str, code: str):
        super().__init__(message)
        self.code = code
        self.safe_code = code


def _is_valid_frame(frame) -> bool:
    return (
        isinstance(frame, np.ndarray)
        and frame.size > 0
        and frame.ndim == 3
        and frame.shape[0] > 0
        and frame.shape[1] > 0
        and frame.shape[2] >= 3
    )


def default_backends() -> list[tuple[int, str]]:
    if sys.platform.startswith("win"):
        return [(cv2.CAP_DSHOW, "DSHOW"), (cv2.CAP_MSMF, "MSMF"), (cv2.CAP_ANY, "ANY")]
    return [(cv2.CAP_ANY, "ANY")]


def _default_factory(index: int, backend: int):
    return cv2.VideoCapture(index, backend)


class WebcamInput(InputSource):
    def __init__(
        self,
        device_index: int = 0,
        backends: list[tuple[int, str]] | None = None,
        capture_factory: Callable[[int, int], object] | None = None,
        probe_attempts: int = 15,
        probe_sleep_seconds: float = 0.1,
        max_consecutive_failures: int = 30,
    ):
        if isinstance(device_index, bool) or not isinstance(device_index, int) or device_index < 0:
            raise CameraOpenError(
                "Invalid camera index: must be a non-negative integer",
                "camera_invalid_index",
            )
        self.device_index = device_index
        self._backends = backends if backends is not None else default_backends()
        self._factory = capture_factory or _default_factory
        self.probe_attempts = max(1, probe_attempts)
        self.probe_sleep_seconds = probe_sleep_seconds
        self.max_consecutive_failures = max(1, max_consecutive_failures)
        self.cap = None
        self._meta: VideoMetadata | None = None
        self.backend_name: str | None = None
        self._opened = False
        self._closed = False
        self._pending_frame = None
        self._lock = threading.Lock()

    @property
    def camera_opened(self) -> bool:
        return self._opened and self.cap is not None

    def open(self) -> None:
        if self.cap is not None:
            self.close()
        self._closed = False
        opened_any = False
        factory_raised = False
        for backend_id, backend_name in self._backends:
            cap = None
            try:
                cap = self._factory(self.device_index, backend_id)
            except Exception as exc:
                factory_raised = True
                logger.warning(
                    "webcam factory failed backend=%s error_type=%s",
                    backend_name,
                    type(exc).__name__,
                )
                continue
            if cap is None or not cap.isOpened():
                if cap is not None:
                    try:
                        cap.release()
                    except Exception:
                        pass
                continue
            opened_any = True
            try:
                cap.set(cv2.CAP_PROP_BUFFERSIZE, 1)
            except Exception:
                pass
            frame = self._probe_frame(cap)
            if frame is None:
                try:
                    cap.release()
                except Exception:
                    pass
                continue
            self.cap = cap
            self.backend_name = backend_name
            self._pending_frame = frame
            self._opened = True
            h, w = int(frame.shape[0]), int(frame.shape[1])
            try:
                prop_w = int(cap.get(cv2.CAP_PROP_FRAME_WIDTH)) or w
                prop_h = int(cap.get(cv2.CAP_PROP_FRAME_HEIGHT)) or h
                fps = float(cap.get(cv2.CAP_PROP_FPS) or 30.0)
            except Exception:
                prop_w, prop_h, fps = w, h, 30.0
            self._meta = VideoMetadata(
                width=prop_w or w,
                height=prop_h or h,
                fps=fps if fps > 0 else 30.0,
                frame_count=-1,
                codec="raw",
                duration_seconds=0.0,
            )
            logger.info(
                "Opened webcam index=%s backend=%s w=%s h=%s",
                self.device_index,
                backend_name,
                self._meta.width,
                self._meta.height,
            )
            return
        if opened_any:
            raise CameraOpenError(
                "Camera opened but no frames were received; it may be reserved by another app",
                "camera_no_frames",
            )
        if factory_raised:
            raise CameraOpenError(
                "Camera device unavailable for the requested index",
                "camera_unavailable",
            )
        raise CameraOpenError(
            "Cannot open webcam; it may be in use by another app or unavailable",
            "camera_busy",
        )

    def _probe_frame(self, cap):
        for attempt in range(self.probe_attempts):
            if self._closed:
                return None
            try:
                ok, frame = cap.read()
            except Exception:
                ok, frame = False, None
            if ok and _is_valid_frame(frame):
                return frame
            if attempt + 1 < self.probe_attempts:
                time.sleep(self.probe_sleep_seconds)
        return None

    def metadata(self) -> VideoMetadata:
        if self._meta is None:
            raise RuntimeError("Webcam not opened")
        return self._meta

    def frames(self) -> Iterator[FramePacket]:
        if self.cap is None:
            raise RuntimeError("Webcam not opened")
        idx = 0
        start = time.monotonic()
        consecutive_failures = 0
        if self._pending_frame is not None:
            frame = self._pending_frame
            self._pending_frame = None
            yield FramePacket(
                frame=frame, frame_index=idx, timestamp_seconds=time.monotonic() - start
            )
            idx += 1
        while not self._closed:
            try:
                ok, frame = self.cap.read()
            except Exception:
                ok, frame = False, None
            if not ok or not _is_valid_frame(frame):
                consecutive_failures += 1
                if consecutive_failures >= self.max_consecutive_failures:
                    logger.warning(
                        "webcam index=%s stopping after %s consecutive failed reads",
                        self.device_index,
                        consecutive_failures,
                    )
                    break
                time.sleep(0.05)
                continue
            consecutive_failures = 0
            yield FramePacket(
                frame=frame, frame_index=idx, timestamp_seconds=time.monotonic() - start
            )
            idx += 1

    def close(self) -> None:
        with self._lock:
            self._closed = True
            self._opened = False
            self._pending_frame = None
            cap, self.cap = self.cap, None
            if cap is not None:
                try:
                    cap.release()
                except Exception:
                    pass
                logger.info("Released webcam index=%s", self.device_index)
