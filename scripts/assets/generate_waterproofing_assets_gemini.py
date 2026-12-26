#!/usr/bin/env python3
"""Generate Waterproofing icons and photos from prompt JSON via Gemini Flash Image."""

from __future__ import annotations

import base64
import json
import os
import sys
import time
import urllib.request
from pathlib import Path

ICON_PROMPTS = Path(__file__).resolve().parent / "data" / "waterproofing-icon-prompts.json"
PHOTO_PROMPTS = Path(__file__).resolve().parent / "data" / "waterproofing-photo-prompts.json"
RAW_DIR = Path("/Users/kamran/.cursor/projects/Users-kamran-Desktop-panun-kaergar/assets")
LOGO = Path("/Users/kamran/Desktop/panun kaergar/Logo White.png")
MODEL = os.environ.get("GEMINI_IMAGE_MODEL", "gemini-2.5-flash-image")
SKIP_EXISTING = os.environ.get("SKIP_EXISTING", "1") != "0"
ICONS_ONLY = os.environ.get("ICONS_ONLY", "0") == "1"
STYLE_REF = Path("/Users/kamran/Desktop/panun kaergar/panun-admin/scripts/assets/category-icons/masonry.png")
if not STYLE_REF.is_file():
    STYLE_REF = Path("/Users/kamran/Desktop/panun kaergar/panun-admin/scripts/category-icons/light/masonry.png")


def load_api_key() -> str:
    key = os.environ.get("GEMINI_API_KEY", "").strip()
    if key:
        return key
    env_path = Path("/Users/kamran/Desktop/panun kaergar/panun-admin/.env")
    for line in env_path.read_text().splitlines():
        if line.startswith("GEMINI_API_KEY="):
            return line.split("=", 1)[1].strip().strip('"').strip("'")
    raise SystemExit("GEMINI_API_KEY missing")


def generate_one(api_key: str, prompt: str, reference: Path | None = None, retries: int = 4) -> bytes:
    url = f"https://generativelanguage.googleapis.com/v1beta/models/{MODEL}:generateContent?key={api_key}"
    parts: list[dict] = [{"text": prompt}]
    if reference and reference.is_file():
        parts.append({
            "inline_data": {
                "mime_type": "image/png",
                "data": base64.b64encode(reference.read_bytes()).decode(),
            }
        })
    body = {
        "contents": [{"parts": parts}],
        "generationConfig": {"responseModalities": ["TEXT", "IMAGE"]},
    }
    data = json.dumps(body).encode()
    last_err: Exception | None = None
    for attempt in range(retries):
        req = urllib.request.Request(url, data=data, headers={"Content-Type": "application/json"}, method="POST")
        try:
            with urllib.request.urlopen(req, timeout=180) as resp:
                payload = json.loads(resp.read().decode())
            for cand in payload.get("candidates", []):
                for part in cand.get("content", {}).get("parts", []):
                    inline = part.get("inlineData") or part.get("inline_data")
                    if inline and inline.get("data"):
                        return base64.b64decode(inline["data"])
            raise RuntimeError("No image in Gemini response")
        except Exception as exc:  # noqa: BLE001
            last_err = exc
            msg = str(exc)
            time.sleep(20 * (attempt + 1) if "429" in msg else 2.5 * (attempt + 1))
    raise RuntimeError(str(last_err))


def save_generated(api_key: str, filename: str, prompt: str, reference: Path | None = None) -> None:
    dest = RAW_DIR / filename
    if SKIP_EXISTING and dest.is_file() and dest.stat().st_size > 2000:
        print(f"SKIP {filename}")
        return
    RAW_DIR.mkdir(parents=True, exist_ok=True)
    dest.write_bytes(generate_one(api_key, prompt, reference))
    print(f"OK {filename} ({dest.stat().st_size} bytes)")


def main() -> None:
    api_key = load_api_key()
    icons = json.loads(ICON_PROMPTS.read_text())
    photos = json.loads(PHOTO_PROMPTS.read_text())

    for row in icons["categories"]:
        save_generated(api_key, row["filename"], row["prompt"], STYLE_REF if STYLE_REF.is_file() else None)

    if ICONS_ONLY:
        print("Generation complete.")
        return

    save_generated(
        api_key,
        "waterproofing-book-inspection.png",
        "Variation icon: clipboard with checklist and magnifying glass site inspection icon. Flat filled vector mobile app icon. Solid dark navy blue #1A233A shapes only on pure white background. Bold minimalist geometric style like Urban Company app icons. No text, no gradients, no shadows, centered.",
    )

    for row in photos:
        save_generated(api_key, f"{row['slug']}-thumbnail.png", row["thumbnail_prompt"], LOGO)
        save_generated(api_key, f"{row['slug']}-cover.png", row["cover_prompt"], LOGO)

    print("Generation complete.")


if __name__ == "__main__":
    try:
        main()
    except Exception as exc:  # noqa: BLE001
        print(str(exc), file=sys.stderr)
        sys.exit(1)
