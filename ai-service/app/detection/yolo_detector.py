import hashlib
from pathlib import Path

import numpy as np

from ..core.logging import get_logger
from ..schemas.models import BoundingBox, DetectionResult
from .base import ObjectDetector

logger = get_logger(__name__)

COCO_NAMES = {0: "person", 67: "cell phone"}


def _patch_ultralytics_warmup_for_broken_torchvision() -> None:
    """Work around a broken torchvision install breaking Ultralytics warmup.

    Ultralytics warmup imports torchvision on non-end2end models to register
    torchvision NMS. On CPU-only inference the warmup forward/NMS block is
    skipped anyway, but the unconditional import still runs. If torchvision is
    installed but binary-incompatible with the active torch build (e.g.
    mismatched torch/torchvision wheels), that import raises at runtime and
    prevents every detection call. We keep the original warmup behaviour and
    only fall back when the torchvision import fails.
    """
    try:
        from ultralytics.nn.autobackend import AutoBackend
    except Exception:
        return

    if getattr(AutoBackend.warmup, "__name__", "") == "_safe_warmup":
        return

    original = AutoBackend.warmup

    def _safe_warmup(self, imgsz=(1, 3, 640, 640), im=None):
        try:
            return original(self, imgsz=imgsz, im=im)
        except (ImportError, RuntimeError, OSError) as exc:
            msg = str(exc).lower()
            if "torchvision" in msg or "nms does not exist" in msg:
                logger.warning(
                    "Ultralytics warmup skipped torchvision-dependent step due to broken torchvision import: %s",
                    type(exc).__name__,
                )
                # The warmup forward/NMS is only executed for GPU/triton
                # paths; for the common CPU path this is a safe no-op.
                if self.device.type != "cpu" and self.format != "triton":
                    logger.warning("CPU warmup fallback not applied for non-CPU device")
                return None
            raise

    AutoBackend.warmup = _safe_warmup  # type: ignore[assignment]


class UltralyticsDetector(ObjectDetector):
    def __init__(
        self,
        model_path: str = "yolo11n.pt",
        conf: float = 0.25,
        iou: float = 0.45,
        imgsz: int = 640,
        allowed_classes: list[int] | None = None,
    ):
        self.model_path = model_path
        self.conf = conf
        self.iou = iou
        self.imgsz = imgsz
        self.allowed = set(allowed_classes or [0, 67])
        self.model = None
        self.checksum: str | None = None
        self._load()

    def _checksum_file(self, p: Path) -> str | None:
        try:
            h = hashlib.sha256()
            with open(p, "rb") as f:
                for chunk in iter(lambda: f.read(8192), b""):
                    h.update(chunk)
            return h.hexdigest()
        except Exception:
            return None

    def _load(self) -> None:
        try:
            from ultralytics import YOLO

            _patch_ultralytics_warmup_for_broken_torchvision()
            p = Path(self.model_path)
            if p.exists():
                self.checksum = self._checksum_file(p)
            self.model = YOLO(self.model_path)
            logger.info(f"Loaded model {self.model_path} checksum={self.checksum}")
        except Exception as e:
            logger.error(f"Failed to load model {self.model_path}: {e}")
            self.model = None
            raise

    def is_loaded(self) -> bool:
        return self.model is not None

    def detect(self, frame: np.ndarray) -> list[DetectionResult]:
        if self.model is None:
            raise RuntimeError("Model not loaded")
        results = self.model.predict(
            frame, conf=self.conf, iou=self.iou, imgsz=self.imgsz, verbose=False
        )
        out: list[DetectionResult] = []
        for r in results:
            boxes = r.boxes
            if boxes is None:
                continue
            for box in boxes:
                cls = int(box.cls.item())
                if cls not in self.allowed:
                    continue
                conf = float(box.conf.item())
                x1, y1, x2, y2 = [float(v) for v in box.xyxy[0].tolist()]
                out.append(
                    DetectionResult(
                        class_id=cls,
                        class_name=COCO_NAMES.get(cls, str(cls)),
                        confidence=conf,
                        bbox=BoundingBox(x_min=x1, y_min=y1, x_max=x2, y_max=y2),
                    )
                )
        return out
