"""
Second step: the people. Mixes the heads, dyes and packs the pictures into one, hangs on what is worn, makes the three
levels and writes them down.

    CAST_WORK=… python people.py [w01 m03 …]      ->  backend/resources/office/people/<key>*.{glb,webp}
"""
import ctypes
import os
import sys

import meshoptimizer
import numpy as np
from PIL import Image
from scipy.ndimage import distance_transform_edt, gaussian_filter, grey_dilation
from scipy.spatial import cKDTree

import worn
from glb import Glb
from heads import CORE, LOOKS, SIZE, head_normal, looks, mix_shape, mix_skin, picture
from recipes import PEOPLE
from source import Person

OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '../../../backend/resources/office/people')
W, H = 1792, 1152
PLACES = {'body': (0, 0, 1024, 1152), 'head': (1024, 0, 1792, 768), 'opacity': (1024, 768, 1536, 1152), 'keffiyeh': (1024, 768, 1536, 1152), 'scarf': (1024, 768, 1536, 1152),
          'worn': (1536, 768, 1792, 864), 'glasses': (1536, 864, 1664, 992), 'lashes': (1664, 864, 1792, 1152)}
MEAN = 0.35  # what is dyed has this mean, in linear light: the dye is multiplied over it
UNIT, MIDDLE = 1.2, np.array([0, 0.95, 0])  # a number of 16 bits covers this much around this point
LEVELS = {'near': 9000, 'middle': 3500, 'far': 1000, 'away': 345}
IRIS = 0.0166
SKIRT = [(0, 0.69, 0.228, 1), (0.772, 0.69, 1, 1)]  # where the long skirt lies in the picture of the body
SKIN, CLOTH, HAIR, SHOE, EYE = 0.52, 0.86, 0.72, 0.42, 0.08

linear = lambda c: np.where(c <= 0.04045, c / 12.92, ((np.maximum(c, 0) + 0.055) / 1.055) ** 2.4)
shown = lambda c: np.where(c <= 0.0031308, c * 12.92, 1.055 * np.maximum(c, 0) ** (1 / 2.4) - 0.055)
light = lambda c: c @ np.array([0.2126, 0.7152, 0.0722])


def boxes(list_, w, h):
    m = np.zeros((h, w), bool)
    for x0, y0, x1, y1 in list_:
        m[round(y0 * h):round(y1 * h), round(x0 * w):round(x1 * w)] = True
    return m


def chosen(rule, im):
    """The part of a picture a rule speaks of, with soft edges."""
    h, w = im.shape[:2]
    m = boxes(rule['boxes'], w, h) & ~boxes(rule.get('but', []), w, h)
    soft = gaussian_filter(im, (1.2, 1.2, 0))
    lum = soft.mean(-1)
    if 'light' in rule:
        m &= (lum <= rule['light']) & (lum >= rule['dark'])
    if 'within' in rule:
        from PIL import ImageDraw
        im_ = Image.new('L', (w, h))
        ImageDraw.Draw(im_).polygon([(x * w, y * h) for x, y in rule['within']], fill=1)
        m &= np.asarray(im_) > 0
    if 'pale' in rule:
        m &= (soft.max(-1) - soft.min(-1) < rule['pale'] * soft.max(-1)) & (lum > 0.2)
    if 'rich' in rule:
        m &= soft.max(-1) - soft.min(-1) > rule['rich'] * soft.max(-1)
    if rule.get('cool'):
        m &= soft[..., 2] > soft[..., 0] - 0.01
    if rule.get('warm'):
        m &= soft[..., 0] > soft[..., 1] * 1.35
    if rule.get('purple'):
        m &= soft[..., 2] > soft[..., 1] * 1.15
    return np.clip(gaussian_filter(m.astype('f4'), 0.9), 0, 1)


def dyed(im, mask, colour=None, plain=0):
    """Takes the colour out and leaves the light and shade of the cloth, at an even mean."""
    lum = light(linear(im))
    inside = mask > 0.6
    if not inside.any():
        return im
    mean = np.percentile(lum[inside], 66)
    shade = np.clip(lum / max(mean, 1e-3), 0.12, 2.6)
    if mean < 0.03:  # dark cloth: its folds are hardly more than noise, they are calmed
        shade = 1 + (gaussian_filter(shade, 0.8) - 1) * 0.75
    if plain:
        shade = shade * (1 - plain) + np.clip(gaussian_filter(shade, 9), 0.6, 1.1) * plain
    if colour is None:
        new = np.repeat((shade * MEAN)[..., None], 3, -1)
    else:
        new = shade[..., None] * linear(np.array(colour, 'f4'))
    m = mask[..., None]
    return shown(np.clip(linear(im) * (1 - m) + new * m, 0, 1))


def filled(im, known):
    """What lies between the pieces takes the colour of the nearest: nothing black creeps in from afar."""
    if known.all():
        return im
    _, (y, x) = distance_transform_edt(~known, return_indices=True)
    return im[y, x]


def painted(uv, tri, w, h):
    """Which points of a picture are used by any triangle."""
    from PIL import ImageDraw
    im = Image.new('L', (w, h))
    d = ImageDraw.Draw(im)
    for t in tri:
        d.polygon([(uv[i, 0] * w, (1 - uv[i, 1]) * h) for i in t], fill=255, outline=255)
    return np.asarray(im) > 0


def pictures(person, recipe, others, scarf=None):
    """The three pictures of somebody: colour with cut-out, normals, and cloth, accent, roughness."""
    code = person.code
    colour, normal = np.zeros((H, W, 3), 'f4'), np.full((H, W, 3), (0.5, 0.5, 1), 'f4')
    alpha = np.ones((H, W), 'f4')
    mask = np.zeros((H, W, 3), 'f4')
    mask[..., 2] = CLOTH

    def lay(place, im, nor=None, cut=None, m=None, used=None):
        x0, y0, x1, y1 = PLACES[place]
        if used is not None:
            im = filled(im, used)
            nor = filled(nor, used) if nor is not None else None
        colour[y0:y1, x0:x1] = im
        if nor is not None:
            normal[y0:y1, x0:x1] = nor
        if cut is not None:
            alpha[y0:y1, x0:x1] = cut
        if m is not None:
            mask[y0:y1, x0:x1] = m

    # the body
    im, bumps = picture(code, 'body_color', 1024), picture(code, 'body_normal', 1024)
    if recipe.get('skirt'):
        other = Person(recipe['skirt']).code
        there = boxes(SKIRT, 1024, 1024)
        im, bumps = [np.where(there[..., None], picture(other, f'body_{kind}', 1024), a) for kind, a in (('color', im), ('normal', bumps))]
    skin = (im[..., 0] > im[..., 2] * 1.25) & (im[..., 0] > im[..., 1] * 1.08) & (im[..., 0] > 0.3)
    hands = [(0, 0, 0.3, 0.29), (0.7, 0, 1, 0.29)] if code[0] == 'f' else [(0, 0.8, 0.27, 1), (0.73, 0.8, 1, 1)]
    skin &= boxes(hands, 1024, 1024)
    if recipe.get('skin'):
        im = np.where(gaussian_filter(skin.astype('f4'), 1)[..., None] > 0.3, im * np.array(recipe['skin']), im)
    if recipe.get('blouse'):  # a higher neckline than the source has
        b = boxes(recipe['blouse'], 1024, 1024) & (im.mean(-1) > 0.3)
        b = np.clip(gaussian_filter(b.astype('f4'), 1.5) * 1.6, 0, 1)
        im = im * (1 - b[..., None]) + (0.80 + 0.25 * (gaussian_filter(light(im), 14) - 0.70))[..., None] * b[..., None]
    cloth, accent = chosen(recipe['cloth'], im), chosen(recipe['accent'], im)
    for rule in recipe.get('fixed', []):
        once = chosen(rule, im)
        cloth = np.minimum(cloth, 1 - once)
        im = dyed(im, once, rule['colour'], rule.get('plain', 0))
        if rule.get('plain'):
            bumps = np.where(once[..., None] > 0.5, gaussian_filter(bumps, (7, 7, 0)), bumps)
    if recipe.get('bare'):
        bare = chosen(recipe['bare'], im)
        cloth, accent = np.minimum(cloth, 1 - bare), np.minimum(accent, 1 - bare)
    cloth = np.minimum(cloth, 1 - accent)
    im = dyed(dyed(im, cloth, plain=recipe['cloth'].get('plain', 0)), accent, plain=recipe['accent'].get('plain', 0))
    rough = np.full((1024, 1024), CLOTH, 'f4')
    rough[skin] = SKIN
    shoes = boxes([(0.18, 0, 0.3, 0.3), (0.7, 0, 0.82, 0.3)] if code[0] == 'f' else [(0.2, 0.69, 0.42, 1), (0.58, 0.69, 0.8, 1)], 1024, 1024) & (cloth < 0.1) & (accent < 0.1) & ~skin
    rough[shoes] = SHOE
    body = person.tri[np.isin(person.tri_mat, [person.mats.index('body')])]
    used = painted(person.uv, body, 1024, 1024)
    if recipe.get('skirt'):
        used |= there
    tall = lambda a: np.asarray(Image.fromarray((np.clip(filled(a, used), 0, 1) * 255).round().astype('u1')).resize((1024, H), Image.BICUBIC), 'f4') / 255
    lay('body', tall(im), tall(bumps), m=tall(np.dstack([cloth, accent, rough])))

    # the head
    face = mix_skin(code, others, recipe['parts'], recipe['grain'], recipe.get('skin'), recipe.get('low_brow'))
    if recipe.get('hair'):
        lum = face.mean(-1)
        y, x = np.mgrid[0:SIZE, 0:SIZE] / SIZE
        tone = face[..., 0] / (face[..., 2] + 0.05)
        oval = ((x - 0.5) / 0.2) ** 2 + ((y - 0.36) / 0.24) ** 2
        hair = np.clip((oval - 0.75) * 3, 0, 1) * (y < 0.5) * np.clip((0.62 - lum) * 5, 0, 1) + (y > 0.62) * (x > 0.12) * (np.linalg.norm(face - face[CORE].mean(0), axis=-1) > 0.28) * ~((x > 0.19) & (x < 0.36) & (y > 0.84))
        hair = gaussian_filter(np.clip(hair, 0, 1).astype('f4'), 3)[..., None]
        face = face * (1 - hair + hair * np.array(recipe['hair'], 'f4'))
    head = np.zeros((SIZE, SIZE, 3), 'f4')
    if recipe.get('head_accent'):  # the collar of what is worn below is part of the picture of the head
        collar = chosen(dict(boxes=recipe['head_accent'], light=0.24, dark=0.01), face)
        face = dyed(face, collar)
        head[..., 1] = collar
    y, x = np.mgrid[0:SIZE, 0:SIZE] / SIZE
    dark = np.clip((0.33 - gaussian_filter(face.mean(-1), 2)) * 6, 0, 1)
    head[..., 2] = SKIN + (HAIR + 0.12 - SKIN) * dark
    head[..., 2][((x - 0.263) ** 2 + (y - 0.928) ** 2) < 0.07 ** 2] = EYE
    head[..., 2][(x < 0.18) & (y > 0.58)] = 0  # the inside of the mouth, see dress.js
    # an iris of its own: darker at the rim, streaks to the middle, a pupil; the white of the eye in the shade of the lid
    dx, dy = x - 0.2636, y - 0.9325
    far, round_ = np.hypot(dx, dy), np.arctan2(dy, dx)
    r = far / IRIS
    streaks = 1 + 0.16 * np.sin(round_ * 23 + 3 * np.sin(round_ * 5)) + 0.1 * np.sin(round_ * 41 + 1)
    iris = np.array(recipe['eyes'], 'f4') * (np.clip(1.25 - 0.45 * np.abs(r - 0.6), 0.3, 1.3) * streaks * np.clip((1.02 - r) / 0.16, 0.25, 1) * np.clip((r - 0.36) / 0.08, 0.06, 1))[..., None]
    part = np.clip((1.0 - r) / 0.07, 0, 1)[..., None]
    # a point of light, as every eye in a lit room has
    iris = iris + (0.75 * np.clip(1.4 - np.hypot(dx + 0.0052, dy + 0.0056) / 0.0021, 0, 1))[..., None]
    white = (np.clip((0.062 - far) / 0.012, 0, 1) * 0.55)[..., None]
    face = face * (1 - white) + (face * 0.45 + np.array([0.42, 0.40, 0.385])) * white
    face = face * (1 - part) + iris * part
    if recipe.get('grey'):  # the short hair on the skull is part of the picture of the head: it takes the grey as well
        tri = person.tri[person.tri_mat == person.mats.index('head')]
        eye, skull = person.rest[person.index('LEye'), :3, 3], person.rest[person.index('Head'), :3, 3]
        mid = person.p[tri].mean(1)
        hairy = mid[:, 1] - eye[1] > 0.012 + 0.095 * np.clip((mid[:, 2] - skull[2] - 0.02) / 0.07, 0, 1)
        hairy &= person.uv[tri].mean(1)[:, 0] > 0.2
        part = gaussian_filter(painted(person.uv, tri[hairy], SIZE, SIZE).astype('f4'), 14)[..., None] * 0.8
        face = face * (1 - part) + face.mean(-1, keepdims=True) * np.array(recipe['grey'], 'f4') * part
    side = PLACES['head'][2] - PLACES['head'][0]
    half = lambda a: np.asarray(Image.fromarray((np.clip(a, 0, 1) * 255).round().astype('u1')).resize((side, side), Image.LANCZOS), 'f4') / 255
    tri = person.tri[np.isin(person.tri_mat, [person.mats.index('head')])]
    known = painted(person.uv, tri, SIZE, SIZE)
    lay('head', half(filled(face, known)), half(head_normal(code)), m=half(head))

    # hair and lashes with their cut-out; the ghutra; glasses
    if 'opacity' in person.mats:
        place = 'lashes' if recipe.get('scarf') else 'opacity'
        size = (PLACES[place][2] - PLACES[place][0], PLACES[place][3] - PLACES[place][1])
        rgba = picture(code, 'opacity_color', size, 'RGBA')
        im = filled(rgba[..., :3], rgba[..., 3] > 0.35)
        if recipe.get('hair') or recipe.get('cards'):
            im = im * np.array(recipe.get('cards') or recipe['hair'], 'f4')
        if recipe.get('grey'):
            im = im.mean(-1, keepdims=True) * np.array(recipe['grey'], 'f4')
        m = np.zeros((*im.shape[:2], 3), 'f4')
        m[..., 2] = HAIR
        # strands of hair a little wider, that two cards meet without a gap; the lashes stay as fine as they are
        eyes = np.array([person.rest[person.index(b), :3, 3] for b in ('LEye', 'REye')])
        cards = person.tri[person.tri_mat == person.mats.index('opacity')]
        near = np.linalg.norm(person.p[cards].mean(1)[:, None] - eyes, axis=2).min(1) < 0.032
        lashes = painted(person.uv, cards[near], *size) if near.any() else np.zeros(size[::-1], bool)
        wide = np.clip(rgba[..., 3] * 1.25, 0, 1) if recipe.get('thin') else np.clip(gaussian_filter(grey_dilation(rgba[..., 3], (5, 5)), 0.8) * 1.3, 0, 1)
        lay(place, im, cut=np.where(lashes, np.clip(rgba[..., 3] * 1.1, 0, 1), wide), m=m)
    if 'keffiyeh' in person.mats:
        im = picture(code, 'keffiyeh_color', (512, 384))
        used = painted(person.uv, person.tri[person.tri_mat == person.mats.index('keffiyeh')], 512, 384)
        red = np.clip((im[..., 0] - im[..., 1]) * 2.6 - 0.12, 0, 1)
        dark = im.max(-1) < 0.3
        pattern = red * ~dark
        base = np.repeat(np.maximum(im[..., 0], gaussian_filter(im[..., 0], 1.5) - 0.02)[..., None], 3, -1) * [0.97, 0.965, 0.95]
        im = np.where(dark[..., None], im * 0.6, base)
        im = shown(linear(im) * (1 - pattern[..., None]) + pattern[..., None] * MEAN * 1.15)
        m = np.zeros((384, 512, 3), 'f4')
        m[..., 1], m[..., 2] = pattern, 0.82
        lay('keffiyeh', im, picture(code, 'keffiyeh_normal', (512, 384)), m=m, used=used)
    if 'glasses' in person.mats:
        rgba = picture(code, 'glasses_opacity_color', (128, 128), 'RGBA')
        m = np.zeros((128, 128, 3), 'f4')
        m[..., 2] = 0.3
        lay('glasses', np.full((128, 128, 3), (0.13, 0.10, 0.09), 'f4'), cut=(rgba[..., 3] > 0.75).astype('f4'), m=m)
    if scarf:
        lay('scarf', *worn.scarf_pictures(PLACES['scarf'], scarf['shade']))
    lay('worn', *worn.sign_pictures(PLACES['worn']))
    return colour, alpha, normal, mask


def packed(uv, place):
    x0, y0, x1, y1 = PLACES[place]
    u, v = np.clip(uv[:, 0], 0.001, 0.999), np.clip(1 - uv[:, 1], 0.001, 0.999)
    return np.column_stack([(x0 + u * (x1 - x0)) / W, (y0 + v * (y1 - y0)) / H])


class Shape:
    """Vertices and triangles of the finished figure, in groups that are drawn together or left out."""

    def __init__(self):
        self.p, self.n, self.uv, self.w, self.tri = [np.empty((0, k)) for k in (3, 3, 2, 80)] + [np.empty((0, 3), int)]
        self.groups = {}

    def add(self, name, p, n, uv, w, tri):
        tri = np.asarray(tri) + len(self.p)
        for k, v in zip(('p', 'n', 'uv', 'w'), (p, n, uv, w)):
            setattr(self, k, np.concatenate([getattr(self, k), v]))
        self.groups[name] = np.concatenate([self.groups[name], tri]) if name in self.groups else tri


def kept(out, index, p, near, wanted):
    # the package does not say the kinds of its numbers for this function: they are said here
    n = ctypes.c_size_t
    return meshoptimizer.simplify_with_attributes(
        out, index, p, near, np.full(near.shape[1], 0.6, 'f4'), index_count=n(len(index)), vertex_count=n(len(p)), vertex_positions_stride=n(12), vertex_attributes_stride=n(4 * near.shape[1]),
        attribute_count=n(near.shape[1]), target_index_count=n(wanted), target_error=ctypes.c_float(0.5), options=ctypes.c_uint(0))


def fewer(shape, tri, target):
    if len(tri) <= target:
        return tri
    p, tri = shape.p.astype('f4'), tri.astype('u4')
    near = np.column_stack([shape.n * 0.4, shape.uv * 6]).astype('f4')
    out = np.empty(tri.size, 'u4')
    for wanted in (target, int(target * 0.97)):
        n = kept(out, tri.ravel().copy(), p, np.ascontiguousarray(near), wanted * 3)
        if n // 3 <= target:
            break
    if n // 3 > target:
        out = np.empty(tri.size, 'u4')
        n = meshoptimizer.simplify_sloppy(out, tri.ravel().copy(), p, target_index_count=target * 3, target_error=1.0)
    return out[:n].reshape(-1, 3).astype(int)


def written(shape, person, levels, path, bones, tall, wears):
    """One file: the points these levels use, the levels as meshes; the far file carries the bones."""
    g = Glb()
    sets = {name: {k: v for k, v in groups.items()} for name, groups in levels.items()}
    used = np.unique(np.concatenate([t.ravel() for groups in sets.values() for t in groups.values()]))
    back = np.full(len(shape.p), -1)
    back[used] = np.arange(len(used))
    p = np.round((shape.p[used] - MIDDLE) / UNIT * 32767).astype('i2')
    n = np.round(shape.n[used] * 127).astype('i1')
    uv = np.round(np.clip(shape.uv[used], 0, 1) * 65535).astype('u2')
    w = shape.w[used]
    top = np.argsort(-w, axis=1)[:, :4]
    val = np.take_along_axis(w, top, 1)
    val = val / val.sum(1, keepdims=True)
    q = np.round(val * 255).astype(int)
    q[:, 0] += 255 - q.sum(1)
    top[q == 0] = 0
    names = {'POSITION': g.accessor(p, True, 34962, True), 'NORMAL': g.accessor(n, True, 34962), 'TEXCOORD_0': g.accessor(uv, True, 34962),
             'JOINTS_0': g.accessor(top.astype('u1'), False, 34962), 'WEIGHTS_0': g.accessor(q.astype('u1'), True, 34962)}
    skin = None
    if bones:
        rest = person.rest
        nodes = []
        for i, b in enumerate(person.bones):
            j = person.bones.index(person.parents[i]) if person.parents[i] else None
            local = rest[i] if j is None else np.linalg.inv(rest[j]) @ rest[i]
            nodes.append(g.node(root=j is None, name=b, translation=[round(float(x), 5) for x in local[:3, 3]], rotation=[round(float(x), 5) for x in quaternion(local[:3, :3])]))
        for i, b in enumerate(person.bones):
            if person.parents[i]:
                g.json['nodes'][nodes[person.bones.index(person.parents[i])]].setdefault('children', []).append(nodes[i])
        lay = np.eye(4) * UNIT
        lay[:3, 3], lay[3, 3] = MIDDLE, 1
        inverse = np.stack([(np.linalg.inv(rest[i]) @ lay).T.ravel() for i in range(len(rest))]).astype('f4')
        skin = g.put('skins', {'joints': nodes, 'inverseBindMatrices': g.accessor(inverse)})
    for name, groups in sets.items():
        # what only an AI wears, then everybody, then what only a human wears: each being is one stretch of the list
        run = [back[groups[k]] for k in ('ai', 'all', 'human')]
        index = np.concatenate(run).astype('u2')
        mesh = g.put('meshes', {'name': name, 'primitives': [{'attributes': names, 'indices': g.accessor(index.reshape(-1), False, 34963)}], 'extras': {'ai': len(run[0]) * 3, 'all': len(run[1]) * 3, 'human': len(run[2]) * 3}})
        g.node(name=name, mesh=mesh, **({'skin': skin} if skin is not None else {}))
    if bones:
        face, kept_ = looks(person)
        face = np.concatenate([face[..., :3] / 0.05, face[..., 3:] / 1.5], -1)
        g.json['asset']['extras'] = {'tall': tall, 'wears': wears, 'looks': list(LOOKS), 'face': g.accessor(np.round(np.clip(face, -1, 1) * 32767).astype('i2').reshape(-1, 3), True), 'first_face_bone': 6}
        print(kept_)
    g.save(path)
    return len(used), {k: sum(map(len, v.values())) for k, v in sets.items()}


def quaternion(m):
    from scipy.spatial.transform import Rotation
    return Rotation.from_matrix(m).as_quat()


def made(key):
    recipe = PEOPLE[key]
    person = Person(recipe['base'])
    others = [Person(n) for n in recipe['heads']]
    mix_shape(person, others, recipe['parts'], recipe['stretch'])
    scarf = worn.scarf(person, recipe['scarf']) if recipe.get('scarf') else None
    colour, alpha, normal, mask = pictures(person, recipe, [o.code for o in others], scarf)
    shape = Shape()
    tri, mats = person.tri, person.tri_mat
    uv = np.empty_like(person.uv)
    for i, m in enumerate(person.mats):
        mine = person.mat == i
        uv[mine] = packed(person.uv[mine], 'lashes' if m == 'opacity' and recipe.get('scarf') else m)
    drawn = scarf['keep'] if scarf else np.ones(len(tri), bool)
    if recipe.get('no_fringe'):
        mid = person.p[tri].mean(1)
        drawn &= ~((mats == person.mats.index('opacity')) & (mid[:, 1] > recipe['no_fringe'][0]) & (mid[:, 2] > recipe['no_fringe'][1]))
    if recipe.get('skirt'):
        low = lambda who: (who.tri_mat == who.mats.index('body')) & np.any([(who.uv[who.tri][..., 0].min(1) >= x0 - 0.01) & (who.uv[who.tri][..., 0].max(1) <= x1 + 0.01) & (1 - who.uv[who.tri][..., 1].max(1) >= y0 - 0.02) for x0, y0, x1, _ in SKIRT], 0)
        skirt = Person(recipe['skirt'])
        shape.add('all', skirt.p, skirt.n, packed(skirt.uv, 'body'), skirt.w, skirt.tri[low(skirt)])
        drawn = drawn & ~low(person)
    shape.add('all', person.p, person.n, uv, person.w, tri[drawn])
    if scarf:
        shape.add('all', scarf['p'], scarf['n'], packed(scarf['uv'] * 0.96 + 0.02, 'scarf'), scarf['w'], scarf['tri'])
    for name, part in worn.signs(shape, person, recipe).items():
        shape.add(name, part['p'], part['n'], packed(part['uv'], 'worn'), part['w'], part['tri'])
    levels = {}
    for name, most in LEVELS.items():
        small = {k: shape.groups[k] if name == 'near' else fewer(shape, shape.groups[k], {'middle': 90, 'far': 12}[name]) if name != 'away' else shape.groups[k][:0] for k in ('ai', 'human')}
        levels[name] = {'ai': small['ai'], 'human': small['human'], 'all': fewer(shape, shape.groups['all'], most - max(len(small['ai']), len(small['human'])))}
    os.makedirs(OUT, exist_ok=True)
    say = [written(shape, person, {'near': levels['near']}, f'{OUT}/{key}.near.glb', False, None, None),
           written(shape, person, {k: levels[k] for k in ('middle', 'far', 'away')}, f'{OUT}/{key}.glb', True, recipe['tall'], recipe['wears'])]
    save_pictures(key, colour, alpha, normal, mask)
    files = [f for f in os.listdir(OUT) if f.startswith(key)]
    print(key, say, {f: os.path.getsize(f'{OUT}/{f}') // 1024 for f in sorted(files)}, flush=True)


def save_pictures(key, colour, alpha, normal, mask):
    eight = lambda a: (np.clip(a, 0, 1) * 255).round().astype('u1')
    full = Image.fromarray(eight(np.dstack([colour, alpha])), 'RGBA')
    for quality in (80, 72, 64):  # a cloth with a fine weave weighs three times as much as the others: it gives way until it does not
        full.save(f'{OUT}/{key}.webp', quality=quality, alpha_quality=60, method=6, exact=True)
        if os.path.getsize(f'{OUT}/{key}.webp') <= 250_000:
            break
    full.resize((W // 4, H // 4), Image.LANCZOS).save(f'{OUT}/{key}.small.webp', quality=72, alpha_quality=60, method=6, exact=True)
    Image.fromarray(eight(normal)).resize((W // 2, H // 2), Image.LANCZOS).save(f'{OUT}/{key}.normal.webp', quality=70, method=6)
    Image.fromarray(eight(mask)).resize((W // 2, H // 2), Image.LANCZOS).save(f'{OUT}/{key}.mask.webp', quality=72, method=6)


if __name__ == '__main__':
    for key in sys.argv[1:] or PEOPLE:
        made(key)
