#!/usr/bin/env python3
"""Follows a clicked spot through a video (editor: an asset pinned to a moving thing).

  track_point.py --in video --x 0.42 --y 0.3 --at 3.2 --from 1.0 --to 6.0

x, y: the spot as fractions of the frame as stored (no rotation applied); at: the time of the frame it was
clicked on; the spot is followed forward to --to and backward to --from. Prints one JSON object:
  {"fps": 30.0, "pts": [[t, x, y, ok], ...]}   t in seconds of this video, x/y fractions, ok 0 where the spot was lost
                                                 (the last good place is held).
Pyramidal Lucas-Kanade flow on corner points around the spot, checked forward-backward; the spot moves by the
median of the surviving points and the points are re-seeded around it as they thin out. Frames are read small
(longest side 640), which is plenty for a position.
"""
import argparse
import json
import sys

import cv2
import numpy as np

LK = dict(winSize=(21, 21), maxLevel=3, criteria=(cv2.TERM_CRITERIA_EPS | cv2.TERM_CRITERIA_COUNT, 30, 0.01))


def seed(gray, c, r):
    h, w = gray.shape
    mask = np.zeros_like(gray)
    cv2.circle(mask, (int(round(c[0])), int(round(c[1]))), int(r), 255, -1)
    p = cv2.goodFeaturesToTrack(gray, maxCorners=60, qualityLevel=0.01, minDistance=3, mask=mask, blockSize=5)
    pts = [] if p is None else [tuple(q) for q in p.reshape(-1, 2)]
    # a flat patch has no corners: a small grid around the spot still gives the flow something to hold
    for dx in (-0.5, 0, 0.5):
        for dy in (-0.5, 0, 0.5):
            x, y = c[0] + dx * r, c[1] + dy * r
            if 0 <= x < w and 0 <= y < h:
                pts.append((x, y))
    return np.array(pts, dtype=np.float32).reshape(-1, 1, 2)


def follow(frames, c0, r):
    """frames: grayscale images in the order to walk; returns [(x, y, ok)] for frames[1:]."""
    out = []
    c = np.array(c0, dtype=np.float32)
    prev = frames[0]
    pts = seed(prev, c, r)
    lost = 0
    for g in frames[1:]:
        ok = False
        if len(pts) >= 4:
            nxt, st, _ = cv2.calcOpticalFlowPyrLK(prev, g, pts, None, **LK)
            back, st2, _ = cv2.calcOpticalFlowPyrLK(g, prev, nxt, None, **LK)
            fb = np.linalg.norm((back - pts).reshape(-1, 2), axis=1)
            good = (st.reshape(-1) == 1) & (st2.reshape(-1) == 1) & (fb < 1.5)
            if good.sum() >= 4:
                d = (nxt - pts).reshape(-1, 2)[good]
                med = np.median(d, axis=0)
                # points that go their own way (background behind the thing) are dropped
                keep = np.linalg.norm(d - med, axis=1) < max(2.0, 0.25 * r)
                if keep.sum() >= 3:
                    med = np.median(d[keep], axis=0)
                    c = c + med
                    pts = nxt.reshape(-1, 1, 2)[good][keep].reshape(-1, 1, 2)
                    ok = True
        h, w = g.shape
        c[0] = min(max(c[0], 0), w - 1); c[1] = min(max(c[1], 0), h - 1)
        if ok:
            lost = 0
            far = np.linalg.norm(pts.reshape(-1, 2) - c, axis=1) > 1.6 * r
            if len(pts) < 20 or far.any():
                pts = np.concatenate([pts[~far], seed(g, c, r)]) if (~far).any() else seed(g, c, r)
        else:
            lost += 1
            pts = seed(g, c, r)   # try again from where it was last seen
        out.append((float(c[0]), float(c[1]), 1 if ok else 0))
        prev = g
    return out


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--in', dest='src', required=True)
    ap.add_argument('--x', type=float, required=True)
    ap.add_argument('--y', type=float, required=True)
    ap.add_argument('--at', type=float, required=True)
    ap.add_argument('--from', dest='t0', type=float, required=True)
    ap.add_argument('--to', dest='t1', type=float, required=True)
    ap.add_argument('--radius', type=float, default=0.06)   # of the shorter side
    a = ap.parse_args()

    cap = cv2.VideoCapture(a.src)
    if not cap.isOpened():
        sys.exit('cannot open the video')
    fps = cap.get(cv2.CAP_PROP_FPS) or 30.0
    if not (1 <= fps <= 240):
        fps = 30.0
    t0, t1 = max(0.0, a.t0), max(a.t0, a.t1)
    at = min(max(a.at, t0), t1)
    cap.set(cv2.CAP_PROP_POS_MSEC, max(0.0, t0 - 0.001) * 1000)
    frames, times = [], []
    while len(frames) < 3600:
        t = cap.get(cv2.CAP_PROP_POS_MSEC) / 1000.0
        okf, img = cap.read()
        if not okf:
            break
        if t > t1 + 0.5 / fps:
            break
        h, w = img.shape[:2]
        k = 640.0 / max(h, w)
        if k < 1:
            img = cv2.resize(img, (int(round(w * k)), int(round(h * k))), interpolation=cv2.INTER_AREA)
        frames.append(cv2.cvtColor(img, cv2.COLOR_BGR2GRAY))
        times.append(t)
    if len(frames) < 2:
        sys.exit('no frames in that range')
    h, w = frames[0].shape
    i0 = int(np.argmin([abs(t - at) for t in times]))
    c0 = (a.x * w, a.y * h)
    r = max(6.0, a.radius * min(w, h))
    fwd = follow(frames[i0:], c0, r)
    bwd = follow(frames[i0::-1], c0, r)
    pts = [[round(times[i0], 4), round(a.x, 5), round(a.y, 5), 1]]
    for k, (x, y, ok) in enumerate(fwd):
        pts.append([round(times[i0 + 1 + k], 4), round(x / w, 5), round(y / h, 5), ok])
    for k, (x, y, ok) in enumerate(bwd):
        pts.insert(0, [round(times[i0 - 1 - k], 4), round(x / w, 5), round(y / h, 5), ok])
    print(json.dumps({'fps': round(fps, 3), 'pts': pts}))


if __name__ == '__main__':
    main()
