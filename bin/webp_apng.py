#!/usr/bin/env python3
"""Animated WebP -> APNG, keeping transparency and each frame's own duration.

ffmpeg's webp demuxer reads single images only, so an animated WebP asset gets this copy for the encode (the
browser plays the WebP itself in the preview).

Usage:  webp_apng.py --in IN.webp --out OUT.apng     Prints {"frames", "duration", "width", "height"}.
"""
import argparse
import json
import sys


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--in", dest="src", required=True)
    ap.add_argument("--out", dest="dst", required=True)
    a = ap.parse_args()

    from PIL import Image

    im = Image.open(a.src)
    n = getattr(im, "n_frames", 1)
    if n < 2:
        print("not animated", file=sys.stderr)
        return 2
    if n > 1500:
        print("too many frames", file=sys.stderr)
        return 3
    frames, durations = [], []
    for i in range(n):
        im.seek(i)
        frames.append(im.convert("RGBA"))                       # Pillow composes each frame onto the canvas
        durations.append(max(10, int(im.info.get("duration", 100) or 100)))
    frames[0].save(a.dst, format="PNG", save_all=True, append_images=frames[1:], duration=durations, loop=0, disposal=1, blend=0)
    print(json.dumps({"frames": n, "duration": round(sum(durations) / 1000.0, 3), "width": im.width, "height": im.height}))
    return 0


if __name__ == "__main__":
    sys.exit(main())
