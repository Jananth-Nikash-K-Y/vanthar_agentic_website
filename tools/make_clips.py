"""Make the home film's clips from the source videos in tools/video-src/.

    python3 tools/make_clips.py        (needs ffmpeg with libx264, and Pillow)

For each clip: cut a segment, scale and crop to 1280x720 at 30 fps, blend the last second
into the first so it loops without a jump, drop the audio, encode H.264 with fast start.
Also writes the first frame as a WebP still (the poster and the no-video fallback).
To swap a clip: put the new source in tools/video-src/, edit CLIPS below, run again.
"""
import pathlib
import subprocess
from PIL import Image

ROOT = pathlib.Path(__file__).resolve().parent.parent
SRC, OUT = ROOT / "tools" / "video-src", ROOT / "site" / "assets" / "video"
CRF = 28  # default quality: higher = smaller file, softer picture

CLIPS = {  # name: (source file, start second, seconds to use (the loop is 1 s shorter), CRF)
    "dawn": ("dawn-29660257.mp4", 0.3, 10, CRF),
    "desert": ("desert-5358448.mp4", 1, 10, 33),  # fine cracked texture: compress harder
    "rain": ("rain-37948770.mp4", 4, 10, CRF),
    "growth": ("growth-8522207.mp4", 0, 12.5, CRF),
    "forest": ("forest-34698830.mp4", 6, 10, CRF),
}


def run(*args):
    subprocess.run(["ffmpeg", "-y", "-v", "error", *map(str, args)], check=True)


OUT.mkdir(parents=True, exist_ok=True)
for name, (src, start, length, crf) in CLIPS.items():
    mp4, png = OUT / f"{name}.mp4", OUT / f"{name}.png"
    graph = (
        "[0:v]fps=30,scale=1280:720:force_original_aspect_ratio=increase:flags=lanczos,"
        "crop=1280:720,setsar=1,split[a][b];"
        "[a]trim=start=1,setpts=PTS-STARTPTS[main];[b]trim=end=1,setpts=PTS-STARTPTS[head];"
        f"[main][head]xfade=transition=fade:duration=1:offset={length - 2},format=yuv420p[v]"
    )
    run("-ss", start, "-t", length, "-i", SRC / src, "-filter_complex", graph, "-map", "[v]", "-an",
        "-c:v", "libx264", "-preset", "slow", "-crf", crf, "-profile:v", "high", "-movflags", "+faststart", mp4)
    run("-i", mp4, "-frames:v", "1", png)
    Image.open(png).convert("RGB").save(OUT / f"{name}.webp", "WEBP", quality=65, method=6)
    png.unlink()
    print(f"{name}: {mp4.stat().st_size / 1e6:.2f} MB video, {(OUT / f'{name}.webp').stat().st_size / 1e3:.0f} KB still")
