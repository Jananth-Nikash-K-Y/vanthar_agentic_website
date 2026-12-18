"""Make transparent logo assets from the white-background original.

Run:  python3 tools/logo_cutout.py
Reads tools/logo-original.jpg (never modified). Writes to site/ and tools/previews/.

Method: "colour to alpha" against white (same idea as GIMP's Color to Alpha).
Each pixel's alpha is how far its darkest channel is from white; the colour is then
un-mixed from white, so anti-aliased edges keep their true colour instead of a white halo.
JPEG noise on the white background is removed with a small alpha threshold.
"""
from pathlib import Path
import numpy as np
from PIL import Image

ROOT = Path(__file__).resolve().parent.parent
SRC = ROOT / "tools" / "logo-original.jpg"
OUT = ROOT / "site" / "assets" / "logo"
PREV = ROOT / "tools" / "previews"
NOISE = 0.10  # alpha below this is treated as background (JPEG speckle). Raise if specks remain.

OUT.mkdir(parents=True, exist_ok=True)
PREV.mkdir(parents=True, exist_ok=True)

rgb = np.asarray(Image.open(SRC).convert("RGB")).astype(np.float64) / 255.0

a = (1.0 - rgb).max(axis=2)                       # distance of the darkest channel from white
safe = np.where(a > 0, a, 1.0)[..., None]
col = np.clip((rgb - (1.0 - a)[..., None]) / safe, 0, 1)   # un-mix white
a2 = np.clip((a - NOISE) / (1.0 - NOISE), 0, 1)   # drop speckle, keep soft edges

rgba = np.dstack([col, a2])
img = Image.fromarray((rgba * 255 + 0.5).astype(np.uint8), "RGBA")

# Trim to content, with a small margin.
x0, y0, x1, y1 = img.getchannel("A").point(lambda v: 255 if v > 8 else 0).getbbox()
m = 24
full = img.crop((max(x0 - m, 0), max(y0 - m, 0), min(x1 + m, img.width), min(y1 + m, img.height)))

# Icon only (sprout, magnifier, #): rows above the first empty band below the icon.
alpha_rows = (np.asarray(full.getchannel("A")) > 8).any(axis=1)
h = len(alpha_rows)
start = int(h * 0.45)                      # icon fills the top half; search below that
gap = next(i for i in range(start, h) if not alpha_rows[i])
icon = full.crop((0, 0, full.width, gap))
icon = icon.crop(icon.getchannel("A").point(lambda v: 255 if v > 8 else 0).getbbox())

def save(im, name, width=None, height=None):
    if width:
        im = im.resize((width, round(im.height * width / im.width)), Image.LANCZOS)
    if height:
        im = im.resize((round(im.width * height / im.height), height), Image.LANCZOS)
    im.save(OUT / f"{name}.png", optimize=True)
    im.save(OUT / f"{name}.webp", quality=85, method=6)
    return im

save(full, "vanathar-logo", width=480)        # full logo, displays up to 240 px wide at 2x
save(icon, "vanathar-mark", height=128)       # icon only, header up to 64 px tall at 2x

# Favicons: icon padded to a square.
def square(im, size, bg=None):
    side = max(im.size)
    canvas = Image.new("RGBA", (side, side), bg or (0, 0, 0, 0))
    canvas.alpha_composite(im, ((side - im.width) // 2, (side - im.height) // 2))
    return canvas.resize((size, size), Image.LANCZOS)

square(icon, 256).save(ROOT / "site" / "favicon.ico", sizes=[(16, 16), (32, 32), (48, 48)])
square(icon, 32).save(ROOT / "site" / "favicon-32.png", optimize=True)
pad = Image.new("RGBA", (180, 180), (250, 247, 239, 255))   # iOS fills transparency black; use cream
pad.alpha_composite(square(icon, 150), (15, 15))
pad.convert("RGB").save(ROOT / "site" / "apple-touch-icon.png", optimize=True)

# Halo check previews: full logo on light and dark, plus 4x zoom of edge areas.
for label, bg in [("light", (250, 247, 239)), ("dark", (31, 40, 28)), ("black", (0, 0, 0))]:
    base = Image.new("RGBA", full.size, bg + (255,))
    base.alpha_composite(full)
    base.convert("RGB").resize((full.width // 2, full.height // 2), Image.LANCZOS).save(PREV / f"logo-on-{label}.png")
    if label != "light":
        w, hh = full.size
        crops = [(int(w*.30), int(hh*.02), int(w*.45), int(hh*.17)),   # leaf edge
                 (int(w*.10), int(hh*.42), int(w*.25), int(hh*.57)),   # magnifier handle
                 (int(w*.68), int(hh*.20), int(w*.83), int(hh*.35))]   # hashtag
        tiles = [base.crop(c).resize(((c[2]-c[0])*2, (c[3]-c[1])*2), Image.NEAREST) for c in crops]
        strip = Image.new("RGB", (sum(t.width for t in tiles) + 20, max(t.height for t in tiles)), (128, 0, 128))
        x = 0
        for t in tiles:
            strip.paste(t.convert("RGB"), (x, 0)); x += t.width + 10
        strip.save(PREV / f"edges-on-{label}.png")

print("full", full.size, "icon", icon.size)
for p in sorted(OUT.iterdir()):
    print(p.name, p.stat().st_size, "bytes")
