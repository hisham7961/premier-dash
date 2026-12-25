"""Make the shapes of the rooms: `python tools/office/space/build.py [names]` with `bpy` (4.5 or later, pip install bpy) and Pillow.

Writes into backend/resources/office/rooms: `plain.glb` (what the first picture needs), `fine.glb` (nearer), and
`shade.webp` with `shade.json`, the soft shade each piece leaves on the floor. The same input gives the same files.
"""
import json
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))

import numpy as np
from PIL import Image

from interior import ALL, COUNTS, FLAT, SETS, WALL
from shape import Shape, around, footprint, write_glb

OUT = Path(__file__).resolve().parents[3] / 'backend/resources/office/rooms'
CELLS = 64


def main():
    OUT.mkdir(parents=True, exist_ok=True)
    only = set(sys.argv[1:])
    kept = {'plain': [], 'fine': []}
    shades, cells = {}, []
    for name, make in ALL.items():
        if only and name not in only:
            continue
        for level in ('plain', 'fine'):
            s = Shape(name, level == 'fine')
            make(s)
            s.shade(around(40 if level == 'fine' else 64), stands=0.74 if name in SETS or name.startswith('folders') else -9.0 if name in WALL or name in COUNTS else 0.0)
            kept[level].append(s)
        print(f"{name:18}", *(f"{s.triangles():6} {sum(len(p['pos']) for p in s.parts):6}" for s in (kept['plain'][-1], kept['fine'][-1])))
        if name not in FLAT:
            picture, ground = footprint(kept['plain'][-1], CELLS, around(72))
            shades[name] = {'cell': len(cells), 'ground': ground}
            cells.append(picture)
    across = int(np.ceil(np.sqrt(len(cells))))
    sheet = np.zeros((across * CELLS, across * CELLS))
    for n, picture in enumerate(cells):
        rim = np.minimum.reduce(np.meshgrid(*[np.minimum(np.arange(CELLS), CELLS - 1 - np.arange(CELLS)) / 7] * 2))
        sheet[n // across * CELLS:(n // across + 1) * CELLS, n % across * CELLS:(n % across + 1) * CELLS] = picture * np.clip(rim, 0, 1)
    if not only:
        Image.fromarray(np.uint8(np.clip(sheet, 0, 1) * 255)).save(OUT / 'shade.webp', quality=82, method=6)
        (OUT / 'shade.json').write_text(json.dumps({'across': across, 'pieces': shades}, separators=(',', ':')) + '\n')
    for level, shapes in kept.items():
        write_glb((OUT if not only else Path(sys.argv[0]).parent / '__pycache__') / f'{level}.glb', shapes)
        print(level, sum(s.triangles() for s in shapes), 'triangles', sum(len(p['pos']) for s in shapes for p in s.parts), 'points')


main()
