#!/usr/bin/env python3
"""Phone-size visual regression check (390x844, iPhone 12-14 size) for UK Golf Map's key pages.

  python3 scripts/qa/visual/visual-check.py [--base http://localhost:8083] [--update] [--out DIR] [--threshold 0.5]

Map areas (Leaflet tiles change with the tile server) and the Ask Golf Assist launcher are masked with a flat
colour before comparing; CSS animations and the caret are switched off. Each page is compared pixel-by-pixel with
its committed baseline in scripts/qa/visual/baseline/; the check fails (exit 1) when more than --threshold percent of
pixels differ, and writes  <out>/<page>.png, <page>-diff.png (changed pixels in red) and report.json.
--update rewrites the baselines (commit them with the change that explains why the page looks different).
Needs: pip install playwright pillow && python3 -m playwright install chromium (or CHROME=/usr/bin/google-chrome).
Sends X-UKGM-Check so the visitor counter and analytics never count it.
"""
import argparse, json, os, sys
from pathlib import Path
from playwright.sync_api import sync_playwright
from PIL import Image, ImageChops

HERE = Path(__file__).resolve().parent
PAGES = {
    "home": "/",
    "directory": "/golf/",
    "county-cheshire": "/golf/england/cheshire/",
    "course-fulneck": "/golf/fulneck-golf-club/",
    "course-royal-liverpool": "/golf/royal-liverpool-golf-club/",
    "compare": "/compare/",
    "compare-three": "/compare/?v=19474,20198,19476",  # 0.4.5 phone cards (one per course, checked date, Not stated)
    "trip-planner": "/trip-planner/",
    # scrolled to the map section, so the mask is exercised and the area round the map is still compared
    "course-fulneck-map": "/golf/fulneck-golf-club/#.ds-vmap",
    "county-cheshire-map": "/golf/england/cheshire/#.ds-lmap",
}
MASK = [".ds-map", ".ds-lmap", ".ds-vmap", ".leaflet-container", "iframe", ".ukgm-ga-launcher"]
FREEZE = "*,*::before,*::after{animation:none!important;transition:none!important;caret-color:transparent!important}"

def shoot(pg, base, path, out):
    path, _, scroll_to = path.partition("#")
    pg.goto(base.rstrip("/") + path, wait_until="networkidle")
    pg.add_style_tag(content=FREEZE)
    if scroll_to:
        pg.locator(scroll_to).first.evaluate("e => window.scrollTo(0, e.getBoundingClientRect().top + window.scrollY - 120)")
        pg.wait_for_timeout(1500)
    pg.wait_for_timeout(300)
    pg.screenshot(path=str(out), full_page=False, mask=[pg.locator(s) for s in MASK], mask_color="#ff00ff")

def diff(a, b, dpath):
    A, B = Image.open(a).convert("RGB"), Image.open(b).convert("RGB")
    if A.size != B.size:
        return 100.0
    d = ImageChops.difference(A, B).convert("L").point(lambda v: 255 if v > 24 else 0)
    n = d.histogram()[255]
    if n:
        red = Image.new("RGB", A.size, (255, 0, 0))
        Image.composite(red, A.point(lambda v: v // 3), d).save(dpath)
    return 100.0 * n / (A.size[0] * A.size[1])

def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--base", default=os.environ.get("BASE_URL", "http://localhost:8083"))
    ap.add_argument("--update", action="store_true")
    ap.add_argument("--out", default=os.environ.get("VISUAL_OUT", "/tmp/ukgm-visual"))
    ap.add_argument("--threshold", type=float, default=0.5, help="max %% of pixels allowed to differ")
    ap.add_argument("--only", nargs="*")
    a = ap.parse_args()
    out = Path(a.out); out.mkdir(parents=True, exist_ok=True)
    bdir = HERE / "baseline"; bdir.mkdir(exist_ok=True)
    pages = {k: v for k, v in PAGES.items() if not a.only or k in a.only}
    report, fail = {}, 0
    with sync_playwright() as p:
        kw = {"args": ["--no-sandbox"]}
        if os.environ.get("CHROME"):
            kw["executable_path"] = os.environ["CHROME"]
        br = p.chromium.launch(**kw)
        ctx = br.new_context(viewport={"width": 390, "height": 844}, device_scale_factor=1, is_mobile=True, has_touch=True,
                             extra_http_headers={"X-UKGM-Check": "1"}, reduced_motion="reduce", locale="en-GB", timezone_id="Europe/London")
        pg = ctx.new_page()
        for name, path in pages.items():
            shot = out / f"{name}.png"
            shoot(pg, a.base, path, shot)
            base = bdir / f"{name}.png"
            if a.update or not base.exists():
                base.write_bytes(shot.read_bytes()); report[name] = {"status": "baseline written"}; continue
            pct = diff(base, shot, out / f"{name}-diff.png")
            ok = pct <= a.threshold
            fail += 0 if ok else 1
            report[name] = {"path": path, "diff_pct": round(pct, 3), "ok": ok}
            print(f"{'ok  ' if ok else 'FAIL'} {name:24} {pct:6.3f}% pixels differ")
        br.close()
    (out / "report.json").write_text(json.dumps(report, indent=1))
    print(f"{len(pages)} pages, {fail} failed; shots in {out}")
    return 1 if fail else 0

if __name__ == "__main__":
    sys.exit(main())
