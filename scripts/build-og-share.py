#!/usr/bin/env python3
"""Build assets/img/og-share.png from our own theme crest (no third-party photos).

1200x630, the usual Open Graph / Twitter summary_large_image size.
Run from the repo root: python3 scripts/build-og-share.py
"""
from pathlib import Path
from PIL import Image, ImageDraw, ImageFilter

ROOT = Path(__file__).resolve().parents[1]
CREST = ROOT / 'theme/dir-starter-child/assets/img/brand/cartoon-crest.webp'
OUT = ROOT / 'theme/dir-starter-child/assets/img/og-share.png'

W, H = 1200, 630
# Theme colour site.theme_color, slightly darkened at the edges.
GREEN = (31, 111, 67, 255)       # #1f6f43
GREEN_DARK = (18, 72, 44, 255)
CREAM = (247, 243, 232, 255)

def main():
    canvas = Image.new('RGBA', (W, H), GREEN)
    # Radial-ish vignette: darker towards the edges, so the crest sits in a pool of light.
    overlay = Image.new('RGBA', (W, H), (0, 0, 0, 0))
    draw = ImageDraw.Draw(overlay)
    cx, cy = W // 2, H // 2
    for i in range(40, 0, -1):
        # interpolate to darker green
        t = i / 40.0
        r = int(GREEN[0] * t + GREEN_DARK[0] * (1 - t))
        g = int(GREEN[1] * t + GREEN_DARK[1] * (1 - t))
        b = int(GREEN[2] * t + GREEN_DARK[2] * (1 - t))
        # expand a rounded rect
        pad_x = int(80 + (1 - t) * 420)
        pad_y = int(50 + (1 - t) * 220)
        draw.rounded_rectangle(
            (pad_x, pad_y, W - pad_x, H - pad_y),
            radius=80,
            fill=(r, g, b, 255),
        )
    canvas = Image.alpha_composite(canvas, overlay.filter(ImageFilter.GaussianBlur(12)))

    crest = Image.open(CREST).convert('RGBA')
    # Scale the crest to about 70% of the card height, keeping aspect ratio.
    target_h = int(H * 0.70)
    scale = target_h / crest.size[1]
    target_w = int(crest.size[0] * scale)
    crest = crest.resize((target_w, target_h), Image.Resampling.LANCZOS)
    x = (W - target_w) // 2
    y = (H - target_h) // 2
    # Soft drop shadow
    shadow = Image.new('RGBA', (W, H), (0, 0, 0, 0))
    sd = Image.new('RGBA', crest.size, (0, 0, 0, 0))
    # use crest alpha as a soft black shadow
    alpha = crest.split()[3]
    black = Image.new('RGBA', crest.size, (0, 0, 0, 160))
    sd.paste(black, (0, 0), alpha)
    shadow.paste(sd, (x + 8, y + 12), sd)
    shadow = shadow.filter(ImageFilter.GaussianBlur(16))
    canvas = Image.alpha_composite(canvas, shadow)
    canvas.paste(crest, (x, y), crest)

    out = canvas.convert('RGB')
    OUT.parent.mkdir(parents=True, exist_ok=True)
    out.save(OUT, 'PNG', optimize=True)
    print(f'wrote {OUT} {out.size} {OUT.stat().st_size} bytes')

if __name__ == '__main__':
    main()
