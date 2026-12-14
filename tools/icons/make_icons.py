#!/usr/bin/env python3
"""Draw the Premier app icon and write every size the two stores ask for.

The mark is the same one the web dashboard shows in its sidebar: a white P on the
dark indigo `--hero` gradient (`backend/resources/css/app.css`). It is constructed
here from geometry rather than set in a typeface, so the result does not depend on
which fonts happen to be installed and the letterform is the same on every machine.

    python3 tools/icons/make_icons.py

Writes, in place:
  * mobile/ios/Runner/Assets.xcassets/AppIcon.appiconset/*.png  (opaque, square —
    iOS rejects alpha and applies its own corner mask)
  * mobile/android/app/src/main/res/mipmap-*/ic_launcher.png    (legacy, pre-API 26)
  * mobile/android/app/src/main/res/mipmap-*/ic_launcher_foreground.png
  * mobile/android/app/src/main/res/drawable/ic_launcher_monochrome.xml is hand
    written; this script writes the raster layers only.
  * docs/brand/premier-icon-512.png                             (Play Store listing)
  * docs/brand/premier-icon-1024.png                            (App Store listing)

The owner can replace the whole identity in Admin -> Branding; this is the default
the app ships with, not a fixed brand.
"""

from __future__ import annotations

import pathlib
import sys

from PIL import Image, ImageDraw

# --- the mark, on a 1000x1000 design grid -----------------------------------
#
# A geometric P: a rectangular stem, and a bowl that is a ring whose leftmost
# point sits on the stem's left edge and whose counter begins exactly at the
# stem's right edge. Those two coincidences are what keep the counter clean at
# 20px, where a fraction of a pixel of overlap would close it up into a blob.

GRID = 1000
STEM_X, STEM_W = 300.0, 100.0          # 19% of cap height: a bold, even weight
CAP_TOP, CAP_BOTTOM = 250.0, 780.0
BOWL_OUTER = 165.0
BOWL_INNER = BOWL_OUTER - STEM_W       # = 65: the counter
BOWL_CX = STEM_X + BOWL_OUTER
BOWL_CY = CAP_TOP + BOWL_OUTER

MARK_LEFT = STEM_X
MARK_RIGHT = BOWL_CX + BOWL_OUTER
MARK_TOP = CAP_TOP
MARK_BOTTOM = CAP_BOTTOM

# --- the surface -------------------------------------------------------------
# linear-gradient(135deg, #111827 0%, #1e1b4b 45%, #312e81 100%) — CSS 135deg
# runs from the top-left corner towards the bottom-right one.

STOPS = ((0.00, (0x11, 0x18, 0x27)), (0.45, (0x1E, 0x1B, 0x4B)), (1.00, (0x31, 0x2E, 0x81)))
INK = (0xFF, 0xFF, 0xFF)

SUPERSAMPLE = 4

REPO = pathlib.Path(__file__).resolve().parents[2]
IOS = REPO / 'mobile/ios/Runner/Assets.xcassets/AppIcon.appiconset'
RES = REPO / 'mobile/android/app/src/main/res'
BRAND = REPO / 'docs/brand'

# iOS asks for these by point size and scale; the filenames are Flutter's own.
IOS_SLOTS = [
    (20, 1), (20, 2), (20, 3), (29, 1), (29, 2), (29, 3),
    (40, 1), (40, 2), (40, 3), (60, 2), (60, 3),
    (76, 1), (76, 2), (83.5, 2), (1024, 1),
]
# Android density buckets: legacy launcher size, then adaptive-layer size (108dp).
ANDROID_BUCKETS = [('mdpi', 48, 108), ('hdpi', 72, 162), ('xhdpi', 96, 216),
                   ('xxhdpi', 144, 324), ('xxxhdpi', 192, 432)]


def _mix(a: tuple[int, int, int], b: tuple[int, int, int], t: float) -> tuple[int, int, int]:
    return tuple(round(a[i] + (b[i] - a[i]) * t) for i in range(3))  # type: ignore[return-value]


def _gradient(size: int) -> Image.Image:
    """The hero gradient, projected along the top-left -> bottom-right diagonal."""
    image = Image.new('RGB', (size, size))
    pixels = image.load()
    assert pixels is not None
    last = max(size - 1, 1)

    for y in range(size):
        for x in range(size):
            # Distance along the diagonal, normalised: 0 at the top-left corner,
            # 1 at the bottom-right one.
            t = (x + y) / (2 * last)
            for i in range(len(STOPS) - 1):
                left, right = STOPS[i], STOPS[i + 1]
                if t <= right[0] or i == len(STOPS) - 2:
                    span = right[0] - left[0]
                    local = 0.0 if span == 0 else min(max((t - left[0]) / span, 0.0), 1.0)
                    pixels[x, y] = _mix(left[1], right[1], local)
                    break

    return image


def _mark(size: int, extent: float, centre: float = 0.5) -> Image.Image:
    """The white P alone, on transparency.

    `extent` is the mark's cap height as a fraction of `size`; `centre` is where
    its optical centre lands, again as a fraction. Drawn at SUPERSAMPLE times the
    requested size and reduced, because at 40px a hard-edged circle looks broken.
    """
    big = size * SUPERSAMPLE
    layer = Image.new('RGBA', (big, big), (255, 255, 255, 0))
    draw = ImageDraw.Draw(layer)

    scale = (extent * big) / (MARK_BOTTOM - MARK_TOP)
    offset_x = centre * big - ((MARK_LEFT + MARK_RIGHT) / 2) * scale
    offset_y = centre * big - ((MARK_TOP + MARK_BOTTOM) / 2) * scale

    def place(x: float, y: float) -> tuple[float, float]:
        return (offset_x + x * scale, offset_y + y * scale)

    draw.rectangle([place(STEM_X, CAP_TOP), place(STEM_X + STEM_W, CAP_BOTTOM)], fill=INK)
    draw.ellipse([place(BOWL_CX - BOWL_OUTER, BOWL_CY - BOWL_OUTER),
                  place(BOWL_CX + BOWL_OUTER, BOWL_CY + BOWL_OUTER)], fill=INK)
    draw.ellipse([place(BOWL_CX - BOWL_INNER, BOWL_CY - BOWL_INNER),
                  place(BOWL_CX + BOWL_INNER, BOWL_CY + BOWL_INNER)], fill=(255, 255, 255, 0))

    return layer.resize((size, size), Image.LANCZOS)


def icon(size: int, extent: float = 0.53) -> Image.Image:
    """A finished, opaque icon: gradient surface, mark on top, square corners."""
    surface = _gradient(size)
    surface.paste(INK, (0, 0), _mark(size, extent).getchannel('A'))

    return surface


def foreground(size: int) -> Image.Image:
    """Android's adaptive foreground: the mark alone inside the 108dp canvas.

    Android guarantees only the middle 72 of 108dp is visible, and masks further
    still, so the cap height is 53% of that inner square rather than of the whole.
    """
    layer = Image.new('RGBA', (size, size), (255, 255, 255, 0))
    layer.alpha_composite(_mark(size, 0.53 * (72 / 108)))

    return layer


def main() -> int:
    for directory in (IOS, BRAND):
        directory.mkdir(parents=True, exist_ok=True)

    written = []

    for points, scale in IOS_SLOTS:
        pixels = round(points * scale)
        label = f'{points:g}x{points:g}@{scale}x'
        path = IOS / f'Icon-App-{label}.png'
        icon(pixels).save(path)                       # RGB: no alpha channel at all
        written.append((path, pixels))

    for bucket, legacy, adaptive in ANDROID_BUCKETS:
        folder = RES / f'mipmap-{bucket}'
        folder.mkdir(parents=True, exist_ok=True)

        path = folder / 'ic_launcher.png'
        icon(legacy).save(path)
        written.append((path, legacy))

        path = folder / 'ic_launcher_foreground.png'
        foreground(adaptive).save(path)
        written.append((path, adaptive))

    for name, pixels in (('premier-icon-512.png', 512), ('premier-icon-1024.png', 1024)):
        path = BRAND / name
        icon(pixels).save(path)
        written.append((path, pixels))

    for path, pixels in written:
        print(f'{pixels:>4}px  {path.relative_to(REPO)}')

    print(f'\n{len(written)} files written.')

    return 0


if __name__ == '__main__':
    sys.exit(main())
