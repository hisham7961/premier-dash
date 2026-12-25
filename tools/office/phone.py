"""Packs the pictures `phone.mjs` took into sheets the phone can draw from, and lays the surfaces and the measures beside them.

    python3 tools/office/phone.py RAW FROM TO

RAW: what was taken, with its list; FROM: backend/resources/office; TO: mobile/assets/office. Every sheet has its places in
`sheets.json`: `name: [x, y, wide, high, foot x, foot y]` in pixels, the foot from the corner of the picture.
"""
import hashlib
import json
import shutil
import sys
from multiprocessing import Pool
from pathlib import Path

import numpy as np
from PIL import Image

RAW, FROM, TO = (Path(a) for a in sys.argv[1:4])
TOLD = json.loads((RAW / 'list.json').read_text())
TWICE = TOLD['twice']
MOST = 4_000_000  # bytes altogether; the faces are counted too
WIDE = 2048
GREY = int(TOLD['grey'][1:3], 16) / 255


def small(name):
    """Half as large, light mixed by how much of it is there."""
    it = np.asarray(Image.open(RAW / name).convert('RGBA'), np.float64) / 255
    it[..., :3] *= it[..., 3:]
    h, w = it.shape[0] // TWICE, it.shape[1] // TWICE
    return it[:h * TWICE, :w * TWICE].reshape(h, TWICE, w, TWICE, 4).mean((1, 3))


def clear(it):
    out = it.copy()
    out[..., :3] /= np.maximum(out[..., 3:], 1e-6)
    return np.clip(out, 0, 1)


def edge(it):
    ys, xs = np.where(it[..., 3] > 0.03)
    return (0, 0, 1, 1) if not len(ys) else (xs.min(), ys.min(), xs.max() + 1, ys.max() + 1)


def dyed(bare, with_it):
    """What a cloth or an accent adds, as a grey picture to be laid over in its colour: how much of it is there, and its light and shade."""
    gain = np.maximum(with_it[..., :3] - bare[..., :3], 0).mean(-1)
    whole = np.maximum(with_it[..., :3].mean(-1), 1e-6)
    there = np.clip(gain / whole / 0.8, 0, 1) * bare[..., 3]
    there[there < 0.18] = 0
    shade = np.clip(whole / np.maximum(bare[..., 3], 1e-6) / GREY, 0, 1)
    return np.dstack([np.repeat(shade[..., None], 3, -1), there])


def pack(sizes):
    """Shelves, the highest first. Gives the places and how high the sheet becomes."""
    places, x, y, shelf = {}, 0, 0, 0
    wide = min(WIDE, max(512, int(np.sqrt(sum((w + 2) * (h + 2) for w, h in sizes.values())) * 1.08)))
    for name, (w, h) in sorted(sizes.items(), key=lambda one: (-one[1][1], -one[1][0], one[0])):
        if x + w + 2 > wide:
            x, y, shelf = 0, y + shelf + 2, 0
        places[name] = (x, y)
        x, shelf = x + w + 2, max(shelf, h)
    return places, wide, y + shelf


def write(path, cells, places, wide, high, quality, edges=75):
    sheet = np.zeros((high, wide, 4))
    for name, it in cells.items():
        x, y = places[name]
        sheet[y:y + it.shape[0], x:x + it.shape[1]] = it
    path.parent.mkdir(parents=True, exist_ok=True)
    Image.fromarray((sheet * 255 + 0.5).astype(np.uint8), 'RGBA').save(path, 'WEBP', quality=quality, alpha_quality=edges, method=6)


QUALITY = {'floor': 74, 'front': 72, 'whole': 82}
groups = {}
for one in TOLD['list']:
    groups.setdefault((one['look'], one['sheet']), []).append(one)


def sheet_of(one):
    (look, sheet), ones = one
    people = sheet != 'rooms'
    cut, foot, more = {}, {}, {'cloth': {}, 'accent': {}}
    if people:
        by = {}
        for one in ones:
            name, dress = one['name'].rsplit('.', 1)
            by.setdefault(name, {})[dress] = one
        for name, all_ in by.items():
            whole = {dress: small(one['file']) for dress, one in all_.items()}
            box = edge(whole['usual'])
            trim = lambda it: it[box[1]:box[3], box[0]:box[2]]
            cut[name] = clear(trim(whole['usual']))
            foot[name] = (all_['usual']['x'] / TWICE - box[0], all_['usual']['y'] / TWICE - box[1])
            for part in more:
                more[part][name] = trim(dyed(whole['bare'], whole[part]))
    else:
        for one in ones:
            it = small(one['file'])
            box = edge(it)
            cut[one['name']] = clear(it[box[1]:box[3], box[0]:box[2]])
            foot[one['name']] = (one['x'] / TWICE - box[0], one['y'] / TWICE - box[1])
    places, wide, high = pack({name: (it.shape[1], it.shape[0]) for name, it in cut.items()})
    write(TO / look / f'{sheet}.webp', cut, places, wide, high, QUALITY[look] - 5 * people)
    if people:
        write(TO / look / f'{sheet}.cloth.webp', more['cloth'], places, wide, high, 34, 45)
        write(TO / look / f'{sheet}.accent.webp', more['accent'], places, wide, high, 34, 45)
    return f'{look}/{sheet}', {name: [*places[name], cut[name].shape[1], cut[name].shape[0], round(foot[name][0], 1), round(foot[name][1], 1)] for name in sorted(cut)}


with Pool(4) as pool:
    sheets = dict(pool.map(sheet_of, sorted(groups.items()), chunksize=1))

cast = {key: one['usual'] for key, one in json.loads((FROM / 'cast.json').read_text())['cast'].items()}
(TO / 'sheets.json').write_text(json.dumps({'cast': cast, 'cloths': TOLD['cloths'], 'accents': TOLD['accents'], 'looks': TOLD['looks'], 'steps': TOLD['steps'], 'sheets': sheets}, separators=(',', ':')))

surfaces = TO / 'surfaces'
surfaces.mkdir(exist_ok=True)
# as they look below a lamp, like everything else here
for name, lit in {'floor_oak': (1.56, 1.5, 1.38), 'floor_walnut': (1.62, 1.54, 1.42), 'floor_stone': (1.27, 1.25, 1.21), 'walnut': (1.45, 1.34, 1.24)}.items():
    it = np.asarray(Image.open(FROM / 'rooms' / f'{name}.webp').convert('RGB').resize((320, 320), Image.LANCZOS), np.float64) / 255 * lit
    it = np.where(it > 0.8, 1 - 0.2 * np.exp(-(it - 0.8) / 0.2), it)  # nothing is cut off at white
    Image.fromarray((it * 255 + 0.5).astype(np.uint8)).save(surfaces / f'{name}.webp', 'WEBP', quality=72, method=6)
dark = np.asarray(Image.open(FROM / 'rooms/shade.webp').convert('L'))
Image.fromarray(np.dstack([np.full_like(dark, n) for n in (20, 15, 14)] + [dark]), 'RGBA').save(surfaces / 'shade.webp', 'WEBP', quality=60, alpha_quality=80, method=6)
shutil.copyfile(FROM / 'rooms/shade.json', TO / 'shade.json')
shutil.copyfile(FROM / 'furniture.json', TO / 'furniture.json')


def notices():
    """Every file by its name with where it comes from, out of the record the engine keeps of its assets, and the notice that goes with every copy."""
    own = (FROM / 'NOTICES.md').read_text().split('\n')
    rows = {line.split('`')[1]: line for line in own if line.startswith('| `')}
    out = ['# Where the pictures in this folder come from', '', 'Written by `tools/office/phone.py`. Pictures of the engine of Premier Dash, taken by itself (`node tools/office/phone.mjs`) of the rooms and people registered in `backend/resources/office/NOTICES.md`. Nothing else is in them.', '',
           '| File | A picture of | Source | Licence |', '|---|---|---|---|']
    for look in ('floor', 'front'):
        out.append(f'| `{look}/rooms.webp` | the furniture | made here, under the surfaces of the table below | own; surfaces CC0 1.0 |')
    for name in ('floor_oak', 'floor_walnut', 'floor_stone', 'walnut'):
        asset, by = (one.strip() for one in rows[f'{name}.webp'].split('|')[2:4])
        out.append(f'| `surfaces/{name}.webp` | the surface itself, smaller and as it looks under a lamp | Poly Haven {asset}, {by} | CC0 1.0 |')
    out.append('| `surfaces/shade.webp` | the shade under the furniture | made here | own |')
    for key in cast:
        body, faces, more = (one.strip() for one in rows[key].split('|')[2:5])
        for where in ('floor', 'front', 'whole', 'faces'):
            also = '' if where == 'faces' else ', with `.cloth.webp` and `.accent.webp` beside it for other colours'
            out.append(f'| `{where}/{key}.webp` | `{key}`{also} | Microsoft Rocketbox {body}, face mixed with {faces}{"; " + more if more else ""} | MIT |')
    out += ['| `furniture.json` | how large every kind of furniture is | made here | own |', '| `sheets.json` | where each picture lies in its file | made here | own |', '| `shade.json` | where each shade lies in its file | made here | own |', '',
            '## Surfaces', '', '| File | Asset | By | `files_hash` | Written as |', '|---|---|---|---|---|', *(line for name, line in rows.items() if name.endswith('.webp')), '',
            '## Microsoft Rocketbox', '', (FROM / 'licences/microsoft-rocketbox.txt').read_text().strip(), '']
    (TO / 'NOTICES.md').write_text('\n'.join(out))


notices()
total, seal = 0, hashlib.sha256()
for path in sorted(p for p in TO.rglob('*') if p.is_file()):
    total += path.stat().st_size
    seal.update(path.read_bytes())
for part in ('floor/rooms', 'floor/*[0-9].webp', 'floor/*.cloth', 'floor/*.accent', 'front', 'whole', 'surfaces', 'faces'):
    size = sum(p.stat().st_size for p in TO.rglob('*') if p.is_file() and (p.match(f'{part}*') or part in p.parts or p.match(part)))
    print(f'{part}: {size // 1024} KB')
print(f'{total} bytes, {seal.hexdigest()[:16]}')
if total > MOST:
    sys.exit(f'more than {MOST} bytes')
