#!/usr/bin/env python3
"""Prepare Waterproofing category icons, service photos, and inspection variant icons."""

from __future__ import annotations

import json
import shutil
import subprocess
import sys
from pathlib import Path

from PIL import Image

BRAND = (26, 35, 58)
SRC = Path("/Users/kamran/.cursor/projects/Users-kamran-Desktop-panun-kaergar/assets")
ROOT = Path(__file__).resolve().parent
SCRIPTS = ROOT.parent
CAT_SRC = ROOT / "category-icons"
SERVICE_IMG = ROOT / "service-images"
VARIANT_OUT = ROOT / "variant-icons"
THEME_LIGHT = SCRIPTS / "category-icons" / "light"
THEME_DARK = SCRIPTS / "category-icons" / "dark"
CATALOG = SCRIPTS / "data" / "waterproofing-catalog.php"
ICON_PROMPTS = ROOT / "data" / "waterproofing-icon-prompts.json"

LIGHT = (0x1A, 0x23, 0x3A, 255)
DARK = (0xFF, 0xFF, 0xFF, 255)
WHITE_THRESHOLD = 245


def find_src(stem: str) -> Path:
    for ext in ("png", "jpg", "jpeg", "webp"):
        candidate = SRC / f"{stem}.{ext}"
        if candidate.is_file():
            return candidate
    raise SystemExit(f"Missing source image: {SRC / (stem + '.(png|jpg)')}")


def recolor(img: Image.Image) -> Image.Image:
    img = img.convert("RGBA")
    px = img.load()
    w, h = img.size
    for y in range(h):
        for x in range(w):
            r, g, b, a = px[x, y]
            if a < 20:
                px[x, y] = (255, 255, 255, 0)
                continue
            if r > 235 and g > 235 and b > 235:
                px[x, y] = (255, 255, 255, 255)
                continue
            strength = max(0, min(255, 255 - (r + g + b) // 3))
            if strength < 12:
                px[x, y] = (255, 255, 255, 255)
                continue
            blend = strength / 255
            px[x, y] = (
                int(255 + (BRAND[0] - 255) * blend),
                int(255 + (BRAND[1] - 255) * blend),
                int(255 + (BRAND[2] - 255) * blend),
                255,
            )
    return img


def make_theme_pair(source: Path, slug: str) -> None:
    img = Image.open(source).convert("RGBA")
    light = Image.new("RGBA", img.size, (0, 0, 0, 0))
    dark = Image.new("RGBA", img.size, (0, 0, 0, 0))
    sp, lp, dp = img.load(), light.load(), dark.load()
    for y in range(img.height):
        for x in range(img.width):
            r, g, b, a = sp[x, y]
            if a < 20 or (r >= WHITE_THRESHOLD and g >= WHITE_THRESHOLD and b >= WHITE_THRESHOLD):
                continue
            lp[x, y] = LIGHT
            dp[x, y] = DARK
    THEME_LIGHT.mkdir(parents=True, exist_ok=True)
    THEME_DARK.mkdir(parents=True, exist_ok=True)
    light.save(THEME_LIGHT / f"{slug}.png", "PNG", optimize=True)
    dark.save(THEME_DARK / f"{slug}.png", "PNG", optimize=True)
    print(f"Theme pair: {slug}")


def save_category(slug: str) -> None:
    img = recolor(Image.open(find_src(slug))).resize((512, 512), Image.Resampling.LANCZOS)
    CAT_SRC.mkdir(parents=True, exist_ok=True)
    dest = CAT_SRC / f"{slug}.png"
    img.convert("RGB").save(dest, "PNG", optimize=True)
    print(f"Wrote {dest}")
    make_theme_pair(dest, slug)


def center_crop(img: Image.Image, ratio: float) -> Image.Image:
    w, h = img.size
    if w / h > ratio:
        nw = int(h * ratio)
        left = (w - nw) // 2
        return img.crop((left, 0, left + nw, h))
    nh = int(w / ratio)
    top = (h - nh) // 2
    return img.crop((0, top, w, top + nh))


def save_service_image(slug: str, kind: str) -> None:
    img = Image.open(find_src(f"{slug}-{kind}")).convert("RGB")
    if kind == "thumbnail":
        img = center_crop(img, 1.0).resize((1024, 1024), Image.Resampling.LANCZOS)
    else:
        img = center_crop(img, 1.5).resize((1536, 1024), Image.Resampling.LANCZOS)
    out_dir = SERVICE_IMG / slug
    out_dir.mkdir(parents=True, exist_ok=True)
    out = out_dir / f"{kind}.png"
    img.save(out, "PNG", optimize=True)
    print(f"Wrote {out} {img.size}")


def save_variant_icon(filename: str) -> None:
    stem = Path(filename).stem
    img = recolor(Image.open(find_src(stem))).resize((512, 512), Image.Resampling.LANCZOS)
    VARIANT_OUT.mkdir(parents=True, exist_ok=True)
    dest = VARIANT_OUT / filename
    img.convert("RGB").save(dest, "PNG", optimize=True)
    print(f"Wrote {dest}")


def main() -> None:
    catalog = json.loads(
        subprocess.run(
            ["php", "-r", f'echo json_encode(require "{CATALOG}");'],
            capture_output=True, text=True, check=True,
        ).stdout
    )
    prompts = json.loads(ICON_PROMPTS.read_text())

    save_category(catalog["category"]["slug"])
    for sub in catalog["sub_categories"]:
        save_category(sub["slug"])

    generated_variants = {row["filename"] for row in prompts["variants"]}
    shared = None
    for svc in catalog["services"]:
        save_service_image(svc["slug"], "thumbnail")
        save_service_image(svc["slug"], "cover")
        for variant in svc["variants"]:
            filename = f"{svc['slug']}-{variant['variant_key']}.png"
            source_stem = Path(filename).stem
            try:
                find_src(source_stem)
                save_variant_icon(filename)
                shared = VARIANT_OUT / filename
                continue
            except SystemExit:
                pass
            if shared is None:
                shared_src = SRC / "waterproofing-book-inspection.png"
                if shared_src.is_file():
                    save_variant_icon("waterproofing-book-inspection.png")
                    shared = VARIANT_OUT / "waterproofing-book-inspection.png"
                else:
                    first = next(iter(generated_variants))
                    save_variant_icon(first)
                    shared = VARIANT_OUT / first
            dest = VARIANT_OUT / filename
            shutil.copy2(shared, dest)
            print(f"Copied {dest}")

    print("\nAssets prepared.")


if __name__ == "__main__":
    try:
        main()
    except subprocess.CalledProcessError as exc:
        print(exc.stderr, file=sys.stderr)
        raise
