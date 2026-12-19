"""Make the home film's clips from the source videos in tools/video-src/hd/.

    python3 -I tools/make_clips.py [name ...]      (needs ffmpeg with libx264, and Pillow)

For each clip: cut a segment, scale and crop to 2560x1440 at 30 fps, blend the last second
into the first so it loops without a jump, drop the audio, encode H.264 with fast start.
Writes three files per clip:
    <name>-2k.mp4     2560x1440, for wide screens
    <name>-tall.mp4   810x1440, the middle of the same picture, for upright phones
    <name>-2k.webp    first frame (the poster and the no-video fallback)
To swap a clip: put the new source in tools/video-src/hd/, edit CLIPS below, run again.
"""
import pathlib
import subprocess
import sys
from concurrent.futures import ThreadPoolExecutor
from PIL import Image

ROOT = pathlib.Path(__file__).resolve().parent.parent
SRC, OUT = ROOT / "tools" / "video-src" / "hd", ROOT / "site" / "assets" / "video"

CLIPS = {  # name: (source file, start second, seconds to use (the loop is 1 s shorter), CRF: higher = smaller, softer)
    "dawn": ("dawn-29660257.mp4", 0.3, 10, 23),
    "desert": ("desert-5358448.mp4", 1, 10, 27),  # fine cracked texture: needs more bits
    "rain": ("rain-37948770.mp4", 4, 10, 25),
    "growth": ("growth-8522207.mp4", 0, 12.5, 24),
    "forest": ("forest-34698830.mp4", 6, 10, 25),
}


def run(*args):
    subprocess.run(["ffmpeg", "-y", "-v", "error", *map(str, args)], check=True)


def make(name):
    src, start, length, crf = CLIPS[name]
    wide, tall, png = OUT / f"{name}-2k.mp4", OUT / f"{name}-tall.mp4", OUT / f"{name}.png"
    graph = (
        "[0:v]fps=30,scale=2560:1440:force_original_aspect_ratio=increase:flags=lanczos,"
        "crop=2560:1440,setsar=1,split[a][b];"
        "[a]trim=start=1,setpts=PTS-STARTPTS[main];[b]trim=end=1,setpts=PTS-STARTPTS[head];"
        f"[main][head]xfade=transition=fade:duration=1:offset={length - 2},format=yuv420p,split[v][t];"
        "[t]crop=810:1440[tall]"
    )
    enc = ["-an", "-c:v", "libx264", "-preset", "slow", "-crf", crf, "-profile:v", "high", "-movflags", "+faststart"]
    run("-ss", start, "-t", length, "-i", SRC / src, "-filter_complex", graph,
        "-map", "[v]", *enc, wide, "-map", "[tall]", *enc, tall)
    run("-i", wide, "-frames:v", "1", png)
    still = OUT / f"{name}-2k.webp"
    Image.open(png).convert("RGB").save(still, "WEBP", quality=65, method=6)
    png.unlink()
    print(f"{name}: wide {wide.stat().st_size / 1e6:.2f} MB, tall {tall.stat().st_size / 1e6:.2f} MB, "
          f"still {still.stat().st_size / 1e3:.0f} KB", flush=True)


OUT.mkdir(parents=True, exist_ok=True)
with ThreadPoolExecutor(2) as pool:
    list(pool.map(make, sys.argv[1:] or CLIPS))
