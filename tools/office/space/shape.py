"""Shapes for the rooms of the office: a few ways to make a solid with soft edges, and the file they are written to.

Metres; x right, y up, z to the front, as in the engine. Every vertex carries what the light needs to know besides its
place: its tone (square root of the linear colour) with the shade that lies in corners, and how rough, how metallic, how
bright by itself and how much dyed by the room it is.
"""
import json
import math
import struct

import bpy  # noqa: F401  (brings bmesh and mathutils)
import bmesh
import numpy as np
from mathutils import Matrix, Vector
from mathutils.bvhtree import BVHTree

REACH = 4.0  # a coordinate of 1 in the file is 4 metres, for places and for cloth and grain alike
MATERIALS = ['plain', 'oak', 'walnut', 'cloth', 'stone', 'leaf', 'glass']
MAPPED = {'oak', 'walnut', 'cloth', 'stone'}


def tone(code):
    """'#rrggbb' to the square root of its linear light."""
    out = []
    for i in (1, 3, 5):
        c = int(code[i:i + 2], 16) / 255
        out.append(math.sqrt(c / 12.92 if c <= 0.04045 else ((c + 0.055) / 1.055) ** 2.4))
    return out


class Shape:
    def __init__(self, name, fine, seed=0):
        self.name, self.fine = name, fine
        self.rng = np.random.default_rng(abs(hash_of(name)) + seed)
        self.stack = [Matrix.Identity(4)]
        self.parts = []
        self.how = {}

    # -- where the next part goes -------------------------------------------------------------------------------------
    def at(self, x=0, y=0, z=0, turn=0, tilt=0, roll=0, scale=1):
        shape = self
        m = Matrix.Translation((x, y, z)) @ Matrix.Rotation(math.radians(turn), 4, 'Y') @ Matrix.Rotation(math.radians(tilt), 4, 'X') @ Matrix.Rotation(math.radians(roll), 4, 'Z') @ Matrix.Scale(scale, 4)

        class Here:
            def __enter__(self):
                shape.stack.append(shape.stack[-1] @ m)

            def __exit__(self, *_):
                shape.stack.pop()
        return Here()

    def pick(self, fine, plain):
        return fine if self.fine else plain

    # -- solids -------------------------------------------------------------------------------------------------------
    def box(self, w, h, d, x=0, y=0, z=0, mat='plain', edge=0.006, seg=None, shown=None, **how):
        """A box by its middle and its foot (y), its edges rounded. `shown`: the faces that are ever seen, as 'x-', 'y+' …; of a sheet only its face."""
        bm = bmesh.new()
        bmesh.ops.create_cube(bm, size=1)
        bmesh.ops.scale(bm, vec=(w, h, d), verts=bm.verts)
        edge = min(edge, 0.45 * min(w, h, d))
        large = max(w, h, d)
        seg = seg if seg is not None else self.pick(2 if large > 1.2 and edge >= 0.006 else 1, 1)
        if edge > 0 and seg and large > 0.28 and min(w, h, d) > 0.013 and (self.fine or edge >= 0.012):
            bmesh.ops.bevel(bm, geom=bm.edges[:], offset=edge, segments=seg if self.fine else max(1, seg - 1), profile=0.5, affect='EDGES')
        shown = shown or (['y+'] if h <= 0.0035 else ['z+'] if d <= 0.0035 else None)
        if shown and len(bm.faces) == 6:
            gone = [f for f in bm.faces if not any(f.normal['xyz'.index(s[0])] * (1 if s[1] == '+' else -1) > 0.5 for s in shown)]
            bmesh.ops.delete(bm, geom=gone, context='FACES')
        self._keep(bm, Matrix.Translation((x, y + h / 2, z)), mat, max((w, 'x'), (h, 'y'), (d, 'z'))[1], how)

    def cushion(self, w, h, d, x=0, y=0, z=0, r=0.05, puff=0.02, n=None, mat='cloth', **how):
        n = n or self.pick(5, 2)
        bm = bmesh.new()
        bmesh.ops.create_cube(bm, size=2)
        bmesh.ops.subdivide_edges(bm, edges=bm.edges[:], cuts=n, use_grid_fill=True)
        half = Vector((w / 2, h / 2, d / 2))
        r = min(r, min(half) * 0.98)
        inner = half - Vector((r, r, r))
        for v in bm.verts:
            c = v.co.copy()
            # more of the vertices where it bends
            p = Vector([math.copysign(abs(c[i]) ** 0.6, c[i]) * half[i] for i in range(3)])
            q = Vector([max(-inner[i], min(inner[i], p[i])) for i in range(3)])
            away = p - q
            v.co = q + away.normalized() * r if away.length > 1e-9 else p
            full = (1 - (v.co.x / half.x) ** 2) * (1 - (v.co.z / half.z) ** 2)
            v.co.y += math.copysign(puff * max(0, full), v.co.y) if abs(v.co.y) > inner.y * 0.5 else 0
        self._keep(bm, Matrix.Translation((x, y + h / 2, z)), mat, 'x', how, smooth=80)

    def rod(self, r, h, x=0, y=0, z=0, r2=None, sides=None, mat='plain', edge=0.003, **how):
        """Round and upright, by its foot."""
        r2 = r if r2 is None else r2
        sides = sides or self.pick(20, 10)
        edge = min(edge, h * 0.45, r * 0.45)
        turn = [(0, 0), (r - edge, 0), (r, edge), (r2, h - edge), (r2 - edge, h), (0, h)] if self.fine and r > 0.012 else [(0, 0), (r, 0), (r2, h), (0, h)]
        self.lathe(turn, x, y, z, sides=sides, mat=mat, **how)

    def lathe(self, turn, x=0, y=0, z=0, sides=None, mat='plain', smooth=50, **how):
        """A line of (radius, height) turned around the upright."""
        sides = sides or self.pick(24, 10)
        bm = bmesh.new()
        rings = []
        for r, h in turn:
            if r <= 1e-6:
                rings.append([bm.verts.new((0, h, 0))])
            else:
                rings.append([bm.verts.new((r * math.sin(2 * math.pi * k / sides), h, r * math.cos(2 * math.pi * k / sides))) for k in range(sides)])
        for a, b in zip(rings, rings[1:]):
            for k in range(sides):
                m = (k + 1) % sides
                ring = [a[k % len(a)], a[m % len(a)], b[m % len(b)], b[k % len(b)]]
                ring = [v for i, v in enumerate(ring) if v not in ring[:i]]
                if len(ring) > 2:
                    bm.faces.new(ring)
        self._keep(bm, Matrix.Translation((x, y, z)), mat, 'y', how, smooth=smooth)

    def tube(self, points, r, sides=None, mat='plain', round_=0.0, closed=False, **how):
        """A bent rod through points; `round_` softens the bends."""
        sides = sides or self.pick(10, 5)
        pts = [Vector(p) for p in points]
        if round_ > 0 and len(pts) > 2:
            soft = [pts[0]]
            steps = self.pick(5, 2)
            for a, b, c in zip(pts, pts[1:], pts[2:]):
                i = b + (a - b).normalized() * min(round_, (a - b).length * 0.49)
                o = b + (c - b).normalized() * min(round_, (c - b).length * 0.49)
                for s in range(steps + 1):
                    t = s / steps
                    soft.append(i * (1 - t) ** 2 + b * 2 * t * (1 - t) + o * t * t)
            soft.append(pts[-1])
            pts = soft
        bm = bmesh.new()
        rings = []
        side = None
        for i, p in enumerate(pts):
            along = ((pts[min(i + 1, len(pts) - 1)] - p).normalized() + (p - pts[max(i - 1, 0)]).normalized()).normalized()
            if side is None:
                side = along.cross(Vector((0, 1, 0)) if abs(along.y) < 0.9 else Vector((1, 0, 0))).normalized()
            side = (side - along * side.dot(along)).normalized()
            up = along.cross(side)
            rings.append([bm.verts.new(p + (side * math.cos(2 * math.pi * (k + 0.5) / sides) + up * math.sin(2 * math.pi * (k + 0.5) / sides)) * r) for k in range(sides)])
        for a, b in zip(rings, rings[1:]):
            for k in range(sides):
                bm.faces.new((a[k], a[(k + 1) % sides], b[(k + 1) % sides], b[k]))
        bm.faces.new(rings[0])
        bm.faces.new(rings[-1][::-1])
        self._keep(bm, Matrix.Identity(4), mat, 'x', how, smooth=60 if sides > 4 else 40)

    def plate(self, outline, h, y=0, mat='plain', edge=0.006, seg=None, **how):
        """An outline of (x, z) with a thickness, its rims rounded."""
        bm = bmesh.new()
        face = bm.faces.new([bm.verts.new((x, 0, z)) for x, z in outline])
        out = bmesh.ops.extrude_face_region(bm, geom=[face])
        bmesh.ops.translate(bm, vec=(0, h, 0), verts=[g for g in out['geom'] if isinstance(g, bmesh.types.BMVert)])
        bmesh.ops.recalc_face_normals(bm, faces=bm.faces[:])
        edge = min(edge, h * 0.45)
        if edge > 0 and self.fine:
            rims = [e for e in bm.edges if abs(e.verts[0].co.y - e.verts[1].co.y) < 1e-6]
            bmesh.ops.bevel(bm, geom=rims, offset=edge, segments=seg or 2, profile=0.5, affect='EDGES')
        wide = max(p[0] for p in outline) - min(p[0] for p in outline) >= max(p[1] for p in outline) - min(p[1] for p in outline)
        self._keep(bm, Matrix.Translation((0, y, 0)), mat, 'x' if wide else 'z', how)

    def shell(self, at, nu, nv, thick, mat='cloth', smooth=70, **how):
        """A bent sheet: `at(u, v)` for u and v from 0 to 1 is its front, `thick` lies behind it."""
        nu, nv = self.pick((nu, nv), (max(2, nu // 2), max(2, nv // 2)))
        front = [[Vector(at(i / nu, j / nv)) for j in range(nv + 1)] for i in range(nu + 1)]
        bm = bmesh.new()
        a, b = [], []
        for i in range(nu + 1):
            a.append([]), b.append([])
            for j in range(nv + 1):
                du = front[min(i + 1, nu)][j] - front[max(i - 1, 0)][j]
                dv = front[i][min(j + 1, nv)] - front[i][max(j - 1, 0)]
                n = du.cross(dv).normalized()
                rim = min(1, 2.2 * min(i / nu, 1 - i / nu, j / nv, 1 - j / nv) + 0.45)  # thinner towards the rim
                a[i].append(bm.verts.new(front[i][j]))
                b[i].append(bm.verts.new(front[i][j] - n * thick * rim))
        for i in range(nu):
            for j in range(nv):
                bm.faces.new((a[i][j], a[i + 1][j], a[i + 1][j + 1], a[i][j + 1]))
                bm.faces.new((b[i][j], b[i][j + 1], b[i + 1][j + 1], b[i + 1][j]))
        for i in range(nu):
            bm.faces.new((a[i][0], b[i][0], b[i + 1][0], a[i + 1][0]))
            bm.faces.new((a[i][nv], a[i + 1][nv], b[i + 1][nv], b[i][nv]))
        for j in range(nv):
            bm.faces.new((a[0][j], a[0][j + 1], b[0][j + 1], b[0][j]))
            bm.faces.new((a[nu][j], b[nu][j], b[nu][j + 1], a[nu][j + 1]))
        self._keep(bm, Matrix.Identity(4), mat, 'x', how, smooth=smooth)

    def painted(self, w, h, nu, nv, paint, x=0, y=0, z=0, **how):
        """An upright sheet that looks to the front, its colour told point by point: `paint((x, y, 0))` gives '#rrggbb'."""
        bm = bmesh.new()
        grid = [[bm.verts.new((w * (i / nu - 0.5), h * j / nv, 0)) for j in range(nv + 1)] for i in range(nu + 1)]
        for i in range(nu):
            for j in range(nv):
                bm.faces.new((grid[i][j], grid[i + 1][j], grid[i + 1][j + 1], grid[i][j + 1]))
        self._keep(bm, Matrix.Translation((x, y, z)), 'plain', 'x', {**how, 'paint': paint})

    def leaf(self, base, heading, rise, length, width, bend=0.5, fold=0.12, **how):
        """One leaf: starts at `base`, goes off at `heading` degrees and `rise` degrees up, and hangs with its weight."""
        n = self.pick(4, 2)
        bm = bmesh.new()
        h, up = math.radians(heading), math.radians(rise)
        flat = Vector((math.sin(h), 0, math.cos(h)))
        across = Vector((math.cos(h), 0, -math.sin(h)))
        p = Vector(base)
        rows = []
        for i in range(n + 1):
            t = i / n
            half = width / 2 * math.sin(math.pi * min(1, t * 0.9 + 0.06)) ** 0.8 if i < n else 0
            lift = Vector((0, 1, 0)) * fold * half * 2
            rows.append([bm.verts.new(p - across * half + lift), bm.verts.new(p), bm.verts.new(p + across * half + lift)] if half > 0 else [bm.verts.new(p)])
            angle = up - bend * 2.2 * t
            p = p + (flat * math.cos(angle) + Vector((0, 1, 0)) * math.sin(angle)) * length / n
        for a, b in zip(rows, rows[1:]):
            if len(b) == 1:
                bm.faces.new((a[0], a[1], b[0])), bm.faces.new((a[1], a[2], b[0]))
            else:
                bm.faces.new((a[0], a[1], b[1], b[0])), bm.faces.new((a[1], a[2], b[2], b[1]))
        for f in bm.faces:
            f.normal_update()
            if f.normal.y < 0:
                f.normal_flip()
        self._keep(bm, Matrix.Identity(4), 'leaf', 'x', how, smooth=80)

    # -- keeping ------------------------------------------------------------------------------------------------------
    def _keep(self, bm, place, mat, grain, how, smooth=42):
        bm.normal_update()
        bm.verts.index_update()
        how = {'tone': '#ffffff', 'rough': 0.6, 'metal': 0, 'glow': 0, 'dyed': 0, **how}
        world = self.stack[-1] @ place
        spin = world.to_3x3().inverted().transposed()
        limit = math.cos(math.radians(smooth))
        faces = [(f.normal.copy(), f.calc_area()) for f in bm.faces]
        bm.faces.index_update()
        off = self.rng.uniform(-1.5, 1.5, 2) if mat in MAPPED else (0, 0)
        pos, nor, uvs, tris, own = [], [], [], [], []
        known = {}
        for f in bm.faces:
            corners = []
            for v in f.verts:
                n = Vector((0, 0, 0))
                for g in v.link_faces:
                    gn, area = faces[g.index]
                    if gn.dot(faces[f.index][0]) >= limit:
                        n += gn * area
                n = n.normalized() if n.length > 1e-12 else faces[f.index][0]
                uv = self._grain(v.co, faces[f.index][0], grain, off) if mat in MAPPED else (0, 0)
                key = (v.index, round(n.x, 2), round(n.y, 2), round(n.z, 2), round(uv[0], 3), round(uv[1], 3))
                if key not in known:
                    known[key] = len(pos)
                    pos.append(world @ v.co)
                    own.append(tuple(v.co))
                    nor.append((spin @ n).normalized())
                    uvs.append(uv)
                corners.append(known[key])
            tris.extend((corners[0], corners[i], corners[i + 1]) for i in range(1, len(corners) - 1))
        bm.free()
        self.parts.append({'mat': mat, 'pos': np.array(pos), 'nor': np.array(nor), 'uv': np.array(uvs), 'tri': np.array(tris, dtype=np.int64), 'own': own, 'how': how})

    @staticmethod
    def _grain(p, n, grain, off):
        axis = max(range(3), key=lambda i: abs(n[i]))
        two = [i for i in range(3) if i != axis]
        long = 'xyz'.index(grain)
        if long not in two:
            long = two[0]
        other = [i for i in two if i != long][0]
        return p[long] + off[0], p[other] + off[1]

    def triangles(self):
        return sum(len(p['tri']) for p in self.parts)

    def shade(self, rays, reach=0.55, floor=True, stands=0.0):
        """How much of the sky each vertex sees, with the floor below."""
        pos, tri, n = [], [], 0
        for p in self.parts:
            if p['mat'] == 'glass':
                continue
            pos.extend(map(tuple, p['pos']))
            tri.extend(map(tuple, p['tri'] + n))
            n += len(p['pos'])
        if floor:
            pos += [(-9, stands, -9), (9, stands, -9), (9, stands, 9), (-9, stands, 9)]
            tri += [(n, n + 1, n + 2), (n, n + 2, n + 3)]
        tree = BVHTree.FromPolygons(pos, tri)
        for p in self.parts:
            out = np.ones(len(p['pos']))
            for i, (at, nor) in enumerate(zip(p['pos'], p['nor'])):
                nor = Vector(nor)
                side = nor.orthogonal().normalized()
                up = nor.cross(side)
                start = Vector(at) + nor * 0.004
                shut = 0
                for a, b, c in rays:
                    hit = tree.ray_cast(start, side * a + up * b + nor * c, reach)
                    if hit[3] is not None:
                        shut += 1 - hit[3] / reach
                out[i] = 1 - shut / len(rays)
            p['ao'] = out
        self.tree = tree


def around(n, seed=3):
    """Directions over a half sphere, more of them where the light counts more."""
    out = []
    for i in range(n):
        u, a = (i + 0.5) / n, 2.399963 * i + seed
        out.append((math.sqrt(u) * math.cos(a), math.sqrt(u) * math.sin(a), math.sqrt(1 - u)))
    return out


def hash_of(name):
    h = 2166136261
    for c in name.encode():
        h = (h ^ c) * 16777619 & 0xFFFFFFFF
    return h


def footprint(shape, cells, rays, margin=0.4):
    """The shade under a shape on the floor, as a picture, and the ground it covers."""
    pos = np.concatenate([p['pos'] for p in shape.parts])
    x1, z1 = pos[:, 0].min() - margin, pos[:, 2].min() - margin
    x2, z2 = pos[:, 0].max() + margin, pos[:, 2].max() + margin
    out = np.zeros((cells, cells))
    tree = _tree_without_floor(shape)
    for j in range(cells):
        for i in range(cells):
            at = Vector((x1 + (x2 - x1) * (i + 0.5) / cells, 0.001, z1 + (z2 - z1) * (j + 0.5) / cells))
            shut = 0
            for a, b, c in rays:
                hit = tree.ray_cast(at, Vector((a, c, b)), 1.1)
                if hit[3] is not None:
                    shut += (1 - hit[3] / 1.1) ** 0.7
            out[j, i] = shut / len(rays)
    return out, [round(float(v), 3) for v in (x1, z1, x2, z2)]


def _tree_without_floor(shape):
    pos, tri, n = [], [], 0
    for p in shape.parts:
        if p['mat'] in ('glass',):
            continue
        pos.extend(map(tuple, p['pos']))
        tri.extend(map(tuple, p['tri'] + n))
        n += len(p['pos'])
    return BVHTree.FromPolygons(pos, tri)


def write_glb(path, shapes, strength=0.85):
    """One mesh a shape, one part a material, numbers of 8 and 16 bits (KHR_mesh_quantization).

    How a surface answers light is the same for many points one after the other, so it is not told for each of them:
    `extras.surf` of a part says how many points, then rough, metal, glow and dyed (0 to 255), again and again.
    """
    binary = bytearray()
    accessors, meshes, nodes = [], [], []
    kinds = {}  # one stretch of the file for all numbers of a kind: a view for each would be a page of text

    def put(array, stride, target, **accessor):
        view, data = kinds.setdefault(stride, ({'buffer': 0, 'target': target, **({'byteStride': stride} if stride else {})}, bytearray()))
        accessors.append({'bufferView': list(kinds).index(stride), 'byteOffset': len(data), **accessor})
        data.extend(array.tobytes())
        return len(accessors) - 1

    for shape in shapes:
        primitives = []
        for index, mat in enumerate(MATERIALS):
            parts = [p for p in shape.parts if p['mat'] == mat]
            if not parts:
                continue
            count = sum(len(p['pos']) for p in parts)
            assert count < 65536, shape.name
            pos = np.zeros((count, 4), np.int16)
            nor = np.zeros((count, 4), np.int8)
            uv = np.zeros((count, 2), np.int16)
            ton = np.zeros((count, 4), np.uint8)
            surf, tri, n = [], [], 0
            for p in parts:
                k = len(p['pos'])
                how = p['how']
                pos[n:n + k, :3] = np.round(p['pos'] / REACH * 32767)
                nor[n:n + k, :3] = np.round(p['nor'] * 127)
                uv[n:n + k] = np.round(np.clip(p['uv'] / REACH, -1, 1) * 32767)
                ton[n:n + k, :3] = np.round((np.array([tone(c) for c in map(how['paint'], p['own'])]) if 'paint' in how else np.array(tone(how['tone']))) * 255)
                ton[n:n + k, 3] = np.round(np.clip(1 - (1 - p['ao']) * strength, 0, 1) * 255)
                same = [int(v) for v in np.round(np.array([how['rough'], how['metal'], how['glow'], how['dyed']]) * 255)]
                if surf and surf[-1][1:] == same:
                    surf[-1][0] += k
                else:
                    surf.append([k, *same])
                tri.append(p['tri'] + n)
                n += k
            low, high = pos[:, :3].min(0).tolist(), pos[:, :3].max(0).tolist()  # as kept, not as meant: glTF 2.0, 3.6.2.5
            attributes = {
                'POSITION': put(pos, 8, 34962, componentType=5122, normalized=True, count=count, type='VEC3', min=low, max=high),
                'NORMAL': put(nor, 4, 34962, componentType=5120, normalized=True, count=count, type='VEC3'),
                '_TONE': put(ton, 4, 34962, componentType=5121, normalized=True, count=count, type='VEC4'),
            }
            if mat in MAPPED:
                attributes['TEXCOORD_0'] = put(uv, 4, 34962, componentType=5122, normalized=True, count=count, type='VEC2')
            flat = np.concatenate(tri).astype(np.uint16).reshape(-1)
            primitives.append({'attributes': attributes, 'material': index, 'extras': {'surf': [v for run in surf for v in run]}, 'indices': put(flat, None, 34963, componentType=5123, count=len(flat), type='SCALAR')})
        meshes.append({'name': shape.name, 'primitives': primitives})
        nodes.append({'mesh': len(meshes) - 1, 'name': shape.name, 'scale': [REACH] * 3})
    views = []
    for view, data in kinds.values():
        binary.extend(b'\0' * (-len(binary) % 4))
        views.append({**view, 'byteOffset': len(binary), 'byteLength': len(data)})
        binary.extend(data)
    head = {
        'asset': {'version': '2.0', 'generator': 'tools/office/space/build.py'},
        'extensionsUsed': ['KHR_mesh_quantization'], 'extensionsRequired': ['KHR_mesh_quantization'],
        'scene': 0, 'scenes': [{'nodes': list(range(len(nodes)))}], 'nodes': nodes, 'meshes': meshes,
        'materials': [{'name': m} for m in MATERIALS], 'accessors': accessors, 'bufferViews': views, 'buffers': [{'byteLength': len(binary)}],
    }
    text = json.dumps(head, separators=(',', ':')).encode()
    text += b' ' * (-len(text) % 4)
    binary.extend(b'\0' * (-len(binary) % 4))
    with open(path, 'wb') as f:
        f.write(struct.pack('<III', 0x46546C67, 2, 28 + len(text) + len(binary)))
        f.write(struct.pack('<II', len(text), 0x4E4F534A) + text)
        f.write(struct.pack('<II', len(binary), 0x004E4942) + binary)
