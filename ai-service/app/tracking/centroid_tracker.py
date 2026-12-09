import math

from ..schemas.models import DetectionResult
from .base import Track, Tracker


def _centroid(bbox):
    return ((bbox.x_min + bbox.x_max) / 2, (bbox.y_min + bbox.y_max) / 2)


def _bbox_dict(bbox) -> dict:
    return {
        "x_min": float(bbox.x_min),
        "y_min": float(bbox.y_min),
        "x_max": float(bbox.x_max),
        "y_max": float(bbox.y_max),
    }


class SimpleCentroidTracker(Tracker):
    """Centroid tracker with an explicit active/stale lifecycle.

    ``update`` still returns every live track for backwards compatibility.
    Callers that feed orientation/temporal rules must use
    :meth:`get_active_tracks` so stale (unmatched) tracks are never treated
    as currently detected. Deleted tracks are archived in ``history`` for
    audit instead of being silently discarded.
    """

    def __init__(self, max_distance: float = 80.0, max_missing: int = 10):
        self.max_distance = max_distance
        self.max_missing = max_missing
        self.next_id = 1
        self.tracks: dict[int, Track] = {}
        self.generations: dict[int, int] = {}
        self.last_seen_frame: dict[int, int] = {}
        self.expiry_frames: int = 90
        self.history: dict[int, dict] = {}
        self.deleted_track_ids: list[int] = []
        self.reassociations: dict[int, int] = {}

    def reset(self) -> None:
        self.tracks.clear()
        self.generations.clear()
        self.last_seen_frame.clear()
        self.history.clear()
        self.deleted_track_ids.clear()
        self.reassociations.clear()
        self.next_id = 1

    def get_generation(self, track_id: int) -> int:
        return self.generations.get(track_id, 1)

    def is_expired(self, track_id: int, current_frame: int) -> bool:
        last = self.last_seen_frame.get(track_id)
        if last is None:
            hist = self.history.get(track_id, {})
            last = hist.get("last_seen_frame")
            if last is None:
                return True
        return (current_frame - last) > self.expiry_frames

    def get_active_tracks(self) -> list[Track]:
        return [t for t in self.tracks.values() if t.missing == 0]

    def get_stale_tracks(self) -> list[Track]:
        return [t for t in self.tracks.values() if t.missing > 0]

    def is_active(self, track_id: int) -> bool:
        tr = self.tracks.get(track_id)
        return tr is not None and tr.missing == 0

    def drain_deleted_track_ids(self) -> list[int]:
        deleted = list(self.deleted_track_ids)
        self.deleted_track_ids.clear()
        return deleted

    def get_history(self, track_id: int) -> dict | None:
        return self.history.get(track_id)

    def _new_track(self, det: DetectionResult, current_frame: int) -> Track:
        tid = self.next_id
        self.next_id += 1
        track = Track(track_id=tid, bbox=det, hits=1, missing=0, age=1)
        self.tracks[tid] = track
        self.last_seen_frame[tid] = current_frame
        cx, cy = _centroid(det.bbox)
        best_old = None
        best_dist = float("inf")
        for old_id, hist in self.history.items():
            if current_frame - int(hist.get("last_seen_frame", 0)) > self.expiry_frames:
                continue
            hb = hist.get("bbox") or {}
            try:
                ocx = (float(hb["x_min"]) + float(hb["x_max"])) / 2
                ocy = (float(hb["y_min"]) + float(hb["y_max"])) / 2
            except Exception:
                continue
            dist = math.hypot(cx - ocx, cy - ocy)
            if dist < best_dist and dist < self.max_distance:
                best_dist = dist
                best_old = old_id
        if best_old is not None:
            self.reassociations[tid] = best_old
            self.generations[tid] = self.generations.get(best_old, 1) + 1
        else:
            self.generations[tid] = 1
        track.generation = self.generations[tid]
        return track

    def update(self, detections: list[DetectionResult]) -> list[Track]:
        person_dets = [d for d in detections if d.class_id == 0]
        current_frame = getattr(self, "_current_frame", 0)
        if not self.tracks:
            for det in person_dets:
                self._new_track(det, current_frame)
            return list(self.tracks.values())

        unmatched_tracks = set(self.tracks.keys())
        # Global greedy assignment over all (track, detection) pairs sorted
        # by centroid distance. The previous detection-order greedy let an
        # early detection steal a track belonging to a later, closer
        # detection, causing avoidable switches with multiple/overlapping
        # persons. Still anonymous (no identity/appearance embedding).
        pairs: list[tuple[float, int, int]] = []
        for di, det in enumerate(person_dets):
            cx, cy = _centroid(det.bbox)
            for tid in list(unmatched_tracks):
                tcx, tcy = _centroid(self.tracks[tid].bbox.bbox)
                dist = math.hypot(cx - tcx, cy - tcy)
                if dist < self.max_distance:
                    pairs.append((dist, tid, di))
        pairs.sort(key=lambda p: (p[0], p[1], p[2]))
        matched_det_idx: set[int] = set()
        for _dist, tid, di in pairs:
            if tid not in unmatched_tracks or di in matched_det_idx:
                continue
            tr = self.tracks[tid]
            tr.bbox = person_dets[di]
            tr.hits += 1
            tr.missing = 0
            tr.age += 1
            self.last_seen_frame[tid] = current_frame
            unmatched_tracks.remove(tid)
            matched_det_idx.add(di)
        unmatched_dets = [det for di, det in enumerate(person_dets) if di not in matched_det_idx]

        for tid in list(unmatched_tracks):
            tr = self.tracks[tid]
            tr.missing += 1
            tr.age += 1
            if tr.missing > self.max_missing:
                self.history[tid] = {
                    "track_id": tid,
                    "bbox": _bbox_dict(tr.bbox.bbox),
                    "last_seen_frame": int(self.last_seen_frame.get(tid, current_frame)),
                    "hits": tr.hits,
                    "age": tr.age,
                    "generation": self.get_generation(tid),
                }
                self.deleted_track_ids.append(tid)
                del self.tracks[tid]

        for det in unmatched_dets:
            self._new_track(det, current_frame)

        return list(self.tracks.values())

    def get_last_known_bbox(self, track_id: int) -> dict | None:
        tr = self.tracks.get(track_id)
        if tr is not None:
            return _bbox_dict(tr.bbox.bbox)
        hist = self.history.get(track_id)
        if hist is not None:
            return dict(hist.get("bbox") or {})
        return None
