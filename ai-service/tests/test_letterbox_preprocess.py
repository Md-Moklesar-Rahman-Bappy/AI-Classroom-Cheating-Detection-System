"""Aspect-ratio-preserving letterbox preprocessing regression tests.

Previously ``FrameScheduler.preprocess`` force-resized every frame to the
640x360 target, squishing portrait (and other non-16:9) sources and corrupting
detector/tracker/head-pose geometry. These tests pin the letterbox behaviour:
the source aspect is preserved, content is centred, and the common 16:9 path
is byte-equivalent to a plain resize.
"""

import cv2
import numpy as np

from app.inputs.scheduler import FrameScheduler


def _sched():
    return FrameScheduler(process_every_n_frames=1, target_width=640, target_height=360)


def test_portrait_is_letterboxed_not_squished():
    sched = _sched()
    frame = np.full((640, 360, 3), 200, dtype=np.uint8)  # portrait 9:16
    out = sched.preprocess(frame)
    assert out.shape == (360, 640, 3)
    # Content occupies the centre column band only; sides are padding (black).
    assert np.all(out[:, :50] == 0)
    assert np.all(out[:, -50:] == 0)
    assert np.all(out[:, 320] == 200)


def test_portrait_marker_aspect_preserved():
    sched = _sched()
    frame = np.zeros((1280, 720, 3), dtype=np.uint8)
    # Truly square source marker: 360x360 px at (180..539, 460..819).
    cv2.rectangle(frame, (180, 460), (539, 819), (255, 255, 255), -1)
    out = sched.preprocess(frame)
    scale, pad_x, pad_y, new_w, new_h = sched.letterbox_params(720, 1280)
    ys, xs = np.where(out[:, :, 0] > 0)
    assert len(xs) > 0
    rendered_w = xs.max() - xs.min() + 1
    rendered_h = ys.max() - ys.min() + 1
    # Marker stays square (equal x/y scaling); squishing would halve one axis.
    assert abs(rendered_w - rendered_h) <= 2
    assert xs.min() >= pad_x and ys.min() >= pad_y
    assert abs(rendered_w - round(360 * scale)) <= 2


def test_landscape_16x9_fills_frame_without_padding():
    sched = _sched()
    frame = np.full((720, 1280, 3), 90, dtype=np.uint8)
    out = sched.preprocess(frame)
    assert out.shape == (360, 640, 3)
    assert np.all(out == 90)  # no black bars anywhere


def test_square_is_centred_with_side_padding():
    sched = _sched()
    frame = np.full((480, 480, 3), 120, dtype=np.uint8)
    out = sched.preprocess(frame)
    scale, pad_x, pad_y, new_w, new_h = sched.letterbox_params(480, 480)
    assert pad_y == 0 and pad_x == 140
    assert new_w == 360 and new_h == 360
    assert np.all(out[:, :pad_x] == 0)
    assert np.all(out[:, pad_x] == 120)


def test_4x3_gets_side_padding():
    # 640x360 is wider than 4:3, so the fit is height-limited: full height,
    # centred horizontally with side bars (not squished to fill the width).
    sched = _sched()
    frame = np.full((480, 640, 3), 60, dtype=np.uint8)
    out = sched.preprocess(frame)
    _, pad_x, pad_y, new_w, new_h = sched.letterbox_params(640, 480)
    assert pad_x == 80 and pad_y == 0
    assert new_w == 480 and new_h == 360
    assert np.all(out[:, :pad_x] == 0)
    assert np.all(out[:, pad_x] == 60)


def test_already_target_size_returned_unchanged():
    sched = _sched()
    frame = np.zeros((360, 640, 3), dtype=np.uint8)
    assert sched.preprocess(frame) is frame


def test_letterbox_params_math():
    sched = _sched()
    scale, pad_x, pad_y, new_w, new_h = sched.letterbox_params(360, 640)
    assert scale == 360 / 640
    assert (new_w, new_h) == (round(360 * scale), 360)
    assert pad_x == (640 - new_w) // 2 and pad_y == 0
    # Upscaling small sources also preserves aspect.
    scale, pad_x, pad_y, new_w, new_h = sched.letterbox_params(64, 48)
    assert new_w == 480 and new_h == 360 and pad_x == 80 and pad_y == 0
