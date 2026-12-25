"""Fetch the surfaces of the rooms from Poly Haven (CC0) and reduce them: `python tools/office/space/materials.py FOLDER`.

FOLDER keeps what was fetched. Each picture is brought to the mean tone the rooms are planned with, so that a floor does
not change its colour when another wood is chosen, and written as WebP into backend/resources/office/rooms.
"""
import json
import subprocess
import sys
from pathlib import Path

import numpy as np
from PIL import Image

OUT = Path(__file__).resolve().parents[3] / 'backend/resources/office/rooms'
# name: asset, size in metres, pixels, mean colour, how much of its own colour it keeps, contrast, quarter turned, quality
WANTED = {
    'floor_oak': ('laminate_floor_02', 1.7, 1024, (193, 172, 147), 0.6, 1.0, False, 74),
    'floor_walnut': ('wood_floor', 1.7, 1024, (124, 90, 66), 0.85, 0.9, True, 70),
    'floor_stone': ('marble_01', 1.5, 1024, (192, 190, 185), 0.25, 0.8, False, 70),
    'oak': ('oak_veneer_01', 1.83, 512, (201, 173, 138), 0.7, 0.8, True, 74),
    'walnut': ('walnut_veneer', 1.8, 512, (112, 76, 54), 0.9, 1.25, True, 76),
    'cloth': ('poly_wool_herringbone', 0.27, 512, (206, 206, 206), 0.0, 1.5, False, 62),
}


def fetch(asset, folder):
    kept = folder / f'{asset}_1k.jpg'
    if not kept.exists():
        ask = lambda url: subprocess.run(['curl', '-sSf', '-m', '60', '-A', 'asset-fetch', url], check=True, capture_output=True).stdout
        maps = json.loads(ask(f'https://api.polyhaven.com/files/{asset}'))
        colour = next(k for k in maps if k.lower() in ('diffuse', 'diff'))
        kept.write_bytes(ask(maps[colour]['1k']['jpg']['url']))
    return Image.open(kept).convert('RGB')


def main():
    folder = Path(sys.argv[1])
    folder.mkdir(parents=True, exist_ok=True)
    OUT.mkdir(parents=True, exist_ok=True)
    sizes = {}
    for name, (asset, metres, pixels, mean, colour, contrast, turned, quality) in WANTED.items():
        im = fetch(asset, folder).resize((pixels, pixels), Image.LANCZOS)
        if turned:
            im = im.transpose(Image.ROTATE_90)
        a = np.asarray(im, np.float32)
        grey = a.mean(2, keepdims=True)
        a = grey + (a - grey) * colour
        a = (a - a.mean((0, 1))) * contrast + np.array(mean, np.float32)
        Image.fromarray(np.uint8(np.clip(a, 0, 255))).save(OUT / f'{name}.webp', quality=quality, method=6)
        sizes[name] = metres
        print(name, (OUT / f'{name}.webp').stat().st_size)
    print(json.dumps(sizes))


main()
