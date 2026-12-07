#!/usr/bin/env python3
"""Follows the thing under a clicked spot through a video with SAM 2 (editor: an asset pinned to it).

  track_object.py --in video --x 0.42 --y 0.3 --at 3.2 --from 1.0 --to 6.0 [--weights-dir DIR]

Same terms as track_point.py: x, y fractions of the stored frame, times in seconds of this video, and one JSON
object on stdout: {"fps", "pts": [[t, x, y, ok], ...]}. SAM 2 selects the object at the click and follows it both
ways from that frame; the spot moves with the centre of the object's mask (it keeps its place inside the object),
and holds where the object is out of sight (ok 0). Survives the fast moves and turns that plain flow loses.
"""
import argparse
import json
import os
import shutil
import subprocess
import sys
import tempfile

CKPT, CFG = "sam2.1_hiera_small.pt", "configs/sam2.1/sam2.1_hiera_s.yaml"


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--in", dest="src", required=True)
    ap.add_argument("--x", type=float, required=True)
    ap.add_argument("--y", type=float, required=True)
    ap.add_argument("--at", type=float, required=True)
    ap.add_argument("--from", dest="t0", type=float, required=True)
    ap.add_argument("--to", dest="t1", type=float, required=True)
    ap.add_argument("--weights-dir", default="/var/www/mvcut/vendor_ml/sam2")
    ap.add_argument("--proc-long", type=int, default=640)
    a = ap.parse_args()

    import numpy as np
    import torch
    from sam2.build_sam import build_sam2_video_predictor

    if not torch.cuda.is_available():
        print("cuda not available", file=sys.stderr)
        return 3
    out = subprocess.run(["ffprobe", "-v", "error", "-select_streams", "v:0", "-show_entries", "stream=width,height,r_frame_rate",
                          "-of", "json", a.src], capture_output=True, text=True, check=True).stdout
    st = json.loads(out)["streams"][0]
    num, den = (st["r_frame_rate"].split("/") + ["1"])[:2]
    fps = float(num) / float(den or 1)
    if not 1 <= fps <= 240:
        fps = 30.0
    w, h = int(st["width"]), int(st["height"])
    ratio = min(1.0, a.proc_long / max(w, h))
    pw, ph = max(64, int(w * ratio) // 2 * 2), max(64, int(h * ratio) // 2 * 2)
    t0, t1 = max(0.0, a.t0), max(a.t0 + 0.05, a.t1)

    tmp = tempfile.mkdtemp(prefix="trk_")
    try:
        ex = subprocess.run(["ffmpeg", "-v", "error", "-y", "-ss", f"{t0:.4f}", "-i", a.src, "-t", f"{t1 - t0:.4f}",
                             "-vf", f"scale={pw}:{ph}:flags=bicubic", "-q:v", "3", "-start_number", "0", os.path.join(tmp, "%06d.jpg")])
        total = len(os.listdir(tmp))
        if ex.returncode != 0 or total < 2:
            print("frame extraction failed", file=sys.stderr)
            return 4
        if total > 3600:
            print("too many frames", file=sys.stderr)
            return 5
        start = max(0, min(total - 1, int(round((a.at - t0) * fps))))
        predictor = build_sam2_video_predictor(CFG, os.path.join(a.weights_dir, CKPT), device="cuda")
        centre = {}

        def note(idx, logits):
            m = (logits[0] > 0.0)
            if m.ndim == 3:
                m = m[0]
            ys, xs = torch.nonzero(m, as_tuple=True)
            if len(xs) >= 4:
                centre[idx] = (float(xs.float().mean()), float(ys.float().mean()), int(len(xs)))

        with torch.autocast("cuda", dtype=torch.bfloat16):
            state = predictor.init_state(video_path=tmp)
            predictor.add_new_points_or_box(inference_state=state, frame_idx=start, obj_id=1,
                                            points=np.array([[a.x * pw, a.y * ph]], dtype=np.float32), labels=np.array([1], dtype=np.int32))
            for idx, _ids, logits in predictor.propagate_in_video(state, start_frame_idx=start):
                note(idx, logits)
            if start > 0:
                for idx, _ids, logits in predictor.propagate_in_video(state, start_frame_idx=start, reverse=True):
                    note(idx, logits)
        if start not in centre:
            print("nothing selected at the click", file=sys.stderr)
            return 6
        rx, ry, area = centre[start]
        if area > 0.6 * pw * ph:
            print("the click selected the whole picture", file=sys.stderr)
            return 7
        # the spot keeps its place relative to the object's centre
        dx, dy = a.x * pw - rx, a.y * ph - ry
        pts, last = [None] * total, (a.x, a.y)
        order = list(range(start, total)) + list(range(start - 1, -1, -1))
        for i in order:
            if i == start - 1:
                last = pts[start][1:3]
            if i in centre:
                cx, cy, _ = centre[i]
                last = (min(1.0, max(0.0, (cx + dx) / pw)), min(1.0, max(0.0, (cy + dy) / ph)))
                pts[i] = [round(t0 + i / fps, 4), round(last[0], 5), round(last[1], 5), 1]
            else:
                pts[i] = [round(t0 + i / fps, 4), round(last[0], 5), round(last[1], 5), 0]
        print(json.dumps({"fps": round(fps, 3), "pts": pts, "engine": "sam2"}))
        return 0
    finally:
        shutil.rmtree(tmp, ignore_errors=True)


if __name__ == "__main__":
    sys.exit(main())
