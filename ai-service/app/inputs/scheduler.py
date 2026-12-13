from typing import Iterator

import cv2
import numpy as np

from .base import FramePacket


class FrameScheduler:
    def __init__(
        self,
        process_every_n_frames: int = 3,
        target_width: int = 640,
        target_height: int = 360,
    ):
        if process_every_n_frames < 1:
            raise ValueError("process_every_n_frames must be >=1")
        self.n = process_every_n_frames
        self.tw = target_width
        self.th = target_height

    def should_process(self, frame_index: int) -> bool:
        return frame_index % self.n == 0

    def letterbox_params(self, src_w: int, src_h: int) -> tuple[float, int, int, int, int]:
        """Aspect-preserving fit into the target size.

        Returns ``(scale, pad_x, pad_y, new_w, new_h)``: the source is scaled
        by ``scale`` to ``new_w x new_h`` and centred with ``pad_x``/``pad_y``
        black padding. For a source that already matches the target aspect
        ratio this degenerates to a plain resize with zero padding, so the
        common 16:9 classroom path is unchanged; portrait/square/4:3 sources
        are no longer squished (which previously broke YOLO/MediaPipe geometry).
        """
        scale = min(self.tw / src_w, self.th / src_h)
        new_w = max(1, round(src_w * scale))
        new_h = max(1, round(src_h * scale))
        pad_x = (self.tw - new_w) // 2
        pad_y = (self.th - new_h) // 2
        return scale, pad_x, pad_y, new_w, new_h

    def preprocess(self, frame: np.ndarray) -> np.ndarray:
        h, w = frame.shape[:2]
        if w == self.tw and h == self.th:
            return frame
        _, pad_x, pad_y, new_w, new_h = self.letterbox_params(w, h)
        resized = cv2.resize(frame, (new_w, new_h))
        if pad_x == 0 and pad_y == 0 and new_w == self.tw and new_h == self.th:
            return resized
        if frame.ndim == 3:
            canvas = np.zeros((self.th, self.tw, frame.shape[2]), dtype=frame.dtype)
        else:
            canvas = np.zeros((self.th, self.tw), dtype=frame.dtype)
        canvas[pad_y : pad_y + new_h, pad_x : pad_x + new_w] = resized
        return canvas

    def filter(self, packets: Iterator[FramePacket]) -> Iterator[FramePacket]:
        for p in packets:
            if self.should_process(p.frame_index):
                p.frame = self.preprocess(p.frame)
                yield p
