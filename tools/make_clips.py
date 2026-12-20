"""Make the home film's clips from the source videos in tools/video-src/hd/.

    python3 -I tools/make_clips.py [name ...]      (needs ffmpeg with libx264, and Pillow)

For each clip: cut a segment, scale and crop at 30 fps, blend the last second into the first
so it loops without a jump, drop the audio, encode H.264 with fast start. Writes per clip
(each mp4 also as .av1.mp4):
    <name>-4k.mp4     3840x2160, for big sharp screens on fast connections (only if the source is 4K)
    <name>-2k.mp4     2560x1440, for other wide screens
    <name>-tall.mp4   1080x1920, the middle of the same picture, for upright phones
    <name>-2k.webp    first frame (the poster and the no-video fallback)
To swap a clip: put the new source in tools/video-src/hd/, edit CLIPS below, run again.
"""
import os
import pathlib
import subprocess
import sys
from concurrent.futures import ThreadPoolExecutor
from PIL import Image

ROOT = pathlib.Path(__file__).resolve().parent.parent
SRC, OUT = ROOT / "tools" / "video-src" / "hd", ROOT / "site" / "assets" / "video"
os.environ["SVT_LOG"] = "1"  # errors only

CLIPS = {  # name: (source file, start second, seconds to use (the loop is 1 s shorter), H.264 CRF, AV1 CRF: higher = smaller, softer[, extra ffmpeg filter])
    "dawn": ("dawn-29660257.mp4", 0.3, 10, 25, 30),
    "desert": ("desert-17510703.mp4", 5, 10, 26, 34),
    "rain": ("rain-37948770.mp4", 4, 10, 27, 36),
    "stream": ("stream-10706309.mp4", 0, 5.5, 32, 53, ",hqdn3d=2:1.5:6:6,eq=brightness=-0.05:contrast=1.04:saturation=0.82"),  # graded to match the darker clips; lightly smoothed, as foam is costly
    "growth": ("growth-8522207.mp4", 0, 12.5, 26, 34),
    "forest": ("forest-34698830.mp4", 6, 10, 27, 35),
}


def run(*args):
    subprocess.run(["ffmpeg", "-y", "-v", "error", *map(str, args)], check=True)


def width(path):
    out = subprocess.run(["ffprobe", "-v", "error", "-select_streams", "v:0", "-show_entries", "stream=width", "-of", "csv=p=0", str(path)], capture_output=True, text=True, check=True)
    return int(out.stdout.strip().strip(","))


def make(name):
    src, start, length, crf, av1, *grade = CLIPS[name]
    sizes = [("2k", 2560, 1440), ("tall", 1080, 1920)]
    if width(SRC / src) >= 3840:
        sizes.insert(0, ("4k", 3840, 2160))
    for size, w, h in sizes:
        graph = (
            f"[0:v]fps=30,scale={w}:{h}:force_original_aspect_ratio=increase:flags=lanczos,"
            f"crop={w}:{h},setsar=1{''.join(grade)},split[a][b];"
            "[a]trim=start=1,setpts=PTS-STARTPTS[main];[b]trim=end=1,setpts=PTS-STARTPTS[head];"
            f"[main][head]xfade=transition=fade:duration=1:offset={length - 2},format=yuv420p[v]"
        )
        cut = ["-ss", start, "-t", length, "-i", SRC / src, "-filter_complex", graph, "-map", "[v]", "-an", "-movflags", "+faststart"]
        wide = OUT / f"{name}-{size}.mp4"
        run(*cut, "-c:v", "libx264", "-preset", "slow", "-crf", crf, "-profile:v", "high", wide)
        # AV1 is about half the size. story.js picks it only where the device can play it smoothly.
        small = OUT / f"{name}-{size}.av1.mp4"
        run(*cut, "-c:v", "libsvtav1", "-preset", "6", "-crf", av1, "-g", "150", small)
        print(f"{name}-{size}: H.264 {wide.stat().st_size / 1e6:.2f} MB, AV1 {small.stat().st_size / 1e6:.2f} MB", flush=True)
    png, still = OUT / f"{name}.png", OUT / f"{name}-2k.webp"
    run("-i", OUT / f"{name}-{sizes[0][0]}.mp4", "-frames:v", "1", "-vf", "scale=2560:1440:flags=lanczos", png)
    Image.open(png).convert("RGB").save(still, "WEBP", quality=72, method=6)
    png.unlink()
    print(f"{name}: still {still.stat().st_size / 1e3:.0f} KB", flush=True)


OUT.mkdir(parents=True, exist_ok=True)
with ThreadPoolExecutor(2) as pool:
    list(pool.map(make, sys.argv[1:] or CLIPS))
