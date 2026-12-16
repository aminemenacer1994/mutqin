#!/usr/bin/env python3
"""Render Mutqin app icons (gradient tile + white mark)."""
from __future__ import annotations

import base64
import math
import re
from io import BytesIO
from pathlib import Path

from PIL import Image, ImageDraw, ImageFilter

ROOT = Path(__file__).resolve().parents[1]
ASSETS = ROOT / "scripts/brand-assets"
GOLD_MARK_PATH = ASSETS / "logo_main.gold.png"
GOLD_DARK_WORDMARK_PATH = ASSETS / "dark_logo.gold.png"
GOLD_ICON_MARK_PATH = ASSETS / "icon-mark.gold.png"
WORDMARK_SRC_PATH = ASSETS / "logo.wordmark.png"
GOLD_EMAIL_PATH = ASSETS / "logo_email.gold.png"

MARK_PATH = ROOT / "public/icons/icon-mark.png"
LOGO_MAIN_PATH = ROOT / "public/images/logo_main.png"
LOGO_WORDMARK_PATH = ROOT / "public/images/logo.png"
LOGO_DARK_WORDMARK_PATH = ROOT / "public/images/dark_logo.png"
LOGO_EMAIL_PATH = ROOT / "public/images/logo_email.png"
PUBLIC = ROOT / "public"
ICONS = PUBLIC / "icons"
MANIFEST_PATH = PUBLIC / "manifest.webmanifest"

# Bump in config/mutqin.php brand_icons.version and public/sw.js BRAND_ICONS_VERSION when shipping new icons.
DEFAULT_BRAND_ICONS_VERSION = "20261216b"

# Brand tokens (resources/sass/app.scss — light + dark)
INK_LIGHT = (22, 56, 47)  # #16382f
INK_DARK = (231, 242, 236)  # #e7f2ec
TILE_LIGHT = (246, 247, 246)  # #f6f7f6
TILE_DARK = (16, 36, 31)  # #10241f

# PWA / gradient-tile palette (workspace-gradient)
GRADIENT_TOP = (36, 92, 64)  # #245c40
GRADIENT_MID = (22, 56, 47)  # #16382f
GRADIENT_END = (16, 36, 31)  # #10241f

GRADIENT_DARK_TOP = (16, 36, 31)
GRADIENT_DARK_END = (36, 92, 64)


def is_background_pixel(r: int, g: int, b: int, a: int) -> bool:
    if a < 12:
        return True
    if r > 235 and g > 235 and b > 235:
        return True
    return max(r, g, b) < 14


def recolor_rgba(img: Image.Image, rgb: tuple[int, int, int]) -> Image.Image:
    """Replace ink pixels with brand colour; preserve source alpha for crisp edges."""
    src = img.convert("RGBA")
    out = Image.new("RGBA", src.size)
    tr, tg, tb = rgb
    px_in = src.load()
    px_out = out.load()
    w, h = src.size
    for y in range(h):
        for x in range(w):
            r, g, b, a = px_in[x, y]
            if is_background_pixel(r, g, b, a):
                px_out[x, y] = (0, 0, 0, 0)
                continue
            px_out[x, y] = (tr, tg, tb, a)
    return out


def refresh_logo_rasters() -> tuple[Image.Image, Image.Image]:
    """Re-ink raster logos from gold masters; return (light_mark, dark_mark) for tiles."""
    if not GOLD_MARK_PATH.is_file():
        raise SystemExit(f"Missing brand master: {GOLD_MARK_PATH}")

    gold_main = Image.open(GOLD_MARK_PATH).convert("RGBA")
    gold_dark_word = Image.open(GOLD_DARK_WORDMARK_PATH).convert("RGBA")

    light_mark = recolor_rgba(gold_main, INK_LIGHT)
    dark_mark = recolor_rgba(gold_main, INK_DARK)
    light_mark.save(LOGO_MAIN_PATH, format="PNG", optimize=True)
    recolor_rgba(gold_dark_word, INK_DARK).save(LOGO_DARK_WORDMARK_PATH, format="PNG", optimize=True)
    recolor_rgba(Image.open(WORDMARK_SRC_PATH).convert("RGBA"), INK_LIGHT).save(
        LOGO_WORDMARK_PATH, format="PNG", optimize=True
    )
    recolor_rgba(Image.open(GOLD_ICON_MARK_PATH).convert("RGBA"), INK_LIGHT).save(
        MARK_PATH, format="PNG", optimize=True
    )

    if GOLD_EMAIL_PATH.is_file():
        recolor_rgba(Image.open(GOLD_EMAIL_PATH).convert("RGBA"), INK_LIGHT).save(
            LOGO_EMAIL_PATH, format="PNG", optimize=True
        )

    return light_mark, dark_mark


def lerp(a: float, b: float, t: float) -> float:
    return a + (b - a) * t


def lerp_color(c1: tuple[int, int, int], c2: tuple[int, int, int], t: float) -> tuple[int, int, int]:
    return (
        int(lerp(c1[0], c2[0], t)),
        int(lerp(c1[1], c2[1], t)),
        int(lerp(c1[2], c2[2], t)),
    )


def tri_gradient_color(x: int, y: int, w: int, h: int, top: tuple, mid: tuple, end: tuple) -> tuple[int, int, int]:
    tx = x / max(w - 1, 1)
    ty = y / max(h - 1, 1)
    t = (tx * 0.55 + ty * 0.45)
    if t < 0.52:
        local = t / 0.52
        return lerp_color(top, mid, local)
    local = (t - 0.52) / 0.48
    return lerp_color(mid, end, local)


def rounded_rect_mask(size: int, radius: int) -> Image.Image:
    mask = Image.new("L", (size, size), 0)
    draw = ImageDraw.Draw(mask)
    draw.rounded_rectangle((0, 0, size - 1, size - 1), radius=radius, fill=255)
    return mask


def make_background(
    size: int,
    *,
    top: tuple[int, int, int] = GRADIENT_TOP,
    mid: tuple[int, int, int] = GRADIENT_MID,
    end: tuple[int, int, int] = GRADIENT_END,
) -> Image.Image:
    img = Image.new("RGBA", (size, size))
    px = img.load()
    cx, cy = size * 0.28, size * 0.22
    max_r = size * 0.95
    for y in range(size):
        for x in range(size):
            base = tri_gradient_color(x, y, size, size, top, mid, end)
            dx, dy = x - cx, y - cy
            d = math.hypot(dx, dy) / max_r
            shine = max(0.0, 1.0 - d * 1.15) * 0.22
            r = min(255, int(base[0] + shine * 255))
            g = min(255, int(base[1] + shine * 255))
            b = min(255, int(base[2] + shine * 255))
            vignette = 1.0 - (math.hypot(x - size / 2, y - size / 2) / (size * 0.72)) * 0.12
            r = int(r * vignette)
            g = int(g * vignette)
            b = int(b * vignette)
            px[x, y] = (r, g, b, 255)

    radius = int(size * 0.22)
    mask = rounded_rect_mask(size, radius)
    img.putalpha(mask)
    return img


def white_mark(size: int) -> Image.Image:
    mark = Image.open(MARK_PATH).convert("RGBA")
    mark = mark.resize((size, size), Image.Resampling.LANCZOS)
    _, _, _, alpha = mark.split()
    white = Image.new("RGBA", (size, size), (255, 255, 255, 0))
    white.putalpha(alpha)
    return white


def compose_icon(
    canvas: int,
    *,
    mark_scale: float = 0.58,
    dark: bool = False,
) -> Image.Image:
  bg = make_background(
    canvas,
    top=GRADIENT_DARK_TOP if dark else GRADIENT_TOP,
    mid=GRADIENT_MID,
    end=GRADIENT_DARK_END if dark else GRADIENT_END,
  )
  mark_size = int(canvas * mark_scale)
  mark = white_mark(mark_size)
  shadow = mark.copy()
  shadow_alpha = shadow.split()[3]
  shadow_alpha = shadow_alpha.point(lambda a: int(a * 0.28) if a else 0)
  shadow.putalpha(shadow_alpha)
  shadow = shadow.filter(ImageFilter.GaussianBlur(max(1, canvas // 128)))

  x = (canvas - mark_size) // 2
  y = int(canvas * 0.19)
  out = bg.copy()
  out.alpha_composite(shadow, (x, y + max(1, canvas // 80)))
  out.alpha_composite(mark, (x, y))

  # subtle inner highlight stroke
  radius = int(canvas * 0.22)
  stroke = Image.new("RGBA", (canvas, canvas), (0, 0, 0, 0))
  draw = ImageDraw.Draw(stroke)
  draw.rounded_rectangle(
    (1, 1, canvas - 2, canvas - 2),
    radius=radius,
    outline=(255, 255, 255, int(255 * 0.14)),
    width=max(1, canvas // 256),
  )
  out = Image.alpha_composite(out, stroke)
  return out


def compose_brand_tile_icon(
    canvas: int,
    mark: Image.Image,
    *,
    inset: float = 1.0,
    tile_bg: tuple[int, int, int] = TILE_LIGHT,
) -> Image.Image:
    """Rounded tile + Mutqin mark (browser-tab / PWA icon)."""
    radius = int(canvas * 0.22)
    plate = Image.new("RGBA", (canvas, canvas), (0, 0, 0, 0))
    draw = ImageDraw.Draw(plate)
    draw.rounded_rectangle((0, 0, canvas - 1, canvas - 1), radius=radius, fill=tile_bg + (255,))

    base_w, base_h, pad_x, pad_y = 176, 200, 40, 28
    if canvas <= 48:
        base_w, base_h, pad_x, pad_y = 192, 218, 32, 19
    if inset != 1.0:
        base_w = int(base_w * inset)
        base_h = int(base_h * inset)
        pad_x = (256 - base_w) // 2
        pad_y = (256 - base_h) // 2

    logo = mark.convert("RGBA")
    lw = max(1, int(canvas * base_w / 256))
    lh = max(1, int(canvas * base_h / 256))
    logo = logo.resize((lw, lh), Image.Resampling.LANCZOS)
    x = int(canvas * pad_x / 256)
    y = int(canvas * pad_y / 256)
    plate.alpha_composite(logo, (x, y))
    return plate


def mark_png_data_uri() -> str:
    raw = base64.standard_b64encode(MARK_PATH.read_bytes()).decode("ascii")
    return f"data:image/png;base64,{raw}"


def write_embedded_png_svg(path: Path, icon: Image.Image, *, view: int = 256) -> None:
    """SVG favicon with inlined raster — external <image href> is blocked in tab favicons."""
    if icon.size[0] != view or icon.size[1] != view:
        icon = icon.resize((view, view), Image.Resampling.LANCZOS)
    buf = BytesIO()
    icon.save(buf, format="PNG", optimize=True)
    b64 = base64.standard_b64encode(buf.getvalue()).decode("ascii")
    svg = (
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {view} {view}" role="img" aria-label="Mutqin">\n'
        f'  <image width="{view}" height="{view}" href="data:image/png;base64,{b64}"/>\n'
        "</svg>\n"
    )
    path.write_text(svg, encoding="utf-8")


def write_svg(path: Path, *, variant: str = "default", mark_href: str | None = None) -> None:
    mark_href = mark_href or mark_png_data_uri()
    if variant == "dark":
        stops = """
      <stop offset="0%" stop-color="#10241f"/>
      <stop offset="52%" stop-color="#16382f"/>
      <stop offset="100%" stop-color="#245c40"/>"""
    else:
        stops = """
      <stop offset="0%" stop-color="#245c40"/>
      <stop offset="52%" stop-color="#16382f"/>
      <stop offset="100%" stop-color="#10241f"/>"""

    svg = f"""<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256" role="img" aria-label="Mutqin">
  <defs>
    <linearGradient id="bg" x1="0%" y1="0%" x2="100%" y2="100%">{stops}
    </linearGradient>
    <radialGradient id="sheen" cx="28%" cy="22%" r="65%">
      <stop offset="0%" stop-color="#ffffff" stop-opacity="0.28"/>
      <stop offset="100%" stop-color="#ffffff" stop-opacity="0"/>
    </radialGradient>
    <filter id="markShadow" x="-20%" y="-20%" width="140%" height="140%">
      <feDropShadow dx="0" dy="2" stdDeviation="2" flood-color="#10241f" flood-opacity="0.35"/>
    </filter>
  </defs>
  <rect width="256" height="256" rx="56" fill="url(#bg)"/>
  <rect width="256" height="256" rx="56" fill="url(#sheen)"/>
  <rect x="1" y="1" width="254" height="254" rx="55" fill="none" stroke="#ffffff" stroke-opacity="0.14" stroke-width="1"/>
  <g transform="translate(54 38) scale(0.58)" filter="url(#markShadow)">
    <image href="{mark_href}" width="256" height="256" style="filter: brightness(0) invert(1)"/>
  </g>
</svg>
"""
    path.write_text(svg, encoding="utf-8")


def main() -> None:
    light_mark, dark_mark = refresh_logo_rasters()

    sizes = {
        PUBLIC / "favicon-512.png": 512,
        PUBLIC / "favicon-192.png": 192,
        PUBLIC / "favicon-96x96.png": 96,
        PUBLIC / "favicon-48x48.png": 48,
        PUBLIC / "favicon-32x32.png": 32,
        PUBLIC / "favicon-16x16.png": 16,
        ICONS / "icon-512.png": 512,
        ICONS / "icon-384.png": 384,
        ICONS / "icon-256.png": 256,
        ICONS / "icon-192.png": 192,
        ICONS / "icon-167.png": 167,
        ICONS / "icon-152.png": 152,
        ICONS / "icon-144.png": 144,
        ICONS / "icon-128.png": 128,
        ICONS / "icon-512-maskable.png": 512,
        ICONS / "apple-touch-icon.png": 180,
        ICONS / "icon-mark-sq.png": 512,
    }

    dark_tab_sizes = {
        PUBLIC / "favicon-32x32-dark.png": 32,
        PUBLIC / "favicon-16x16-dark.png": 16,
    }

    for path, px in sizes.items():
        path.parent.mkdir(parents=True, exist_ok=True)
        maskable = "maskable" in path.name
        inset = 0.86 if maskable else 1.0
        icon = compose_brand_tile_icon(px, light_mark, inset=inset, tile_bg=TILE_LIGHT)
        icon.save(path, format="PNG", optimize=True)

    for path, px in dark_tab_sizes.items():
        path.parent.mkdir(parents=True, exist_ok=True)
        icon = compose_brand_tile_icon(px, dark_mark, tile_bg=TILE_DARK)
        icon.save(path, format="PNG", optimize=True)

    sq = compose_brand_tile_icon(512, light_mark)
    sq.save(ICONS / "icon-mark-sq.png", format="PNG", optimize=True)
    compose_brand_tile_icon(512, light_mark).save(ICONS / "icon.png", format="PNG", optimize=True)

    ico_path = PUBLIC / "favicon.ico"
    icon_master = compose_brand_tile_icon(512, light_mark)
    write_embedded_png_svg(PUBLIC / "favicon.svg", icon_master)
    write_embedded_png_svg(ICONS / "icon.svg", icon_master)
    write_svg(PUBLIC / "favicon-light.svg", variant="default")
    write_svg(PUBLIC / "favicon-dark.svg", variant="dark")

    icon_16 = compose_brand_tile_icon(16, light_mark).convert("RGBA")
    icon_32 = compose_brand_tile_icon(32, light_mark).convert("RGBA")
    icon_48 = compose_brand_tile_icon(48, light_mark).convert("RGBA")
    icon_16.save(ico_path, format="ICO", sizes=[(16, 16), (32, 32), (48, 48)])

    manifest = MANIFEST_PATH.read_text(encoding="utf-8")
    manifest = re.sub(r"\?v=[^\"]+", f"?v={DEFAULT_BRAND_ICONS_VERSION}", manifest)
    MANIFEST_PATH.write_text(manifest, encoding="utf-8")

    print("Rendered brand icons to public/ and public/icons/")
    print(
        f"Remember: deploy with brand_icons.version / BRAND_ICONS_VERSION = {DEFAULT_BRAND_ICONS_VERSION}"
    )


if __name__ == "__main__":
    main()